<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminActivity;
use App\Models\Fixture;
use App\Models\League;
use App\Models\Prediction;
use App\Models\PredictionEdit;
use App\Services\PageRules;
use App\Services\PredictionService;
use App\Services\WebCache;
use Illuminate\Http\Request;

/** Search, edit and lock tips; enter game week 1–2 tips by hand. Locked tips are never overwritten by the engine. */
class TipsController extends Controller
{
    public const OPTIONS = [
        'MAIN' => ['1', 'X', '2', '1X', 'X2'],
        'DC' => ['1X', '12', 'X2'],
        'OU25' => ['O', 'U'],
        'BTTS' => ['GG', 'NG'],
    ];

    public function index(Request $r)
    {
        $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $r->query('date')) ? $r->query('date') : PageRules::today()->toDateString();
        [$from, $to] = PageRules::dayBounds($date);
        $q = Fixture::with(['league', 'home', 'away', 'predictions'])->whereHas('league', fn ($l) => $l->where('is_active', true));
        if ($r->boolean('needs')) {
            $q->where('status', 'scheduled')->where('matchday', '<=', 2)->where('kickoff_at', '>', now())
                ->whereDoesntHave('predictions', fn ($p) => $p->where('market', 'MAIN'));
        } else {
            $q->whereBetween('kickoff_at', [$from, $to]);
        }
        if ($r->query('league')) {
            $q->whereHas('league', fn ($l) => $l->where('code', $r->query('league')));
        }
        if ($s = trim((string) $r->query('q'))) {
            $q->where(fn ($w) => $w->whereHas('home', fn ($t) => $t->where('name', 'like', "%{$s}%"))->orWhereHas('away', fn ($t) => $t->where('name', 'like', "%{$s}%")));
        }

        return view('admin.tips.index', [
            'fixtures' => $q->orderBy('kickoff_at')->limit(300)->get(),
            'date' => $date, 'leagues' => League::where('is_active', true)->orderBy('sort_order')->get(),
            'league' => $r->query('league'), 'search' => $s, 'needs' => $r->boolean('needs'),
        ]);
    }

    public function edit(Fixture $fixture)
    {
        $fixture->load(['league', 'home', 'away', 'predictions', 'odds']);
        $history = PredictionEdit::whereIn('prediction_id', $fixture->predictions->pluck('id'))->latest('created_at')->limit(20)->get();

        return view('admin.tips.edit', ['f' => $fixture, 'p' => $fixture->predictions->keyBy('market'), 'options' => self::OPTIONS, 'history' => $history]);
    }

    public function update(Request $r, Fixture $fixture)
    {
        abort_if($fixture->kickoff_at->isPast(), 422, 'This match has kicked off. Tips can\'t change after kick-off; fix a wrong result in Grading.');
        $data = $r->validate([
            'MAIN' => 'nullable|in:'.implode(',', self::OPTIONS['MAIN']),
            'DC' => 'nullable|in:'.implode(',', self::OPTIONS['DC']),
            'OU25' => 'nullable|in:O,U',
            'BTTS' => 'nullable|in:GG,NG',
            'score' => ['nullable', 'regex:/^\d{1,2}-\d{1,2}$/'],
            'note' => 'nullable|string|max:400',
            'checked' => 'nullable|boolean',
            'unlock' => 'nullable|boolean',
        ]);
        $fixture->load(['odds', 'predictions']);
        $odds = $fixture->odds->groupBy('market')->map(fn ($c) => $c->pluck('odds', 'selection')->all())->all();
        $me = $r->user()->name;
        $changed = [];

        $values = ['MAIN' => $data['MAIN'] ?? null, 'DC' => $data['DC'] ?? null, 'OU25' => $data['OU25'] ?? null, 'BTTS' => $data['BTTS'] ?? null, 'CS' => $data['score'] ?? null];
        foreach ($values as $market => $selection) {
            if (! $selection) {
                continue;
            }
            $p = Prediction::firstOrNew(['fixture_id' => $fixture->id, 'market' => $market]);
            $before = $p->exists ? $p->only(['selection', 'odds', 'predicted_score', 'is_locked', 'note', 'checked_by']) : [];
            $price = PredictionService::priceFor($market, $selection, $odds);
            $p->fill([
                'selection' => $selection,
                'odds' => $price,
                'implied_prob' => $price ? round(100 / $price, 2) : null,
                'model_version' => $p->model_version ?: 'MANUAL',
                'generated_at' => $p->generated_at ?? now(),
                'predicted_score' => $data['score'] ?? $p->predicted_score,
            ]);
            if ($market === 'MAIN') {
                $p->note = $data['note'] ?? null;
            }
            $p->checked_by = ! empty($data['checked']) ? $me : $p->checked_by;
            $p->is_locked = empty($data['unlock']);
            $p->locked_at = $p->is_locked ? now() : null;
            if ($p->isDirty()) {
                $p->save();
                $after = $p->only(['selection', 'odds', 'predicted_score', 'is_locked', 'note', 'checked_by']);
                PredictionEdit::create(['prediction_id' => $p->id, 'before' => $before, 'after' => $after, 'edited_by' => $me, 'created_at' => now()]);
                $changed[] = $market.' '.$selection;
            }
        }
        if (! empty($data['unlock'])) {
            Prediction::where('fixture_id', $fixture->id)->whereIn('market', ['MAIN', 'DC', 'OU25', 'BTTS', 'CS'])->update(['is_locked' => false, 'locked_at' => null]);
            app(PredictionService::class)->predictFixture($fixture->fresh(['odds']));
            $changed[] = 'unlocked (engine updates it again)';
        }
        $name = $fixture->home->name.' v '.$fixture->away->name;
        if ($changed) {
            AdminActivity::log('tips.edit', "Edited tips for {$name}: ".implode(', ', $changed), ['fixture' => $fixture->id]);
            WebCache::flush('tips');
        }

        return redirect()->route('admin.tips.edit', $fixture)->with('toast', $changed ? 'Saved. '.(empty($data['unlock']) ? 'These tips are locked: the engine won\'t change them.' : '') : 'Nothing changed.');
    }
}

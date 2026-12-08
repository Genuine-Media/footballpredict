<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminActivity;
use App\Models\Fixture;
use App\Models\League;
use App\Models\Prediction;
use App\Models\PredictionEdit;
use App\Services\GradingQueue;
use App\Services\ManualTips;
use App\Services\PageRules;
use App\Services\WebCache;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Prediction Control Centre: every fixture of a day with the engine's tips,
 * the bookmaker prices and whether a person set or locked them. Edit sets a
 * tip by hand and locks it.
 */
class PredictionsController extends Controller
{
    public const SHOW = ['all' => 'All fixtures', 'published' => 'Published', 'without' => 'Without prediction', 'manual' => 'Set by hand', 'started' => 'Kicked off', 'decide' => 'Needs a decision'];

    public function index(Request $r)
    {
        $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $r->query('date')) ? $r->query('date') : PageRules::today()->toDateString();
        [$from, $to] = PageRules::dayBounds($date);
        $all = Fixture::with(['league', 'home', 'away', 'predictions', 'odds'])
            ->whereHas('league', fn ($l) => $l->where('is_active', true))
            ->whereBetween('kickoff_at', [$from, $to->copy()->subSecond()])->get();

        $is = [
            'all' => fn ($f) => true,
            'published' => fn ($f) => $f->predictions->contains('market', 'MAIN'),
            'without' => fn ($f) => ! $f->predictions->contains('market', 'MAIN'),
            'manual' => fn ($f) => self::isManual($f),
            'started' => fn ($f) => $f->kickoff_at->isPast(),
            'decide' => fn ($f) => GradingQueue::kind($f) === 'decide',
        ];
        $counts = collect($is)->map(fn ($test) => $all->filter($test)->count())->all();

        $show = array_key_exists($r->query('show'), self::SHOW) ? $r->query('show') : 'all';
        $market = in_array($r->query('market'), ['MAIN', 'DC', 'OU25', 'BTTS', 'CS'], true) ? $r->query('market') : '';
        $sort = in_array($r->query('sort'), ['time', 'league', 'rating'], true) ? $r->query('sort') : 'time';
        $group = $r->query('group') === 'league' ? 'league' : 'none';
        $s = trim((string) $r->query('q'));

        $list = $all->filter($is[$show]);
        if ($market) {
            $list = $list->filter(fn ($f) => $f->predictions->contains('market', $market));
        }
        if ($s !== '') {
            $needle = mb_strtolower($s);
            $list = $list->filter(fn ($f) => str_contains(mb_strtolower($f->home->name.' '.$f->away->name.' '.$f->league->name.' '.$f->league->country), $needle));
        }
        $tipOf = fn ($f) => $f->predictions->firstWhere('market', $market ?: 'MAIN');
        $list = match ($sort) {
            'league' => $list->sortBy(fn ($f) => [$f->league->sort_order, $f->kickoff_at->timestamp]),
            'rating' => $list->sortBy(fn ($f) => [-((int) $tipOf($f)?->rating), $f->kickoff_at->timestamp]),
            default => $list->sortBy(fn ($f) => [$f->kickoff_at->timestamp, $f->league->sort_order]),
        };

        return view('admin.predictions.index', [
            'date' => $date, 'fixtures' => $list->values(), 'counts' => $counts, 'show' => $show,
            'market' => $market, 'sort' => $sort, 'group' => $group, 'search' => $s,
            'groups' => $group === 'league' ? $list->groupBy(fn ($f) => $f->league->name) : collect(['' => $list->values()]),
        ]);
    }

    /** Set by a person: a locked tip with a name on it, or a hand-made tip. */
    public static function isManual(Fixture $f): bool
    {
        return $f->predictions->contains(fn (Prediction $p) => $p->market !== 'FAV' && ($p->checked_by || $p->model_version === 'MANUAL'));
    }

    /** Odds of a fixture keyed [market][selection], with double chance worked out from 1X2 when missing. */
    public static function oddsGrid(Fixture $f): array
    {
        $o = ManualTips::oddsOf($f);
        foreach (['1X', '12', 'X2'] as $s) {
            $o['DC'][$s] ??= \App\Services\PredictionService::priceFor('DC', $s, $o);
        }

        return $o;
    }

    public function edit(Fixture $fixture)
    {
        $fixture->load(['league', 'home', 'away', 'predictions', 'odds']);
        $history = PredictionEdit::whereIn('prediction_id', $fixture->predictions->pluck('id'))->latest('created_at')->limit(20)->get();

        return view('admin.predictions.edit', [
            'f' => $fixture, 'p' => $fixture->predictions->keyBy('market'), 'options' => ManualTips::OPTIONS,
            'history' => $history, 'odds' => self::oddsGrid($fixture),
        ]);
    }

    public function update(Request $r, Fixture $fixture, ManualTips $tips)
    {
        abort_if($fixture->kickoff_at->isPast(), 422, 'This match has kicked off. Tips can\'t change after kick-off; fix a wrong result in Grading.');
        $data = $r->validate([
            'MAIN' => 'nullable|in:'.implode(',', ManualTips::OPTIONS['MAIN']),
            'DC' => 'nullable|in:'.implode(',', ManualTips::OPTIONS['DC']),
            'OU25' => 'nullable|in:O,U',
            'BTTS' => 'nullable|in:GG,NG',
            'score' => ['nullable', 'regex:/^\d{1,2}-\d{1,2}$/'],
            'rating' => 'nullable|integer|between:1,4',
            'note' => 'nullable|string|max:400',
            'unlock' => 'nullable|boolean',
        ]);

        return $this->save($r, $fixture, $tips, $data, 'admin.predictions.edit');
    }

    /** Shared by Edit and Game 1–2 Manual. */
    public static function save(Request $r, Fixture $fixture, ManualTips $tips, array $data, string $back)
    {
        $me = $r->user()->name;
        $changed = [];
        if (! empty($data['unlock'])) {
            $tips->unlock($fixture);
            $changed[] = 'unlocked (the engine updates it again)';
        } else {
            foreach (['MAIN', 'DC', 'OU25', 'BTTS'] as $market) {
                if (empty($data[$market])) {
                    continue;
                }
                $extra = ['rating' => $data['rating'] ?? null];
                if ($market === 'MAIN') {
                    $extra += ['note' => $data['note'] ?? null, 'score' => $data['score'] ?? null];
                }
                if ($tips->set($fixture, $market, $data[$market], $me, $extra)) {
                    $changed[] = ManualTips::MARKETS[$market].' '.tip_text($market, $data[$market]);
                }
            }
            if (! empty($data['score']) && $tips->set($fixture, 'CS', $data['score'], $me, ['rating' => $data['rating'] ?? null])) {
                $changed[] = 'score '.$data['score'];
            }
        }
        $fixture->loadMissing(['home', 'away']);
        if ($changed) {
            AdminActivity::log('tips.edit', "Tips for {$fixture->home->name} v {$fixture->away->name}: ".implode(', ', $changed), ['target' => 'Fixture #'.$fixture->id]);
            WebCache::flush('tips');
        }

        return redirect()->route($back, $back === 'admin.predictions.edit' ? $fixture : [])
            ->with('toast', $changed ? 'Saved: '.implode(', ', $changed).'. '.(empty($data['unlock']) ? 'Locked: the engine won\'t change these tips.' : '') : 'Nothing changed.');
    }

    /** League names for filters. */
    public static function leagues(): Collection
    {
        return League::where('is_active', true)->orderBy('sort_order')->get();
    }
}

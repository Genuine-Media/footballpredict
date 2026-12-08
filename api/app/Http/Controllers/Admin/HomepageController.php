<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminActivity;
use App\Models\Fixture;
use App\Models\HomepagePick;
use App\Models\MatchAnalysis;
use App\Models\Prediction;
use App\Models\User;
use App\Services\ManualTips;
use App\Services\PageRules;
use App\Services\WebCache;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Homepage Prediction Manager: the Top Match with its expert analysis, the
 * 4–5 Best Bets and the day's Top Predictions. A chosen pick becomes the
 * match's tip (locked, "Checked by"); anything not chosen falls back to the
 * engine's top 1X2 picks on the site.
 */
class HomepageController extends Controller
{
    public function index(Request $r)
    {
        $date = $this->date($r);
        $fixtures = $this->fixtures($date);
        $picks = HomepagePick::whereDate('date', $date)->orderBy('position')->get()->groupBy('slot');
        $top = $picks->get('top')?->first();
        $analysis = $top ? MatchAnalysis::where('fixture_id', $top->fixture_id)->first() : null;

        $options = $fixtures->map(function (Fixture $f) {
            $main = $f->predictions->firstWhere('market', 'MAIN');

            return [
                'id' => $f->id,
                'label' => lagos($f->kickoff_at, 'H:i').' — '.$f->home->name.' vs '.$f->away->name,
                'league' => $f->league->name,
                'started' => $f->kickoff_at->isPast(),
                'odds' => PredictionsController::oddsGrid($f),
                'tip' => $main ? ['market' => strlen($main->selection) === 2 ? 'DC' : 'MAIN', 'selection' => $main->selection, 'rating' => $main->rating] : null,
            ];
        })->values();

        return view('admin.homepage', [
            'date' => $date, 'options' => $options, 'fixtures' => $fixtures,
            'top' => $top, 'best' => $picks->get('best', collect()), 'list' => $picks->get('pick', collect()),
            'analysis' => $analysis, 'analysts' => User::where('is_active', true)->orderBy('name')->get(),
            'seo' => \App\Models\SeoPage::where('path', '/')->first(),
            'count' => PageRules::homeCount($date),
        ]);
    }

    public function save(Request $r, ManualTips $tips)
    {
        $date = $this->date($r);
        $r->validate([
            'top' => 'array', 'best' => 'array|max:'.HomepagePick::LIMITS['best'], 'pick' => 'array|max:'.HomepagePick::LIMITS['pick'],
            'analysis' => 'array', 'analysis.headline' => 'nullable|string|max:160', 'analysis.analyst' => 'nullable|integer', 'analysis.summary' => 'nullable|string|max:1000', 'analysis.body' => 'nullable|string|max:20000', 'analysis.key_stats' => 'nullable|string|max:5000', 'analysis.team_news' => 'nullable|string|max:5000', 'analysis.tactical' => 'nullable|string|max:5000', 'analysis.risk_note' => 'nullable|string|max:2000',
        ], ['best.max' => 'Best Bets take five picks at most.', 'pick.max' => 'Top Predictions take twenty picks at most.']);
        $byId = $this->fixtures($date)->keyBy('id');
        $me = $r->user()->name;
        $rows = ['top' => [$r->input('top', [])]] + ['best' => array_values($r->input('best', [])), 'pick' => array_values($r->input('pick', []))];
        $saved = [];
        $skipped = [];

        DB::transaction(function () use ($rows, $byId, $date, $me, $tips, &$saved, &$skipped) {
            HomepagePick::whereDate('date', $date)->delete();
            foreach ($rows as $slot => $list) {
                $pos = 0;
                $seen = [];
                foreach ($list as $row) {
                    $f = $byId->get((int) ($row['fixture'] ?? 0));
                    if (! $f) {
                        continue;
                    }
                    $market = (string) ($row['market'] ?? '');
                    $sel = strtoupper(trim((string) ($row['selection'] ?? '')));
                    $market = $market === 'MAIN' && strlen($sel) === 2 ? 'DC' : $market;
                    if (! ManualTips::valid($market, $sel) || in_array($f->id, $seen, true)) {
                        $skipped[] = $f->home->name.' v '.$f->away->name;

                        continue;
                    }
                    $seen[] = $f->id;
                    if ($f->kickoff_at->isPast()) {
                        $p = $f->predictions->first(fn (Prediction $x) => $x->market === $market && $x->selection === $sel);
                        if (! $p) {
                            $skipped[] = $f->home->name.' v '.$f->away->name.' (kicked off)';

                            continue;
                        }
                    } else {
                        $tips->set($f, $market, $sel, $me, ['rating' => $row['rating'] ?? null, 'odds' => $row['odds'] ?? null]);
                        $p = Prediction::where('fixture_id', $f->id)->where('market', $market)->first();
                    }
                    HomepagePick::create([
                        'date' => $date, 'slot' => $slot, 'position' => ++$pos, 'fixture_id' => $f->id, 'prediction_id' => $p?->id,
                        'market' => $market, 'selection' => $sel, 'odds' => $p?->odds, 'rating' => $p?->rating, 'created_by' => $me,
                    ]);
                    $saved[$slot] = ($saved[$slot] ?? 0) + 1;
                }
            }
        });

        // Expert analysis of the Top Match
        $text = '';
        $top = HomepagePick::whereDate('date', $date)->where('slot', 'top')->first();
        $a = array_map(fn ($v) => trim((string) $v), $r->input('analysis', []));
        if ($top && array_filter(array_intersect_key($a, MatchAnalysis::FIELDS))) {
            $publish = $r->input('action') !== 'draft';
            $analyst = User::find((int) ($a['analyst'] ?? 0)) ?? $r->user();
            $m = MatchAnalysis::firstOrNew(['fixture_id' => $top->fixture_id]);
            $m->fill(array_intersect_key($a, MatchAnalysis::FIELDS) + [
                'analyst_id' => $analyst->id, 'analyst_name' => $analyst->name, 'updated_by' => $me,
                'status' => $publish ? 'published' : 'draft',
            ]);
            if ($publish && ! $m->published_at) {
                $m->published_at = now();
            }
            $m->save();
            $text = $publish ? ' Analysis published.' : ' Analysis saved as a draft (not on the site yet).';
        }

        $summary = collect(['top' => 'Top Match', 'best' => 'Best Bets', 'pick' => 'Top Predictions'])->map(fn ($l, $k) => $l.' '.($saved[$k] ?? 0))->implode(', ');
        AdminActivity::log('homepage.publish', "Homepage for {$date}: {$summary}".($text ? ' ·'.$text : ''), ['target' => 'Homepage '.$date]);
        WebCache::flush('homepage');

        return redirect()->route('admin.homepage', ['date' => $date])
            ->with('toast', "Saved and published for {$date}: {$summary}.{$text}")
            ->with('error', $skipped ? 'Not saved: '.implode('; ', array_unique($skipped)).'. Check the tip, or the match has kicked off.' : null);
    }

    private function date(Request $r): string
    {
        $d = (string) $r->input('date', $r->query('date'));

        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) ? $d : PageRules::today()->toDateString();
    }

    private function fixtures(string $date)
    {
        [$from, $to] = PageRules::dayBounds($date);

        return Fixture::with(['league', 'home', 'away', 'odds', 'predictions'])
            ->whereHas('league', fn ($l) => $l->where('is_active', true))
            ->whereBetween('kickoff_at', [$from, $to->copy()->subSecond()])
            ->orderBy('kickoff_at')->get();
    }
}

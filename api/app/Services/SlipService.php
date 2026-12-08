<?php

namespace App\Services;

use App\Engine\SlipBuilder;
use App\Models\PagePick;
use App\Models\Prediction;
use App\Models\Setting;
use App\Models\Slip;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Builds the day's slips once (07:00 Lagos) and freezes them, so the result
 * on the Results page is the result of the slip people saw.
 */
class SlipService
{
    /** Slip page → slip types shown there. */
    public const PAGES = [
        'sure-2-odds' => ['odds2'],
        '4-sure-odds' => ['odds4'],
        '5-sure-odds' => ['odds5'],
        '10-sure-odds' => ['odds10'],
        'big-odds' => ['odds20', 'odds50'],
        'accumulator-tips' => ['acca_safe', 'acca_medium', 'acca_bold'],
        'banker-of-the-day' => ['banker'],
        'two-sure-correct-score' => ['cs_double'],
        'booking-codes-today' => ['odds2', 'odds5', 'odds10'],
    ];

    public const NAMES = [
        'odds2' => 'Sure 2 odds', 'odds4' => '4 sure odds', 'odds5' => '5 sure odds', 'odds10' => '10 sure odds',
        'odds20' => '20 odds', 'odds50' => '50 odds', 'acca_safe' => 'Safe acca', 'acca_medium' => 'Medium acca',
        'acca_bold' => 'Bold acca', 'banker' => 'Banker of the day', 'cs_double' => 'Two sure correct scores',
    ];

    public function __construct(private PageRules $rules) {}

    /** @return array<string, string> type → "built" / "skipped" / "kept" */
    public function buildFor(Carbon|string $date, bool $rebuild = false, bool $includeStarted = false): array
    {
        $date = $date instanceof Carbon ? $date->toDateString() : $date;
        $report = [];
        $fixtures = $this->rules->fixturesOn([$date])
            ->filter(fn ($f) => $includeStarted || ($f->status === 'scheduled' && $f->kickoff_at->isFuture()));
        $fixtures->each(fn ($f) => $f->predictions->each(fn ($p) => $p->setRelation('fixture', $f)));
        $minOdds = (float) Setting::get('pick_min_odds', 1.10);

        $rated = $this->rules->bestPerFixture($fixtures, true, $minOdds);
        $pool = SlipBuilder::sortPool($rated->map(fn (Prediction $p) => self::poolRow($p))->all());
        // "Very High": the old engine's top rating; BetGenuine's site model rates by price (High up to 1.50,
        // nothing higher), so its very short prices (1.30 or less) count as Very High here
        $veryHigh = array_values(array_filter($pool, fn ($r) => $r['rating'] >= 4 || $r['odds'] <= 1.30));

        $only = $this->onlyType;
        foreach (config('footballpredict.defaults.slips') as $type => $default) {
            if ($only && $only !== $type) {
                continue;
            }
            $spec = Setting::get('slips.'.$type, $default);
            $report[$type] = $this->save($type, $date, SlipBuilder::build($spec['pool'] === 'very_high' ? $veryHigh : $pool, $spec), $rebuild);
        }

        // Banker: the single rated pick with the largest gap and odds of 1.20 or more.
        if (! $only || $only === 'banker') {
            $bankerMin = (float) Setting::get('banker_min_odds', 1.20);
            $banker = collect($pool)->filter(fn ($r) => $r['odds'] >= $bankerMin)->sortByDesc('gap')->first();
            $report['banker'] = $this->save('banker', $date, $banker ? [$banker] : null, $rebuild);
        }

        // Two sure correct scores: page 3's two fixtures (needs a price for each score).
        if (! $only || $only === 'cs_double') {
            $cs = $this->rules->picks('two-sure-correct-score', $date)->filter(fn ($p) => $p->odds)->values();
            $report['cs_double'] = $this->save('cs_double', $date, $cs->count() === 2 ? $cs->map(fn ($p) => self::poolRow($p))->all() : null, $rebuild);
        }

        return $report;
    }

    private ?string $onlyType = null;

    /** Rebuild one slip type for a day (admin), only while none of its legs has kicked off. */
    public function rebuildType(string $type, string $date): string
    {
        $this->onlyType = $type;
        try {
            return $this->buildFor($date, true)[$type] ?? 'skipped';
        } finally {
            $this->onlyType = null;
        }
    }

    /** The site page a slip type appears on. */
    public static function pagePath(string $type): string
    {
        foreach (self::PAGES as $page => $types) {
            if ($page !== 'booking-codes-today' && in_array($type, $types, true)) {
                return '/'.$page;
            }
        }

        return '/sure-2-odds';
    }

    /** Legs lock one hour before the first kick-off. */
    public static function locked(Slip $slip): bool
    {
        $first = $slip->legs->map(fn ($l) => $l->prediction->fixture->kickoff_at)->min();

        return $first && $first->lte(now()->addHour());
    }

    private static function poolRow(Prediction $p): array
    {
        return [
            'id' => $p->id, 'fixture_id' => $p->fixture_id, 'rating' => (int) $p->rating, 'gap' => (float) $p->gap,
            'odds' => (float) $p->odds, 'kickoff' => $p->fixture->kickoff_at->timestamp,
        ];
    }

    private function save(string $type, string $date, ?array $legs, bool $rebuild): string
    {
        $existing = Slip::where('type', $type)->whereDate('date', $date)->first();
        if ($existing && ! $rebuild) {
            return 'kept';
        }
        if ($existing && $rebuild) {
            $started = $existing->legs()->with('prediction.fixture')->get()->contains(fn ($l) => $l->prediction->fixture->kickoff_at->lte(now()->addHour()));
            // never replace a slip people may already have played
            if ($started) {
                return 'kept (a leg kicks off within the hour)';
            }
            $existing->delete();
        }
        if (! $legs) {
            return 'skipped';
        }

        DB::transaction(function () use ($type, $date, $legs) {
            $total = SlipBuilder::totalOdds($legs);
            $slip = Slip::create(['type' => $type, 'date' => $date, 'total_odds' => $total, 'implied_prob' => round(100 / $total, 2)]);
            foreach (array_values($legs) as $i => $leg) {
                $slip->legs()->create(['prediction_id' => $leg['id'], 'odds_at_publish' => $leg['odds'], 'position' => $i]);
                Prediction::whereKey($leg['id'])->update(['is_locked' => true, 'locked_at' => now()]);
            }
            foreach (self::PAGES as $page => $types) {
                if (in_array($type, $types, true)) {
                    PagePick::firstOrCreate(['page_key' => $page, 'date' => $date, 'slip_id' => $slip->id, 'prediction_id' => null], ['position' => array_search($type, $types, true), 'published_at' => now()]);
                }
            }
        });

        return 'built';
    }

    public function slipsOn(string $date): Collection
    {
        return Slip::with(['legs.prediction.fixture.league', 'legs.prediction.fixture.home', 'legs.prediction.fixture.away', 'codes'])
            ->whereDate('date', $date)->get()->keyBy('type');
    }
}

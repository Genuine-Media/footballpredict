<?php

namespace App\Services;

use App\Models\Fixture;
use App\Models\HomepagePick;
use App\Models\League;
use App\Models\Prediction;
use App\Models\Setting;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Every tip page is a saved query over a day's predictions (build spec,
 * "Page rules"). "Rated" means High or Very High; rated picks sort by rating,
 * then gap (largest first), then kick-off. Ratings choose picks and are never
 * sent to the site.
 */
class PageRules
{
    /** Page keys whose picks are single predictions (slip pages are handled by SlipService). */
    public const PICK_PAGES = [
        'home', 'today', 'tomorrow', 'tomorrow-top', 'weekend-top', 'two-sure-correct-score', 'sure-six-straight-win',
        'sure-win-predictions', 'correct-score', '100-sure-predictions', 'draw-predictions',
        'home-win-predictions', 'over-2-5-predictions', 'both-teams-to-score-predictions', 'gg-over-2-5', 'sure-2-odds-single',
    ];

    /** Market preference when a fixture has more than one equally rated pick. */
    private const MARKET_ORDER = ['MAIN' => 0, 'OU25' => 1, 'BTTS' => 2, 'DC' => 3];

    public static function tz(): string
    {
        return config('footballpredict.site_timezone', 'Africa/Lagos');
    }

    public static function today(): Carbon
    {
        return now(self::tz())->startOfDay();
    }

    /** UTC bounds of a site day (Lagos time). */
    public static function dayBounds(Carbon|string $date): array
    {
        $d = $date instanceof Carbon ? $date->copy()->tz(self::tz())->startOfDay() : Carbon::parse($date, self::tz())->startOfDay();

        return [$d->copy()->utc(), $d->copy()->addDay()->utc()];
    }

    /** Saturday and Sunday of "this weekend" for a date. */
    public static function weekendDates(Carbon|string $date): array
    {
        $d = $date instanceof Carbon ? $date->copy()->tz(self::tz())->startOfDay() : Carbon::parse($date, self::tz())->startOfDay();
        $sat = $d->isSunday() ? $d->copy()->subDay() : ($d->isSaturday() ? $d->copy() : $d->copy()->next(Carbon::SATURDAY));

        return [$sat->toDateString(), $sat->copy()->addDay()->toDateString()];
    }

    /** Fixtures on site days, with everything a match row needs. */
    public function fixturesOn(array $dates): Collection
    {
        $q = Fixture::with(['league', 'home', 'away', 'odds', 'predictions'])
            ->whereHas('league', fn ($l) => $l->where('is_active', true));
        $q->where(function ($w) use ($dates) {
            foreach ($dates as $date) {
                [$from, $to] = self::dayBounds($date);
                $w->orWhereBetween('kickoff_at', [$from, $to->copy()->subSecond()]);
            }
        });

        return $q->get()->sortBy(fn (Fixture $f) => [$f->league->sort_order, $f->kickoff_at->timestamp])->values();
    }

    /** Predictions of one market for some fixtures. */
    private function market(Collection $fixtures, string $market): Collection
    {
        return $fixtures->map(fn (Fixture $f) => $f->predictions->firstWhere('market', $market))->filter()->values();
    }

    private function rated(Collection $preds): Collection
    {
        $min = (int) Setting::get('rated_min', 3);

        return $preds->filter(fn (Prediction $p) => $p->rating !== null && $p->rating >= $min)->values();
    }

    /**
     * Goal tips (Over 2.5, GG) rated Normal or better: BetGenuine's site model rates a tip by its
     * price (High only up to 1.50), and goal tips are rarely priced that short.
     */
    private function ratedGoals(Collection $preds): Collection
    {
        $min = min((int) Setting::get('rated_min', 3), 2);

        return $preds->filter(fn (Prediction $p) => $p->rating !== null && $p->rating >= $min)->values();
    }

    public static function isWin(Prediction $p): bool
    {
        return $p->market === 'MAIN' && in_array($p->selection, ['1', '2'], true);
    }

    /** Rating desc, gap desc, kick-off asc. */
    public static function sortRated(Collection $preds): Collection
    {
        return $preds->sort(function (Prediction $x, Prediction $y) {
            return [$y->rating, $y->gap, $x->fixture->kickoff_at->timestamp, self::MARKET_ORDER[$x->market] ?? 9]
                <=> [$x->rating, $x->gap, $y->fixture->kickoff_at->timestamp, self::MARKET_ORDER[$y->market] ?? 9];
        })->values();
    }

    /** The best-rated market per fixture from MAIN, OU25, BTTS (and DC when asked). */
    public function bestPerFixture(Collection $fixtures, bool $withDc = false, float $minOdds = 0): Collection
    {
        $markets = $withDc ? ['MAIN', 'OU25', 'BTTS', 'DC'] : ['MAIN', 'OU25', 'BTTS'];
        $out = collect();
        foreach ($fixtures as $f) {
            $cands = $f->predictions->whereIn('market', $markets)
                ->filter(fn (Prediction $p) => $p->market !== 'MAIN' || self::isWin($p))
                ->filter(fn (Prediction $p) => $p->odds !== null && $p->odds >= $minOdds);
            $cands = $this->rated($cands->values());
            if ($cands->isEmpty()) {
                continue;
            }
            $cands->each(fn ($p) => $p->setRelation('fixture', $f));
            $out->push(self::sortRated($cands)->first());
        }

        return self::sortRated($out);
    }

    /**
     * Picks for one page on one date.
     *
     * @return Collection<int, Prediction> with fixture relations set
     */
    public function picks(string $page, Carbon|string $date): Collection
    {
        $dates = [$date instanceof Carbon ? $date->toDateString() : $date];
        if ($page === 'weekend-top') {
            $dates = self::weekendDates($date);
        }
        $fixtures = $this->fixturesOn($dates);
        $fixtures->each(fn (Fixture $f) => $f->predictions->each(fn ($p) => $p->setRelation('fixture', $f)));
        $main = $this->market($fixtures, 'MAIN');

        return match ($page) {
            'home' => $this->homePicks($fixtures, $dates[0]),
            'today', 'tomorrow' => $main->sortBy(fn ($p) => $p->fixture->kickoff_at->timestamp)->values(),
            'tomorrow-top', 'weekend-top' => $this->bestPerFixture($fixtures)->take(10)->values(),
            'sure-win-predictions' => $this->sureWins($fixtures),
            'sure-six-straight-win' => self::sortRated($this->rated($main->filter(fn ($p) => self::isWin($p))))
                ->sortByDesc('gap')->take(6)->values(),
            'two-sure-correct-score' => $this->twoCorrectScores($fixtures, $main),
            'correct-score' => $this->market($fixtures, 'CS')->sortBy(fn ($p) => $p->fixture->kickoff_at->timestamp)->values(),
            '100-sure-predictions' => $this->hundredSure($fixtures),
            'draw-predictions' => $main->where('selection', 'X')->sortBy(fn ($p) => [$p->gap, $p->fixture->kickoff_at->timestamp])->take(10)->values(),
            'home-win-predictions' => self::sortRated($this->rated($main->where('selection', '1'))),
            'over-2-5-predictions' => self::sortRated($this->ratedGoals($this->market($fixtures, 'OU25')->where('selection', 'O'))),
            'both-teams-to-score-predictions' => self::sortRated($this->ratedGoals($this->market($fixtures, 'BTTS')->where('selection', 'GG'))),
            'gg-over-2-5' => $this->ggAndOver($fixtures),
            'sure-2-odds-single' => $this->sure2Single($fixtures),
            default => collect(),
        };
    }

    /**
     * Sure wins (design: SureWins): one straight result per match, home win,
     * draw or away win, at odds 1.10–1.55 (a 65% chance or more), highest
     * chance first. The main tip when it is a straight result, else the 1X2 favourite.
     */
    private function sureWins(Collection $fixtures): Collection
    {
        return $fixtures->map(function (Fixture $f) {
            $main = $f->predictions->firstWhere('market', 'MAIN');

            return $main && in_array($main->selection, ['1', 'X', '2'], true) ? $main : $f->predictions->firstWhere('market', 'FAV');
        })->filter(fn (?Prediction $p) => $p && $p->odds !== null && $p->odds >= 1.10 && $p->odds <= 1.55)
            ->sortBy(fn (Prediction $p) => [$p->odds, $p->fixture->kickoff_at->timestamp])->values();
    }

    /**
     * Homepage "Football Expert Predictions": "Today's Top Predictions" chosen
     * by staff in the admin come first, in their order; then the tips priced
     * 1.15–1.65 with the highest chance, one per match, up to 10 matches Monday
     * to Thursday and 15 Friday to Sunday (Lagos days).
     */
    private function homePicks(Collection $fixtures, string $date): Collection
    {
        $byId = $fixtures->keyBy('id');
        $staff = HomepagePick::whereDate('date', $date)->where('slot', 'pick')->orderBy('position')->get()
            ->map(function (HomepagePick $h) use ($byId) {
                $f = $byId->get($h->fixture_id);

                return $f?->predictions->first(fn (Prediction $p) => $p->market === $h->market && $p->selection === $h->selection);
            })->filter()->unique('fixture_id')->values();
        $used = $staff->pluck('fixture_id')->flip();

        $min = (float) Setting::get('home_odds_min', 1.15);
        $max = (float) Setting::get('home_odds_max', 1.65);
        $inRange = fn (?Prediction $p) => $p && $p->odds !== null && $p->odds >= $min - 1e-9 && $p->odds <= $max + 1e-9;
        // one tip per match: its main tip when priced in range, else its likeliest other tip in range
        $engine = $fixtures->reject(fn (Fixture $f) => $used->has($f->id))->map(function (Fixture $f) use ($inRange) {
            $main = $f->predictions->firstWhere('market', 'MAIN');
            if ($inRange($main)) {
                return $main;
            }

            return $f->predictions->whereIn('market', ['DC', 'OU25', 'BTTS'])->filter($inRange)->sortBy('odds')->first();
        })->filter()
            // highest chance (100 ÷ odds) first, then homepage leagues, then kick-off
            ->sortBy(fn (Prediction $p) => [$p->odds, $p->fixture->league->is_featured ? 0 : 1, $p->fixture->kickoff_at->timestamp])
            ->values();

        return $staff->concat($engine)->take(max(self::homeCount($date), $staff->count()))->values();
    }

    /** How many matches the homepage lists: 10 Monday to Thursday, 15 Friday to Sunday. */
    public static function homeCount(string $date): int
    {
        $d = Carbon::parse($date, self::tz());

        return in_array($d->dayOfWeekIso, [5, 6, 7], true)
            ? (int) Setting::get('home_count_weekend', 15)
            : (int) Setting::get('home_count_weekday', 10);
    }

    /** The 2 fixtures with the largest gap among rated Win tips: their predicted scores. */
    private function twoCorrectScores(Collection $fixtures, Collection $main): Collection
    {
        $top = self::sortRated($this->rated($main->filter(fn ($p) => self::isWin($p))))->sortByDesc('gap')->take(2);

        return $top->map(fn (Prediction $p) => $p->fixture->predictions->firstWhere('market', 'CS'))->filter()->values();
    }

    /** The top pick in each of: Win, double chance, Over 2.5, GG. */
    private function hundredSure(Collection $fixtures): Collection
    {
        $out = collect();
        $win = self::sortRated($this->market($fixtures, 'MAIN')->filter(fn ($p) => self::isWin($p) && $p->rating))->first();
        $dc = self::sortRated($this->market($fixtures, 'DC')->filter(fn ($p) => $p->rating && $p->selection !== '12'))->first();
        $over = self::sortRated($this->market($fixtures, 'OU25')->where('selection', 'O')->filter(fn ($p) => $p->rating))->first();
        $gg = self::sortRated($this->market($fixtures, 'BTTS')->where('selection', 'GG')->filter(fn ($p) => $p->rating))->first();
        foreach ([$win, $dc, $over, $gg] as $p) {
            if ($p) {
                $out->push($p);
            }
        }

        return $out;
    }

    /** Fixtures where GG and Over 2.5 are both rated. Returns the BTTS picks. */
    private function ggAndOver(Collection $fixtures): Collection
    {
        $min = min((int) Setting::get('rated_min', 3), 2); // goal tips: Normal or better (see ratedGoals)
        $out = collect();
        foreach ($fixtures as $f) {
            $gg = $f->predictions->first(fn ($p) => $p->market === 'BTTS' && $p->selection === 'GG' && $p->rating >= $min);
            $ov = $f->predictions->first(fn ($p) => $p->market === 'OU25' && $p->selection === 'O' && $p->rating >= $min);
            if ($gg && $ov) {
                $out->push($gg);
            }
        }

        return self::sortRated($out);
    }

    /** One rated pick with odds between 1.85 and 2.20 (Sure 2 Odds, single match). */
    private function sure2Single(Collection $fixtures): Collection
    {
        $lo = (float) Setting::get('sure2_single_min', 1.85);
        $hi = (float) Setting::get('sure2_single_max', 2.20);
        $pool = collect();
        foreach ($fixtures as $f) {
            foreach ($f->predictions->whereIn('market', ['MAIN', 'OU25', 'BTTS']) as $p) {
                if (($p->market !== 'MAIN' || self::isWin($p)) && $p->odds >= $lo && $p->odds <= $hi) {
                    $pool->push($p);
                }
            }
        }

        return self::sortRated($this->rated($pool))->take(1)->values();
    }

    /** Featured leagues in display order, with counts of upcoming predicted matches. */
    public function leagueNav(): array
    {
        $counts = Fixture::whereBetween('kickoff_at', [now(), now()->addDays(5)])
            ->selectRaw('league_id, count(*) as n')->groupBy('league_id')->pluck('n', 'league_id');

        // Homepage leagues always; every other league while it has matches coming up.
        return League::where('is_active', true)->orderByDesc('is_featured')->orderBy('sort_order')->get()
            ->filter(fn (League $l) => $l->is_featured || ($counts[$l->id] ?? 0) > 0)
            ->map(fn (League $l) => $l->summary() + ['count' => (int) ($counts[$l->id] ?? 0)])->values()->all();
    }
}

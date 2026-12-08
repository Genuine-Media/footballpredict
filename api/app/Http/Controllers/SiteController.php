<?php

namespace App\Http\Controllers;

use App\Http\Presenters\FixturePresenter as P;
use App\Models\Fixture;
use App\Models\HomepagePick;
use App\Models\JobRun;
use App\Models\League;
use App\Models\LeagueStat;
use App\Models\MatchAnalysis;
use App\Models\PagePick;
use App\Models\PageStat;
use App\Models\SeoPage;
use App\Models\Prediction;
use App\Models\Setting;
use App\Models\Slip;
use App\Models\Team;
use App\Models\TeamStat;
use App\Services\PageRules;
use App\Services\ResultsService;
use App\Services\SlipService;
use App\Services\TrendsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Read-only JSON for the Next.js site. Every response carries the site date
 * (Lagos time) and the last successful data check.
 */
class SiteController extends Controller
{
    /** Where FootyStats keeps its images; the site's league badges add it back. */
    public const LOGO_BASE = 'https://cdn.footystats.org/img/';

    public function __construct(
        private PageRules $rules,
        private SlipService $slips,
        private TrendsService $trends,
    ) {}

    private function date(Request $r, string $default = 'today'): string
    {
        $v = $r->query('date', $default);
        $today = PageRules::today();

        return match ($v) {
            'today' => $today->toDateString(),
            'tomorrow' => $today->copy()->addDay()->toDateString(),
            'yesterday' => $today->copy()->subDay()->toDateString(),
            default => preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : $today->toDateString(),
        };
    }

    private function base(): array
    {
        $last = JobRun::lastOk('import');

        return [
            'today' => PageRules::today()->toDateString(),
            'timezone' => PageRules::tz(),
            'last_check' => $last?->toIso8601ZuluString(),
            'live_count' => Fixture::where('status', 'live')->whereNotIn('live_status', ['FT', 'AET', 'PEN'])->count(),
        ];
    }

    private function ok(array $data, int $maxAge = 60): JsonResponse
    {
        return response()->json($this->base() + $data)->header('Cache-Control', "public, max-age={$maxAge}");
    }

    /** Leagues for menus, with upcoming match counts. */
    public function meta(): JsonResponse
    {
        return $this->ok(['leagues' => $this->rules->leagueNav(), 'contact' => self::contact(), 'logos' => self::logos()], 300);
    }

    /**
     * League code => logo, for the badges on every page. Addresses on FootyStats' image server are
     * sent without their common start (the site adds it back) to keep every page small.
     */
    public static function logos(): array
    {
        return League::where('is_active', true)->whereNotNull('image')->pluck('image', 'code')
            ->map(fn (string $url) => str_starts_with($url, self::LOGO_BASE) ? substr($url, strlen(self::LOGO_BASE)) : $url)
            ->all();
    }

    /** WhatsApp and Telegram buttons (admin: Contact links). Empty values hide the button. */
    public static function contact(): array
    {
        $wa = preg_replace('/\D+/', '', (string) Setting::get('contact_whatsapp', ''));
        $tg = trim((string) Setting::get('contact_telegram', ''));
        if ($tg !== '' && str_starts_with($tg, '@')) {
            $tg = 'https://t.me/'.substr($tg, 1);
        }

        return ['whatsapp' => $wa !== '' ? 'https://wa.me/'.$wa : null, 'telegram' => $tg !== '' ? $tg : null];
    }

    /** Per-page SEO overrides set in the admin, keyed by path. */
    public function seo(): JsonResponse
    {
        $pages = SeoPage::all()->reject(fn (SeoPage $p) => $p->isEmpty())->mapWithKeys(fn (SeoPage $p) => [$p->path => $p->toSite()]);

        return response()->json(['pages' => (object) $pages->all()])->header('Cache-Control', 'public, max-age=300');
    }

    public function home(Request $r): JsonResponse
    {
        $date = $this->date($r);
        $today = PageRules::today();
        $days = [];
        // The design's day list: six days back, today and six days ahead (other dates through "Other").
        for ($i = -6; $i <= 6; $i++) {
            $d = $today->copy()->addDays($i);
            $days[] = ['date' => $d->toDateString(), 'weekday' => $d->format('D'), 'day' => $d->format('j M'), 'is_today' => $i === 0];
        }
        $picks = $this->rules->picks('home', $date);
        $groups = $picks->groupBy(fn ($p) => $p->fixture->league->code)->map(fn ($list) => [
            'league' => $list->first()->fixture->league->summary(),
            'matches' => $list->map(fn ($p) => P::card($p->fixture) + ['pick' => P::tip($p)])->values()->all(),
        ])->values()->all();

        $slips = $this->slips->slipsOn($today->toDateString());

        return $this->ok([
            'date' => $date,
            'days' => $days,
            'groups' => $groups,
            'top_match' => $this->topMatch($date),
            'staff_picks' => HomepagePick::whereDate('date', $date)->where('slot', 'pick')->count(),
            'desk_picks' => $this->deskPicks($today->toDateString()),
            'sure2' => $slips->has('odds2') ? $this->slipJson($slips['odds2']) : null,
            'slips' => $slips->except('odds2')->map(fn ($s) => [
                'type' => $s->type, 'name' => SlipService::NAMES[$s->type] ?? $s->type, 'total_odds' => $s->total_odds,
                'legs' => $s->legs->count(), 'status' => $s->status, 'page' => $this->pageForType($s->type),
            ])->values()->all(),
            'trends' => array_slice($this->trends->forDates([$today->toDateString()], 12), 0, 3),
            'leaders' => ['wins' => $this->trends->leaders('wins', 3), 'over25' => $this->trends->leaders('over25', 3)],
            'leagues' => $this->rules->leagueNav(),
            'stats' => ResultsService::stats('home'),
            'articles' => app(\App\Services\PreviewService::class)->latest(4),
        ]);
    }

    /**
     * "Free Expert Tips": tips a person checked in the admin panel come first.
     * Until then the engine's strongest picks fill the three cards, without a
     * "checked" mark.
     */
    private function deskPicks(string $date): array
    {
        $fixtures = $this->rules->fixturesOn([$date]);
        $fixtures->each(fn ($f) => $f->predictions->each(fn ($p) => $p->setRelation('fixture', $f)));

        // "Best Bets Today" chosen by staff in the admin replace the automatic cards
        $staff = $this->staffPicks($date, 'best', $fixtures);
        if ($staff->isNotEmpty()) {
            return $staff->map(fn (Prediction $p) => ['tag' => 'Best Bet', 'label' => self::tipLabel($p), 'pick' => P::pick($p), 'checked' => true])->values()->all();
        }

        $all = $fixtures->flatMap(fn ($f) => $f->predictions)->filter(fn ($p) => $p->market !== 'FAV' && $p->market !== 'CS');
        $checked = $all->filter(fn ($p) => $p->checked_by);
        $used = [];
        $pick = function (string $tag, callable $filter) use ($all, $checked, &$used) {
            $pool = $checked->filter($filter)->reject(fn ($p) => in_array($p->fixture_id, $used, true));
            if ($pool->isEmpty()) {
                $pool = PageRules::sortRated($all->filter($filter)->filter(fn ($p) => $p->rating >= 3)->reject(fn ($p) => in_array($p->fixture_id, $used, true)));
            }
            $p = $pool->first();
            if (! $p) {
                return null;
            }
            $used[] = $p->fixture_id;

            return ['tag' => $tag, 'label' => self::tipLabel($p), 'pick' => P::pick($p), 'checked' => (bool) $p->checked_by];
        };

        return array_values(array_filter([
            $pick('Best Bet', fn ($p) => PageRules::isWin($p) && $p->odds >= 1.20),
            $pick('Goal Bet', fn ($p) => ($p->market === 'BTTS' && $p->selection === 'GG') || ($p->market === 'OU25' && $p->selection === 'O')),
            $pick('Value Bet', fn ($p) => in_array($p->market, ['MAIN', 'OU25', 'BTTS'], true) && $p->odds >= 1.70),
        ]));
    }

    /** Staff homepage picks of one slot as the fixtures' predictions, in the staff's order. */
    private function staffPicks(string $date, string $slot, Collection $fixtures): Collection
    {
        $byId = $fixtures->keyBy('id');

        return HomepagePick::whereDate('date', $date)->where('slot', $slot)->orderBy('position')->get()
            ->map(fn (HomepagePick $h) => $byId->get($h->fixture_id)?->predictions->first(fn (Prediction $p) => $p->market === $h->market && $p->selection === $h->selection))
            ->filter()->values();
    }

    /** The Top Match staff chose for a date, with its expert analysis once published. */
    private function topMatch(string $date): ?array
    {
        $fixtures = $this->rules->fixturesOn([$date]);
        $fixtures->each(fn ($f) => $f->predictions->each(fn ($p) => $p->setRelation('fixture', $f)));
        $p = $this->staffPicks($date, 'top', $fixtures)->first();
        if (! $p) {
            return null;
        }
        $a = MatchAnalysis::where('fixture_id', $p->fixture_id)->where('status', 'published')->first();

        return ['label' => self::tipLabel($p), 'pick' => P::pick($p), 'analysis' => $a ? array_intersect_key($a->toSite(), array_flip(['analyst', 'headline', 'summary'])) : null];
    }

    public static function tipLabel(Prediction $p): string
    {
        $f = $p->fixture;

        return match ($p->market.':'.$p->selection) {
            'MAIN:1', 'FAV:1' => $f->home->name.' to win',
            'MAIN:2', 'FAV:2' => $f->away->name.' to win',
            'MAIN:X', 'FAV:X' => 'Draw',
            'MAIN:1X', 'DC:1X' => $f->home->name.' or draw',
            'MAIN:X2', 'DC:X2' => $f->away->name.' or draw',
            'MAIN:12', 'DC:12' => 'Either team to win',
            'OU25:O' => 'Over 2.5 goals',
            'OU25:U' => 'Under 2.5 goals',
            'BTTS:GG' => 'Both teams score',
            'BTTS:NG' => 'Not both teams score',
            default => 'Correct score '.$p->selection,
        };
    }

    /** Today, tomorrow, any date, or the weekend: every fixture with tips. */
    public function matches(Request $r): JsonResponse
    {
        $page = $r->query('page', 'today');
        $date = $this->date($r, $page === 'tomorrow' ? 'tomorrow' : 'today');
        $dates = $page === 'weekend' ? PageRules::weekendDates($date) : [$date];
        $fixtures = $this->rules->fixturesOn($dates);

        $data = [
            'page' => $page,
            'date' => $date,
            'dates' => $dates,
            'days' => collect($dates)->map(fn ($d) => [
                'date' => $d,
                'groups' => P::groups($fixtures->filter(fn ($f) => $f->kickoff_at->copy()->tz(PageRules::tz())->toDateString() === $d)),
            ])->all(),
            'counts' => [
                'all' => $fixtures->count(),
                'live' => $fixtures->filter(fn ($f) => in_array(P::state($f), ['live', 'ht'], true))->count(),
                'up' => $fixtures->filter(fn ($f) => P::state($f) === 'up')->count(),
                'ft' => $fixtures->filter(fn ($f) => P::state($f) === 'ft')->count(),
            ],
            'first_kickoff' => $fixtures->filter(fn ($f) => P::state($f) === 'up')->min('kickoff_at')?->toIso8601ZuluString(),
            'leagues' => $this->rules->leagueNav(),
        ];
        if ($page === 'tomorrow' || $page === 'weekend') {
            $key = $page === 'weekend' ? 'weekend-top' : 'tomorrow-top';
            $data['top'] = $this->rules->picks($key, $date)->map(fn ($p) => P::pick($p))->values()->all();
        }
        $data['stats'] = ResultsService::stats(match ($page) { 'weekend' => 'weekend-top', 'tomorrow' => 'tomorrow-top', default => $page });

        return $this->ok($data);
    }

    public function live(): JsonResponse
    {
        $fixtures = Fixture::with(['league', 'home', 'away', 'odds', 'predictions'])->where('status', 'live')
            ->orderBy('kickoff_at')->get();

        return $this->ok(['groups' => P::groups($fixtures), 'count' => $fixtures->count()], 20);
    }

    /** A tip page: its picks for a date, plus any second list, plus its hit rate. */
    public function page(Request $r, string $key): JsonResponse
    {
        abort_unless(in_array($key, PageRules::PICK_PAGES, true), 404);
        $date = $this->date($r);
        $data = [
            'page' => $key,
            'date' => $date,
            'picks' => $this->rules->picks($key, $date)->map(fn ($p) => P::pick($p))->values()->all(),
            'stats' => ResultsService::stats($key),
        ];
        if ($key === 'both-teams-to-score-predictions') {
            $data['also'] = $this->rules->picks('gg-over-2-5', $date)->map(fn ($p) => P::pick($p))->values()->all();
            $data['also_stats'] = ResultsService::stats('gg-over-2-5');
        }
        if ($key === 'two-sure-correct-score') {
            $slip = Slip::with(['legs.prediction.fixture.league', 'legs.prediction.fixture.home', 'legs.prediction.fixture.away', 'codes'])
                ->where('type', 'cs_double')->whereDate('date', $date)->first();
            $data['slip'] = $slip ? $this->slipJson($slip) : null;
            $data['record'] = $this->record('cs_double');
        }

        return $this->ok($data);
    }

    /** A slip page: the day's slips of its types, booking codes and each type's recent record. */
    public function slipPage(Request $r, string $page): JsonResponse
    {
        abort_unless(isset(SlipService::PAGES[$page]), 404);
        $date = $this->date($r);
        $slips = $this->slips->slipsOn($date);
        $types = SlipService::PAGES[$page];
        $data = [
            'page' => $page,
            'date' => $date,
            'slips' => collect($types)->map(fn ($t) => [
                'type' => $t, 'name' => SlipService::NAMES[$t],
                'slip' => $slips->has($t) ? $this->slipJson($slips[$t]) : null,
                'record' => $this->record($t),
            ])->filter(fn ($s) => $page !== 'booking-codes-today' || ($s['slip'] && count($s['slip']['codes'])))->values()->all(),
            'stats' => ResultsService::stats($page),
        ];
        if ($page === 'sure-2-odds') {
            $data['single'] = $this->rules->picks('sure-2-odds-single', $date)->map(fn ($p) => P::pick($p))->first();
        }

        return $this->ok($data);
    }

    /** /sure-2-odds and the other slips (design: Slip): one slip for yesterday, today and tomorrow. */
    public function slipView(string $key): JsonResponse
    {
        abort_unless(isset(\App\Services\SlipBoardService::TYPES[$key]), 404);

        return $this->ok(app(\App\Services\SlipBoardService::class)->view($key));
    }

    public function slipsToday(Request $r): JsonResponse
    {
        $date = $this->date($r);

        return $this->ok(['date' => $date, 'slips' => $this->slips->slipsOn($date)->map(fn ($s) => $this->slipJson($s))->values()->all()]);
    }

    private function pageForType(string $type): string
    {
        foreach (SlipService::PAGES as $page => $types) {
            if ($page !== 'booking-codes-today' && in_array($type, $types, true)) {
                return '/'.$page;
            }
        }

        return '/sure-2-odds';
    }

    private function slipJson(Slip $s): array
    {
        return [
            'type' => $s->type,
            'name' => SlipService::NAMES[$s->type] ?? $s->type,
            'date' => $s->date->toDateString(),
            'total_odds' => $s->total_odds,
            'chance' => $s->implied_prob ? round($s->implied_prob, 1) : null,
            'status' => $s->status,
            'legs' => $s->legs->map(fn ($l) => P::tip($l->prediction) + [
                'odds' => $l->odds_at_publish,
                'chance' => (int) round(100 / $l->odds_at_publish),
                'result' => $l->result,
                'label' => self::tipLabel($l->prediction),
                'fixture' => P::card($l->prediction->fixture),
            ])->values()->all(),
            'codes' => $s->codes->mapWithKeys(fn ($c) => [$c->bookmaker => $c->code])->all(),
            'page' => $this->pageForType($s->type),
        ];
    }

    /** Last 7 days of one slip type: total odds and result. */
    private function record(string $type, int $days = 7): array
    {
        $from = PageRules::today()->subDays($days)->toDateString();

        return Slip::where('type', $type)->whereDate('date', '>=', $from)->whereDate('date', '<', PageRules::today()->toDateString())
            ->orderByDesc('date')->get()
            ->map(fn ($s) => ['date' => $s->date->toDateString(), 'total_odds' => $s->total_odds, 'status' => $s->status])->all();
    }

    /** Match page by its URL. The same URL serves the pairing's next meeting each season. */
    public function match(Request $r): JsonResponse
    {
        $path = trim((string) $r->query('path'), '/');
        $parts = explode('/', $path);
        abort_unless(count($parts) === 3, 404);
        [$country, $leagueSlug, $slug] = $parts;
        $league = League::where('country_slug', $country)->where('league_slug', $leagueSlug)->firstOrFail();
        $candidates = Fixture::where('league_id', $league->id)->where('slug', $slug)->orderBy('kickoff_at')->get();
        abort_if($candidates->isEmpty(), 404);
        // the next meeting if there is one within the current season, else the latest one
        $fixture = $candidates->first(fn ($f) => $f->kickoff_at->isAfter(now()->subHours(36))) ?? $candidates->last();
        $fixture->load(['league', 'home', 'away', 'odds', 'predictions', 'season']);

        $form = fn (int $teamId) => Fixture::with(['home', 'away', 'league'])->where('status', 'finished')
            ->where('kickoff_at', '<', $fixture->kickoff_at)
            ->where(fn ($q) => $q->where('home_team_id', $teamId)->orWhere('away_team_id', $teamId))
            ->latest('kickoff_at')->limit(6)->get()
            ->map(fn ($f) => [
                'date' => $f->kickoff_at->toIso8601ZuluString(),
                'path' => $f->path(),
                'venue' => $f->home_team_id === $teamId ? 'H' : 'A',
                'opponent' => ($f->home_team_id === $teamId ? $f->away : $f->home)->summary(),
                'score' => $f->ft_home.'-'.$f->ft_away,
                'result' => \App\Services\PredictionService::resultFor($f, $teamId),
                'competition' => $f->league->name,
                'same_competition' => $f->season_id === $fixture->season_id,
            ])->all();

        $h2h = Fixture::with(['home', 'away', 'league'])->where('status', 'finished')
            ->where('id', '!=', $fixture->id)
            ->where(fn ($q) => $q->where(fn ($a) => $a->where('home_team_id', $fixture->home_team_id)->where('away_team_id', $fixture->away_team_id))
                ->orWhere(fn ($a) => $a->where('home_team_id', $fixture->away_team_id)->where('away_team_id', $fixture->home_team_id)))
            ->latest('kickoff_at')->limit(10)->get();
        $h2hSummary = ['meetings' => $h2h->count(), 'home_wins' => 0, 'draws' => 0, 'away_wins' => 0, 'since' => $h2h->last()?->kickoff_at->toDateString()];
        foreach ($h2h as $g) {
            $winner = $g->ft_home === $g->ft_away ? null : ($g->ft_home > $g->ft_away ? $g->home_team_id : $g->away_team_id);
            $winner === null ? $h2hSummary['draws']++ : ($winner === $fixture->home_team_id ? $h2hSummary['home_wins']++ : $h2hSummary['away_wins']++);
        }

        $table = $fixture->season_id ? TeamStat::with('team')->where('season_id', $fixture->season_id)->orderBy('position')->get()
            ->map(fn ($s) => $this->tableRow($s) + ['highlight' => in_array($s->team_id, [$fixture->home_team_id, $fixture->away_team_id], true)])->all() : [];

        $homeStat = TeamStat::where('team_id', $fixture->home_team_id)->where('season_id', $fixture->season_id)->first();
        $awayStat = TeamStat::where('team_id', $fixture->away_team_id)->where('season_id', $fixture->season_id)->first();
        $recent = fn ($teamId) => Fixture::where('status', 'finished')->where(fn ($q) => $q->where('home_team_id', $teamId)->orWhere('away_team_id', $teamId))
            ->where('kickoff_at', '>', now()->subDays(120))->count();
        $minMatches = (int) Setting::get('index_min_matches', 5);

        $more = $this->rules->fixturesOn([$fixture->kickoff_at->copy()->tz(PageRules::tz())->toDateString()])
            ->where('league_id', $league->id)->where('id', '!=', $fixture->id)->take(8)->map(fn ($f) => P::card($f))->values()->all();

        return $this->ok([
            'match' => P::card($fixture) + [
                'stadium' => $fixture->stadium,
                'season' => $fixture->season?->label,
                'xg' => $fixture->xg_home !== null ? ['home' => $fixture->xg_home, 'away' => $fixture->xg_away] : null,
                'ht' => $fixture->ht_home !== null ? ['home' => $fixture->ht_home, 'away' => $fixture->ht_away] : null,
                'corners' => $fixture->corners_home !== null && $fixture->status === 'finished' ? ['home' => $fixture->corners_home, 'away' => $fixture->corners_away] : null,
                'labels' => $fixture->predictions->mapWithKeys(fn ($p) => [$p->market => self::tipLabel($p->setRelation('fixture', $fixture))])->all(),
                'analysis' => MatchAnalysis::where('fixture_id', $fixture->id)->where('status', 'published')->first()?->toSite(),
            ],
            'league' => $league->summary(),
            'form' => ['home' => $form($fixture->home_team_id), 'away' => $form($fixture->away_team_id)],
            'team_stats' => ['home' => $homeStat ? $this->statLine($homeStat) : null, 'away' => $awayStat ? $this->statLine($awayStat) : null],
            'h2h' => ['summary' => $h2hSummary, 'matches' => $h2h->map(fn ($g) => [
                'date' => $g->kickoff_at->toIso8601ZuluString(), 'home' => $g->home->summary(), 'away' => $g->away->summary(),
                'score' => $g->ft_home.'-'.$g->ft_away, 'competition' => $g->league->name, 'path' => $g->path(),
            ])->all()],
            'table' => $table,
            'league_stats' => $this->leagueStatLine($league, $fixture->season_id),
            'more' => $more,
            'indexable' => $recent($fixture->home_team_id) >= $minMatches && $recent($fixture->away_team_id) >= $minMatches,
            'canonical' => $fixture->path(),
            'page' => app(\App\Services\MatchPageService::class)->build($fixture) + ['article' => app(\App\Services\PreviewService::class)->pathFor($fixture)],
        ], 60);
    }

    private function tableRow(TeamStat $s): array
    {
        return [
            'position' => $s->position, 'team' => $s->team->summary(), 'played' => $s->played, 'won' => $s->won, 'drawn' => $s->drawn,
            'lost' => $s->lost, 'gf' => $s->goals_for, 'ga' => $s->goals_against, 'gd' => $s->goals_for - $s->goals_against,
            'points' => $s->points, 'form' => $s->form, 'ppg' => $s->ppg, 'ppg_last6' => $s->ppg_last6,
        ];
    }

    private function statLine(TeamStat $s): array
    {
        return $this->tableRow($s) + [
            'gf_avg' => $s->goals_for_avg, 'ga_avg' => $s->goals_against_avg, 'over25_pct' => $s->over25_pct,
            'btts_pct' => $s->btts_pct, 'clean_sheet_pct' => $s->clean_sheet_pct, 'failed_to_score_pct' => $s->failed_to_score_pct,
            'home' => $s->home, 'away' => $s->away, 'streaks' => $s->streaks,
        ];
    }

    private function leagueStatLine(League $league, ?int $seasonId): ?array
    {
        $s = $seasonId ? LeagueStat::where('league_id', $league->id)->where('season_id', $seasonId)->first() : null;

        return $s ? [
            'matches' => $s->matches, 'goals_avg' => $s->goals_avg, 'over15_pct' => $s->over15_pct, 'over25_pct' => $s->over25_pct,
            'btts_pct' => $s->btts_pct, 'home_win_pct' => $s->home_win_pct, 'draw_pct' => $s->draw_pct, 'away_win_pct' => $s->away_win_pct,
            'corners_avg' => $s->corners_avg,
        ] : null;
    }

    private function findLeague(Request $r): League
    {
        $q = League::where('is_active', true);
        if ($r->query('code')) {
            return $q->where('code', strtoupper($r->query('code')))->firstOrFail();
        }

        return $q->where('country_slug', $r->query('country'))->where('league_slug', $r->query('league'))->firstOrFail();
    }

    /** League page: this week's fixtures with picks, table, form, top 3 picks, last week's results. */
    public function league(Request $r): JsonResponse
    {
        $league = $this->findLeague($r);
        $season = $league->currentSeason();
        $today = PageRules::today();
        $week = collect(range(0, 6))->map(fn ($i) => $today->copy()->addDays($i)->toDateString())->all();
        $fixtures = $this->rules->fixturesOn($week)->where('league_id', $league->id)->values();
        $fixtures->each(fn ($f) => $f->predictions->each(fn ($p) => $p->setRelation('fixture', $f)));
        $top = $this->rules->bestPerFixture($fixtures->filter(fn ($f) => $f->status === 'scheduled'))->take(3)->values();

        $last = Fixture::with(['league', 'home', 'away', 'odds', 'predictions'])->where('league_id', $league->id)
            ->where('status', 'finished')->where('kickoff_at', '>=', $today->copy()->subDays(7)->utc())
            ->where('kickoff_at', '<', $today->copy()->utc())->orderByDesc('kickoff_at')->get();

        $stats = $season ? TeamStat::with('team')->where('season_id', $season->id)->orderBy('position')->get() : collect();

        return $this->ok([
            'league' => $league->summary() + ['season' => $season?->label],
            'days' => collect($week)->map(fn ($d) => [
                'date' => $d,
                'matches' => $fixtures->filter(fn ($f) => $f->kickoff_at->copy()->tz(PageRules::tz())->toDateString() === $d)->map(fn ($f) => P::card($f))->values()->all(),
            ])->filter(fn ($d) => count($d['matches']))->values()->all(),
            'top' => $top->map(fn ($p) => P::pick($p) + ['label' => self::tipLabel($p)])->all(),
            'last_week' => $last->map(fn ($f) => P::card($f))->values()->all(),
            'table' => $stats->map(fn ($s) => $this->statLine($s))->values()->all(),
            'league_stats' => $this->leagueStatLine($league, $season?->id),
            'leagues' => $this->rules->leagueNav(),
            'page' => app(\App\Services\LeaguePageService::class)->build($league, $season) + ['previews' => app(\App\Services\PreviewService::class)->forLeague($league)],
        ]);
    }

    /** /competitions: every league we cover, by country, with its matches in the next seven days. */
    public function competitions(): JsonResponse
    {
        $leagues = Cache::remember('fp:competitions', 600, function () {
            $counts = Fixture::whereBetween('kickoff_at', [now(), now()->addDays(7)])
                ->selectRaw('league_id, count(*) as n')->groupBy('league_id')->pluck('n', 'league_id');

            return League::where('is_active', true)->orderBy('sort_order')->orderBy('name')->get()
                ->map(fn (League $l) => $l->summary() + ['count' => (int) ($counts[$l->id] ?? 0)])->values()->all();
        });

        return $this->ok($this->base() + ['leagues' => $leagues], 600);
    }

    /** /statistics (design: Stats): trend lists with each team's next match, top trends, league trends. */
    public function statistics(): JsonResponse
    {
        // the whole season of every active league: worked out once every 10 minutes, not on each visit
        $data = Cache::remember('fp:statistics:'.PageRules::today()->toDateString(), 600, fn () => app(\App\Services\StreaksService::class)->statsPage());

        return $this->ok($data, 600);
    }

    public function leagueStatistics(Request $r): JsonResponse
    {
        $league = $this->findLeague($r);
        $season = $league->currentSeason();
        $stats = $season ? TeamStat::with('team')->where('season_id', $season->id)->orderBy('position')->get() : collect();

        return $this->ok([
            'league' => $league->summary() + ['season' => $season?->label],
            'league_stats' => $this->leagueStatLine($league, $season?->id),
            'teams' => $stats->map(fn ($s) => $this->statLine($s))->values()->all(),
            'leagues' => $this->rules->leagueNav(),
        ], 600);
    }

    /** /trends (design: Trends): each match's stand-out trends, today to three days ahead. */
    public function trends(Request $r): JsonResponse
    {
        $data = Cache::remember('fp:trends:'.PageRules::today()->toDateString(), 300, fn () => app(\App\Services\StreaksService::class)->trendsPage(3));

        return $this->ok($data, 300);
    }

    /** Results: one day's page picks, won or lost, and every page's hit rate. */
    public function results(Request $r): JsonResponse
    {
        $date = $this->date($r, 'yesterday');
        $picks = PagePick::with(['prediction.fixture.league', 'prediction.fixture.home', 'prediction.fixture.away',
            'slip.legs.prediction.fixture.league', 'slip.legs.prediction.fixture.home', 'slip.legs.prediction.fixture.away', 'slip.codes'])
            ->whereDate('date', $date)->orderBy('page_key')->orderBy('position')->get();

        $pages = $picks->groupBy('page_key')->map(fn (Collection $rows, $key) => [
            'page' => $key,
            'picks' => $rows->filter(fn ($p) => $p->prediction)->map(fn ($p) => P::compact($p->prediction))->values()->all(),
            'slips' => $rows->filter(fn ($p) => $p->slip)->map(fn ($p) => $this->slipJson($p->slip))->values()->all(),
            'won' => $rows->filter(fn ($p) => ($p->prediction?->result ?? $p->slip?->status) === 'won')->count(),
            'settled' => $rows->filter(fn ($p) => in_array($p->prediction?->result ?? $p->slip?->status, ['won', 'lost'], true))->count(),
        ])->values()->all();

        $stats = PageStat::all()->groupBy('page_key')->map(fn ($rows) => $rows->keyBy('window_days')->map(fn ($s) => ['won' => $s->won, 'settled' => $s->settled, 'rate' => $s->hit_rate]))->all();

        $markets = Prediction::whereNotNull('result')->where('result', '!=', 'void')->whereIn('market', ['MAIN', 'DC', 'OU25', 'BTTS', 'CS', 'FAV'])
            ->where('settled_at', '>=', now()->subDays(30))
            ->selectRaw("market, sum(case when result = 'won' then 1 else 0 end) as won, count(*) as settled")->groupBy('market')->get()
            ->mapWithKeys(fn ($m) => [$m->market => ['won' => (int) $m->won, 'settled' => (int) $m->settled, 'rate' => $m->settled ? round(100 * $m->won / $m->settled, 1) : null]])->all();

        $slipRecords = collect(SlipService::NAMES)->map(fn ($name, $type) => ['type' => $type, 'name' => $name, 'page' => $this->pageForType($type), 'record' => $this->record($type)])
            ->filter(fn ($r) => count($r['record']))->values()->all();

        return $this->ok(['date' => $date, 'pages' => $pages, 'stats' => $stats, 'markets' => $markets, 'slip_records' => $slipRecords,
            'feed' => $this->resultsFeed($date), 'slips' => app(\App\Services\SlipBoardService::class)->records()], 300);
    }

    /**
     * The Results page (design: Results): finished matches with a tip on the
     * asked day and the six days before it, newest day first, by league.
     */
    private function resultsFeed(string $date): array
    {
        $dates = [];
        for ($i = 0; $i < 7; $i++) {
            $dates[] = \Carbon\Carbon::parse($date)->subDays($i)->toDateString();
        }
        $fixtures = $this->rules->fixturesOn($dates)
            ->filter(fn (Fixture $f) => $f->status === 'finished' && $f->ft_home !== null && $f->predictions->firstWhere('market', 'MAIN'));
        $byDay = $fixtures->groupBy(fn (Fixture $f) => $f->kickoff_at->copy()->tz(PageRules::tz())->toDateString());

        return array_map(fn ($d) => ['date' => $d, 'groups' => P::groups($byDay->get($d, collect()))], $dates);
    }

    /** /match-previews (design: Previews): today's and tomorrow's previews by league. */
    public function previews(): JsonResponse
    {
        return $this->ok(app(\App\Services\PreviewService::class)->list(), 300);
    }

    /** One match preview (design: Article). */
    public function preview(Request $r): JsonResponse
    {
        $svc = app(\App\Services\PreviewService::class);
        $f = $svc->find((string) $r->query('slug'));
        $article = $f ? $svc->article($f) : null;
        abort_unless($article, 404);

        return $this->ok(['article' => $article], 300);
    }

    /** /blog (design: Blog). */
    public function blog(): JsonResponse
    {
        return $this->ok(app(\App\Services\BlogService::class)->index(), 300);
    }

    /** One blog post. */
    public function blogPost(Request $r): JsonResponse
    {
        $out = app(\App\Services\BlogService::class)->post((string) $r->query('slug'));
        abort_unless($out, 404);

        return $this->ok($out, 300);
    }

    /** A read of a post, for "Most read this week". */
    public function blogView(Request $r): JsonResponse
    {
        app(\App\Services\BlogService::class)->view((string) $r->input('slug'));

        return response()->json(['ok' => true])->header('Cache-Control', 'no-store');
    }

    /** Booking code converter (design: Convert). */
    public function convert(Request $r): JsonResponse
    {
        $books = array_keys(config('footballpredict.convert.bookies'));
        $v = $r->validate([
            'from' => ['required', 'in:'.implode(',', $books)],
            'to' => ['required', 'in:'.implode(',', $books), 'different:from'],
            'code' => ['required', 'string', 'max:40', 'regex:/^[A-Za-z0-9-]+$/'],
            'country' => ['required', 'in:'.implode(',', config('footballpredict.convert.countries'))],
        ], [
            'code.required' => 'Enter a booking code to convert.',
            'code.regex' => 'A booking code has only letters and numbers.',
            'to.different' => 'Pick two different bookmakers.',
        ]);
        try {
            $out = app(\App\Services\ConvertService::class)->convert($v['from'], $v['to'], $v['code'], $v['country']);
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json($out)->header('Cache-Control', 'no-store');
    }

    /**
     * Sitemap index data: leagues, match previews and the months that have match pages.
     * The match pages themselves come month by month from sitemapMatches().
     */
    public function sitemap(): JsonResponse
    {
        // match previews: the last 60 days and the next two, in the leagues we write them for
        $previews = Fixture::whereHas('league', fn ($q) => $q->where('is_active', true)->where('has_previews', true))
            ->whereBetween('kickoff_at', [now()->subDays(60), now()->addDays(2)])
            ->whereHas('predictions', fn ($q) => $q->where('market', 'MAIN'))->orderByDesc('kickoff_at')->get()
            ->map(fn ($f) => ['path' => \App\Services\PreviewService::path($f), 'lastmod' => $f->updated_at->toIso8601ZuluString()])->values()->all();

        return $this->ok([
            'leagues' => League::where('is_active', true)->orderBy('sort_order')->get()->map(fn ($l) => $l->summary())->all(),
            'months' => $this->sitemapMonths(),
            'previews' => $previews,
            'posts' => \App\Models\BlogPost::live()->orderByDesc('published_at')->get(['slug', 'updated_at'])
                ->map(fn ($p) => ['path' => '/blog/'.$p->slug, 'lastmod' => $p->updated_at->toIso8601ZuluString()])->all(),
        ], 3600);
    }

    /** One month's match pages for /sitemaps/matches-YYYY-MM.xml. */
    public function sitemapMatches(Request $r): JsonResponse
    {
        $month = (string) $r->query('month');
        abort_unless(preg_match('/^\d{4}-\d{2}$/', $month) === 1, 404);
        $lines = Cache::get('fp:sitemap:m:'.$month);
        if ($lines === null) {
            Cache::forget('fp:sitemap:months');
            $lines = in_array($month, $this->sitemapMonths(), true) ? Cache::get('fp:sitemap:m:'.$month, '') : '';
        }
        $matches = [];
        foreach (explode("\n", trim($lines)) as $line) {
            if ($line !== '') {
                [$path, $lastmod] = explode("\t", $line);
                $matches[] = ['path' => $path, 'lastmod' => $lastmod];
            }
        }

        return $this->ok(['month' => $month, 'matches' => $matches], 3600);
    }

    /**
     * Match pages worth indexing, newest first: one per address (a pairing's latest match in the
     * league, since the address is reused across seasons), both teams with enough games in the last
     * 120 days. Read a month at a time so 360+ leagues stay within the host's memory; each month's
     * list is kept in the cache for its own sitemap file.
     *
     * @return string[] months (YYYY-MM), newest first
     */
    private function sitemapMonths(): array
    {
        return Cache::remember('fp:sitemap:months', 3600, function () {
            $min = (int) Setting::get('index_min_matches', 5);
            $recent = [];
            foreach (['home_team_id', 'away_team_id'] as $col) {
                $rows = DB::table('fixtures')->where('status', 'finished')->where('kickoff_at', '>', now()->subDays(120))
                    ->groupBy($col)->selectRaw("{$col} as t, count(*) as n")->get();
                foreach ($rows as $r) {
                    $recent[(int) $r->t] = ($recent[(int) $r->t] ?? 0) + (int) $r->n;
                }
            }
            $last = DB::table('fixtures')->max('kickoff_at');
            if (! $last) {
                return [];
            }
            $from = now()->subDays(400);
            $seen = [];
            $months = [];
            for ($m = Carbon::parse($last, 'UTC')->startOfMonth(); $m->copy()->addMonth()->gt($from); $m->subMonth()) {
                $rows = DB::table('fixtures as f')->join('leagues as l', 'l.id', '=', 'f.league_id')->where('l.is_active', true)
                    ->where('f.kickoff_at', '>=', $m->copy()->max($from))->where('f.kickoff_at', '<', $m->copy()->addMonth())
                    ->orderByDesc('f.kickoff_at')
                    ->get(['f.league_id', 'f.home_team_id', 'f.away_team_id', 'f.slug', 'f.kickoff_at', 'f.updated_at', 'l.country_slug', 'l.league_slug']);
                $lines = '';
                foreach ($rows as $f) {
                    if (($recent[(int) $f->home_team_id] ?? 0) < $min || ($recent[(int) $f->away_team_id] ?? 0) < $min) {
                        continue;
                    }
                    $key = $f->league_id.'|'.$f->slug;
                    if (isset($seen[$key])) {
                        continue;
                    }
                    $seen[$key] = true;
                    $lastmod = Carbon::parse($f->updated_at ?? $f->kickoff_at, 'UTC')->toIso8601ZuluString();
                    $lines .= '/'.$f->country_slug.'/'.$f->league_slug.'/'.$f->slug."\t".$lastmod."\n";
                }
                if ($lines !== '') {
                    Cache::put('fp:sitemap:m:'.$m->format('Y-m'), $lines, 7200);
                    $months[] = $m->format('Y-m');
                }
            }

            return $months;
        });
    }

    public function search(Request $r): JsonResponse
    {
        $q = trim((string) $r->query('q'));
        if (mb_strlen($q) < 2) {
            return $this->ok(['results' => []], 300);
        }
        $leagues = League::where('is_active', true)->where(fn ($w) => $w->where('name', 'like', "%{$q}%")->orWhere('country', 'like', "%{$q}%"))
            ->limit(5)->get()->map(fn ($l) => ['type' => 'league', 'name' => $l->name, 'sub' => $l->country, 'path' => $l->path()]);
        $teams = Team::where('name', 'like', "%{$q}%")->limit(8)->get()->map(function ($t) {
            $next = Fixture::with('league')->where(fn ($w) => $w->where('home_team_id', $t->id)->orWhere('away_team_id', $t->id))
                ->where('kickoff_at', '>', now()->subHours(3))->orderBy('kickoff_at')->first()
                ?? Fixture::with('league')->where(fn ($w) => $w->where('home_team_id', $t->id)->orWhere('away_team_id', $t->id))->latest('kickoff_at')->first();

            return $next ? ['type' => 'team', 'name' => $t->name, 'sub' => $next->league->name, 'path' => $next->path()] : null;
        })->filter();

        return $this->ok(['results' => $leagues->concat($teams)->values()->all()], 300);
    }
}

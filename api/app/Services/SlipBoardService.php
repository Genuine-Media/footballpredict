<?php

namespace App\Services;

use App\Http\Presenters\FixturePresenter as P;
use App\Models\PagePick;
use App\Models\Prediction;
use App\Models\Slip;
use Carbon\Carbon;

/**
 * The bet slip page (design: Slip): five slips, each for yesterday, today and
 * tomorrow, with every leg's status, the total odds and booking codes; and the
 * slips' last seven days for the Results page.
 */
class SlipBoardService
{
    /** key => [label, slip type, or the pick page whose picks make the slip] */
    public const TYPES = [
        'sure2' => ['Sure 2 Odds', 'odds2', null],
        'five' => ['5 Odds', 'odds5', null],
        'six' => ['Six Straight Win', null, 'sure-six-straight-win'],
        'banker' => ['Banker', 'banker', null],
        'cs' => ['Two Sure Correct Score', 'cs_double', 'two-sure-correct-score'],
    ];

    /** Site pages of each slip. */
    public const PATHS = [
        'sure2' => '/sure-2-odds', 'five' => '/5-sure-odds', 'six' => '/sure-six-straight-win-today',
        'banker' => '/banker-of-the-day', 'cs' => '/two-sure-correct-score',
    ];

    public function __construct(private PageRules $rules) {}

    private static function marketName(Prediction $p): ?string
    {
        return match (true) {
            $p->market === 'CS' => null,
            $p->market === 'DC', $p->market === 'MAIN' && strlen($p->selection) === 2 => 'Double chance',
            $p->market === 'OU25' => 'Over/Under 2.5',
            $p->market === 'BTTS' => 'Both teams to score',
            default => '1X2',
        };
    }

    private static function leg(Prediction $p, ?float $odds, ?string $result): array
    {
        $f = $p->fixture;
        $state = P::state($f);
        $score = $f->status === 'finished' ? [$f->ft_home, $f->ft_away] : ($f->status === 'live' && $f->live_home !== null ? [$f->live_home, $f->live_away] : null);
        $market = self::marketName($p);
        $result ??= $p->result;

        return [
            'kickoff' => $f->kickoff_at->toIso8601ZuluString(),
            'state' => $state,
            'minute' => $state === 'live' ? $f->live_minute : null,
            'score' => $score ? $score[0].' - '.$score[1] : null,
            'match' => $f->home->name.' v '.$f->away->name,
            'path' => $f->path(),
            'code' => $f->league->code,
            'league' => $f->league->name,
            'pick' => \App\Http\Controllers\SiteController::tipLabel($p).($market ? ' · '.$market : ''),
            'market' => $p->market,
            'tip' => $p->selection,
            'odds' => $odds ?? $p->odds,
            'status' => in_array($result, ['won', 'lost'], true) ? $result : (in_array($state, ['live', 'ht'], true) ? 'live' : 'pending'),
        ];
    }

    /** One slip on one day: its legs by kick-off and its booking codes. */
    public function slipOn(string $key, string $date): array
    {
        [, $type, $page] = self::TYPES[$key];
        $slip = $type ? Slip::with(['legs.prediction.fixture.league', 'legs.prediction.fixture.home', 'legs.prediction.fixture.away', 'codes'])
            ->where('type', $type)->whereDate('date', $date)->first() : null;
        if ($slip) {
            $legs = $slip->legs->map(fn ($l) => self::leg($l->prediction, $l->odds_at_publish, $l->result));
            $codes = $slip->codes->mapWithKeys(fn ($c) => [$c->bookmaker => $c->code])->all();
        } elseif ($page) {
            $legs = $this->rules->picks($page, $date)->map(fn ($p) => self::leg($p, null, null));
            $codes = [];
        } else {
            $legs = collect();
            $codes = [];
        }

        return ['date' => $date, 'legs' => $legs->sortBy('kickoff')->values()->all(), 'codes' => (object) $codes];
    }

    /** The slip page: yesterday, today and tomorrow. */
    public function view(string $key): array
    {
        $today = PageRules::today();

        return [
            'type' => $key,
            'days' => [
                'yesterday' => $this->slipOn($key, $today->copy()->subDay()->toDateString()),
                'today' => $this->slipOn($key, $today->toDateString()),
                'tomorrow' => $this->slipOn($key, $today->copy()->addDay()->toDateString()),
            ],
        ];
    }

    /** Won or lost on each of the last seven days before today, oldest first (settled days only). */
    public function record(string $key): array
    {
        [, $type, $page] = self::TYPES[$key];
        $today = PageRules::today();
        $from = $today->copy()->subDays(7)->toDateString();
        $out = [];
        // a slip when one was built (two correct scores fall back to the page's picks)
        if ($type && (! $page || Slip::where('type', $type)->whereDate('date', '>=', $from)->exists())) {
            foreach (Slip::where('type', $type)->whereDate('date', '>=', $from)->whereDate('date', '<', $today->toDateString())->orderBy('date')->get() as $s) {
                if (in_array($s->status, ['won', 'lost'], true)) {
                    $out[] = ['date' => $s->date->toDateString(), 'r' => $s->status === 'won' ? 'W' : 'L'];
                }
            }

            return $out;
        }
        $picks = PagePick::with('prediction')->where('page_key', $page)->whereDate('date', '>=', $from)->whereDate('date', '<', $today->toDateString())->get()
            ->groupBy(fn ($p) => Carbon::parse($p->date)->toDateString())->sortKeys();
        foreach ($picks as $date => $rows) {
            $res = $rows->map(fn ($p) => $p->prediction?->result)->filter();
            if ($res->contains('lost')) {
                $out[] = ['date' => $date, 'r' => 'L'];
            } elseif ($res->count() && $res->count() === $rows->count() && $res->every(fn ($r) => in_array($r, ['won', 'void'], true))) {
                $out[] = ['date' => $date, 'r' => 'W'];
            }
        }

        return $out;
    }

    /** Results page sidebar: every slip's last seven days. */
    public function records(): array
    {
        return collect(self::TYPES)->map(fn ($t, $key) => ['key' => $key, 'name' => $t[0], 'path' => self::PATHS[$key], 'days' => $this->record($key)])->values()->all();
    }
}

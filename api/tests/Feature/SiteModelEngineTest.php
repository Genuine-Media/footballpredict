<?php

namespace Tests\Feature;

use App\Engine\BetGenuineSiteModel;
use App\Models\Fixture;
use App\Models\League;
use App\Models\Odd;
use App\Models\Prediction;
use App\Models\Season;
use App\Models\Team;
use App\Services\FormTables;
use App\Services\PageRules;
use App\Services\PredictionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** The engine runs BetGenuine's site model on its own data: form tables, kept prices, tips, chances. */
class SiteModelEngineTest extends TestCase
{
    use RefreshDatabase;

    private League $league;

    private Season $season;

    private int $n = 100;

    private function team(string $name): Team
    {
        return Team::create(['footystats_id' => ++$this->n, 'name' => $name, 'slug' => strtolower($name)]);
    }

    private function game(Team $h, Team $a, string $when, ?array $score, array $extra = []): Fixture
    {
        return Fixture::create($extra + ['footystats_id' => ++$this->n, 'league_id' => $this->league->id, 'season_id' => $this->season->id,
            'home_team_id' => $h->id, 'away_team_id' => $a->id, 'kickoff_at' => Carbon::parse($when, 'UTC'),
            'status' => $score ? 'finished' : 'scheduled', 'ft_home' => $score[0] ?? null, 'ft_away' => $score[1] ?? null,
            'matchday' => 10, 'slug' => "{$h->slug}-vs-{$a->slug}-prediction"]);
    }

    private function odds(Fixture $f, array $book): void
    {
        Odd::where('fixture_id', $f->id)->delete();
        foreach ($book as $market => $sels) {
            foreach ($sels as $sel => $o) {
                Odd::create(['fixture_id' => $f->id, 'market' => $market, 'selection' => (string) $sel, 'odds' => $o]);
            }
        }
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-09 09:00', PageRules::tz()));
        $this->league = League::create(['code' => 'ENG', 'name' => 'Premier League', 'country' => 'England', 'country_slug' => 'england', 'league_slug' => 'premier-league', 'is_active' => true]);
        $this->season = Season::create(['league_id' => $this->league->id, 'footystats_id' => 1625, 'label' => '2026/2027', 'is_current' => true]);
    }

    public function test_form_tables_and_the_site_model_decide_the_tips(): void
    {
        [$ars, $che, $x, $y, $z] = [$this->team('Arsenal'), $this->team('Chelsea'), $this->team('Xtra'), $this->team('Ytra'), $this->team('Ztra')];
        // Arsenal at home: 3-0, 2-1, 3-1 → 8 for, 2 against in 3; Chelsea away: 0-1 (lost), 1-1, 0-2 (lost) → 1 for, 4 against in 3
        $this->game($ars, $x, '2026-11-01 15:00', [3, 0]);
        $this->game($ars, $y, '2026-11-15 15:00', [2, 1]);
        $this->game($ars, $z, '2026-11-29 15:00', [3, 1]);
        $this->game($x, $che, '2026-11-02 15:00', [1, 0]);
        $this->game($y, $che, '2026-11-16 15:00', [1, 1]);
        $this->game($z, $che, '2026-11-30 15:00', [2, 0]);
        $f = $this->game($ars, $che, '2026-12-10 17:00', null);
        $book = ['1X2' => ['1' => 1.30, 'X' => 5.0, '2' => 9.0], 'DC' => ['1X' => 1.05, '12' => 1.15, 'X2' => 3.2], 'OU25' => ['O' => 1.7, 'U' => 2.1], 'BTTS' => ['GG' => 1.85, 'NG' => 1.9]];
        $this->odds($f, $book);

        $ft = app(FormTables::class)->forFixtures([$f->fresh()])[$f->id];
        $this->assertSame(['n' => 3, 'gf' => 8, 'ga' => 2], $ft['h']['s']);
        $this->assertSame(['n' => 3, 'gf' => 1, 'ga' => 4], $ft['a']['s']);
        $this->assertSame(['hp' => 9, 'hn' => 3, 'ap' => 1, 'an' => 3], $ft['t']);
        $this->assertSame(['league', 3, 3], [$ft['k'], $ft['h']['o']['n'], $ft['a']['c']['n']]);
        $this->assertSame('cup', FormTables::kindOf('England FA Cup'));

        $expect = (new BetGenuineSiteModel)->predict($book, $ft);
        // averages: home (8/3 + 4/3) / 2 = 2.0, away (1/3 + 2/3) / 2 = 0.5; 2.5 rounds to 3 goals, home share 2.4 → 2-1
        $this->assertSame(['season', [2.0, 0.5]], [$expect['source'], $expect['averages']]);

        app(PredictionService::class)->run(3);
        $tips = Prediction::where('fixture_id', $f->id)->get()->keyBy('market');
        $this->assertSame(BetGenuineSiteModel::VERSION, $tips['MAIN']->model_version);
        $this->assertSame([$expect['main'][0], $expect['dc'][0], $expect['ou25'][0], $expect['btts'][0], $expect['cs'][0]],
            [$tips['MAIN']->selection, $tips['DC']->selection, $tips['OU25']->selection, $tips['BTTS']->selection, $tips['CS']->selection]);
        $this->assertEqualsWithDelta($expect['main'][1], $tips['MAIN']->probability, 0.01);
        $this->assertSame(BetGenuineSiteModel::rating($tips['MAIN']->odds), $tips['MAIN']->rating);

        $fresh = $f->fresh();
        $this->assertEquals($book, $fresh->model_odds);
        $this->assertEqualsWithDelta($expect['probs']['1x2'], $fresh->probs['1x2'], 0.001);

        // the API shows the model's chances
        $card = \App\Http\Presenters\FixturePresenter::card($fresh->load(['league', 'home', 'away', 'odds', 'predictions']));
        $this->assertSame((int) round($expect['main'][1]), $card['tips']->MAIN['chance']);
        $this->assertEqualsWithDelta($expect['probs']['1x2'], $card['probs']['1x2'], 0.001);

        // new prices later: the tips keep the prices of the first prediction, as BetGenuine does
        $this->odds($f, ['1X2' => ['1' => 3.4, 'X' => 3.3, '2' => 2.1]] + $book);
        app(PredictionService::class)->run(3);
        $this->assertSame($tips['MAIN']->selection, Prediction::where('fixture_id', $f->id)->where('market', 'MAIN')->value('selection'));
        $this->assertEquals($book, $f->fresh()->model_odds);
        // …but rated by today's price
        $this->assertSame(BetGenuineSiteModel::rating((float) Prediction::where('fixture_id', $f->id)->where('market', 'MAIN')->value('odds')),
            (int) Prediction::where('fixture_id', $f->id)->where('market', 'MAIN')->value('rating'));
    }

    public function test_without_prices_or_form_the_server_engine_tips_stay(): void
    {
        [$ars, $che, $x] = [$this->team('Arsenal'), $this->team('Chelsea'), $this->team('Xtra')];
        $this->game($ars, $x, '2026-11-01 15:00', [3, 0]);
        $this->game($x, $ars, '2026-11-08 15:00', [0, 2]);
        $this->game($che, $x, '2026-11-02 15:00', [0, 1]);
        $this->game($x, $che, '2026-11-09 15:00', [1, 1]);
        $f = $this->game($ars, $che, '2026-12-10 17:00', null);

        app(PredictionService::class)->run(3);
        $this->assertSame('BG-PPG-SCIENTIFIC-V1', Prediction::where('fixture_id', $f->id)->where('market', 'MAIN')->value('model_version'));
        $this->assertNull($f->fresh()->model_odds);

        // a match 5 days away gets tips from today's prices but keeps no prices yet (outside BetGenuine's 3 days)
        $g = $this->game($ars, $che, '2026-12-14 17:00', null);
        $this->odds($g, ['1X2' => ['1' => 1.30, 'X' => 5.0, '2' => 9.0]]);
        app(PredictionService::class)->run(6);
        $this->assertSame(BetGenuineSiteModel::VERSION, Prediction::where('fixture_id', $g->id)->where('market', 'MAIN')->value('model_version'));
        $this->assertNull($g->fresh()->model_odds);
    }
}

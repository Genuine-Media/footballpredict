<?php

namespace App\Services;

use App\Engine\Grader;
use App\Models\Fixture;
use App\Models\PagePick;
use App\Models\PageStat;
use App\Models\Prediction;
use App\Models\Setting;
use App\Models\Slip;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Freezing page picks, settling predictions and slips, and hit rates
 * (build spec, "Results, settlement and hit rates").
 */
class ResultsService
{
    public const WINDOWS = [7, 30, 90];

    public function __construct(private PageRules $rules) {}

    /**
     * One hour before each kick-off: lock that fixture's predictions and write
     * its picks to page_picks for every page showing it. A pick that changes
     * earlier never counts; one shown at kick-off always does.
     */
    public function freeze(): int
    {
        $lockMinutes = (int) Setting::get('lock_minutes', 60);
        $due = Fixture::whereIn('status', ['scheduled', 'live'])
            ->where('kickoff_at', '<=', now()->addMinutes($lockMinutes))
            ->where('kickoff_at', '>=', now()->subHours(3))
            ->pluck('kickoff_at', 'id');
        if ($due->isEmpty()) {
            return 0;
        }

        Prediction::whereIn('fixture_id', $due->keys())->where('is_locked', false)
            ->update(['is_locked' => true, 'locked_at' => now()]);

        $written = 0;
        $dates = $due->map(fn ($k) => Carbon::parse($k)->tz(PageRules::tz())->toDateString())->unique();
        foreach ($dates as $date) {
            foreach (PageRules::PICK_PAGES as $page) {
                if ($page === 'weekend-top' && ! in_array($date, PageRules::weekendDates($date), true)) {
                    continue;
                }
                foreach ($this->rules->picks($page, $date)->values() as $i => $p) {
                    if (! $due->has($p->fixture_id)) {
                        continue;
                    }
                    $pick = PagePick::firstOrCreate(
                        ['page_key' => $page, 'date' => $date, 'prediction_id' => $p->id, 'slip_id' => null],
                        ['position' => $i, 'published_at' => now()],
                    );
                    $written += $pick->wasRecentlyCreated ? 1 : 0;
                }
            }
        }

        return $written;
    }

    /** Record a whole day's page picks at once (backfills and demo data). */
    public function freezeDate(string $date): int
    {
        $written = 0;
        foreach (PageRules::PICK_PAGES as $page) {
            if ($page === 'weekend-top' && ! in_array($date, PageRules::weekendDates($date), true)) {
                continue;
            }
            foreach ($this->rules->picks($page, $date)->values() as $i => $p) {
                if ($page === 'weekend-top' && $p->fixture->kickoff_at->copy()->tz(PageRules::tz())->toDateString() !== $date) {
                    continue;
                }
                $pick = PagePick::firstOrCreate(
                    ['page_key' => $page, 'date' => $date, 'prediction_id' => $p->id, 'slip_id' => null],
                    ['position' => $i, 'published_at' => now()],
                );
                $written += $pick->wasRecentlyCreated ? 1 : 0;
            }
        }

        return $written;
    }

    /** Settle every prediction and slip that can be settled, then recompute hit rates. */
    public function settle(): array
    {
        $n = ['predictions' => 0, 'void' => 0, 'slips' => 0];

        Prediction::whereNull('result')
            ->whereHas('fixture', fn ($q) => $q->where('status', 'finished')->whereNotNull('ft_home'))
            ->with('fixture')->chunkById(500, function ($chunk) use (&$n) {
                foreach ($chunk as $p) {
                    $p->update([
                        'result' => Grader::grade($p->market, $p->selection, $p->fixture->ft_home, $p->fixture->ft_away),
                        'settled_at' => now(),
                    ]);
                    $n['predictions']++;
                }
            });

        // Postponed or abandoned: void, and it leaves the record.
        $n['void'] = Prediction::whereNull('result')
            ->whereHas('fixture', fn ($q) => $q->whereIn('status', ['postponed', 'abandoned'])
                ->where(fn ($w) => $w->whereNull('grading_status')->orWhere('grading_status', '!=', 'open')))
            ->update(['result' => 'void', 'settled_at' => now()]);

        Slip::where('status', 'published')->with('legs.prediction')->get()->each(function (Slip $slip) use (&$n) {
            foreach ($slip->legs as $leg) {
                if ($leg->result !== $leg->prediction->result) {
                    $leg->update(['result' => $leg->prediction->result]);
                }
            }
            $result = Grader::slip($slip->legs->pluck('result')->all());
            if ($result) {
                $slip->update(['status' => $result, 'settled_at' => now()]);
                $n['slips']++;
            }
        });

        $this->recomputeHitRates();

        return $n;
    }

    /** Re-grade one fixture after an admin fixes its score. */
    public function regrade(Fixture $fixture): void
    {
        $this->unsettle($fixture);
        $this->settle();
    }

    /** Clear one fixture's grades (and its slips') so the next settle grades it again. */
    public function unsettle(Fixture $fixture): void
    {
        Prediction::where('fixture_id', $fixture->id)->update(['result' => null, 'settled_at' => null]);
        Slip::whereHas('legs.prediction', fn ($q) => $q->where('fixture_id', $fixture->id))->update(['status' => 'published', 'settled_at' => null]);
    }

    /** page_stats: won ÷ settled over each page's page_picks rows, for 7, 30 and 90 days. */
    public function recomputeHitRates(): void
    {
        $today = PageRules::today();
        foreach (self::WINDOWS as $days) {
            $from = $today->copy()->subDays($days)->toDateString();
            $rows = DB::table('page_picks')
                ->leftJoin('predictions', 'predictions.id', '=', 'page_picks.prediction_id')
                ->leftJoin('slips', 'slips.id', '=', 'page_picks.slip_id')
                ->where('page_picks.date', '>=', $from)
                ->where('page_picks.date', '<', $today->toDateString())
                ->groupBy('page_picks.page_key')
                ->selectRaw("page_picks.page_key as page_key,
                    sum(case when predictions.result = 'won' or slips.status = 'won' then 1 else 0 end) as won,
                    sum(case when predictions.result in ('won','lost') or slips.status in ('won','lost') then 1 else 0 end) as settled")
                ->get();
            foreach ($rows as $r) {
                PageStat::updateOrCreate(['page_key' => $r->page_key, 'window_days' => $days], [
                    'won' => (int) $r->won,
                    'settled' => (int) $r->settled,
                    'hit_rate' => $r->settled > 0 ? round(100 * $r->won / $r->settled, 1) : null,
                    'updated_at' => now(),
                ]);
            }
        }
    }

    public static function stats(string $page): array
    {
        $rows = PageStat::where('page_key', $page)->get()->keyBy('window_days');
        $out = [];
        foreach (self::WINDOWS as $d) {
            $r = $rows->get($d);
            $out[(string) $d] = ['won' => (int) ($r->won ?? 0), 'settled' => (int) ($r->settled ?? 0), 'rate' => $r?->hit_rate];
        }

        return $out;
    }
}

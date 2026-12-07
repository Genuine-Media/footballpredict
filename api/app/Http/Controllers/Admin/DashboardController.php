<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminActivity;
use App\Models\AdminLogin;
use App\Models\Fixture;
use App\Models\JobRun;
use App\Models\PageStat;
use App\Models\Slip;
use App\Services\GradingQueue;
use App\Services\PageRules;

class DashboardController extends Controller
{
    public function __invoke(GradingQueue $grading)
    {
        $today = PageRules::today()->toDateString();
        [$from, $to] = PageRules::dayBounds($today);
        $fixtures = Fixture::whereBetween('kickoff_at', [$from, $to])->whereHas('league', fn ($q) => $q->where('is_active', true))->withCount(['predictions as main' => fn ($q) => $q->where('market', 'MAIN')])->get();
        $slips = Slip::withCount('codes')->whereDate('date', $today)->get();
        $hit = PageStat::where('page_key', 'today')->where('window_days', 7)->first();
        $import = JobRun::where('job', 'import')->latest('started_at')->first();
        $failed = JobRun::where('status', 'failed')->where('started_at', '>', now()->subHours(6))->latest('started_at')->get();

        $handPicks = Fixture::with(['home', 'away', 'league'])->where('status', 'scheduled')->where('matchday', '<=', 2)
            ->whereBetween('kickoff_at', [now(), now()->addDays(3)])->whereDoesntHave('predictions', fn ($q) => $q->where('market', 'MAIN'))->get();

        $attention = [];
        if ($n = $grading->needsDecisionCount()) {
            $attention[] = ['title' => "{$n} ".($n === 1 ? 'result needs' : 'results need').' a decision', 'note' => 'The two score feeds disagree, or a match was postponed or abandoned.', 'href' => route('admin.grading', ['filter' => 'decide'])];
        }
        if ($n = $slips->where('codes_count', 0)->where('status', 'published')->count()) {
            $attention[] = ['title' => "{$n} of today's slips have no booking codes", 'note' => 'Add SportyBet, Bet9ja or 1xBet codes so they show on the slip pages.', 'href' => route('admin.slips')];
        }
        if ($handPicks->count()) {
            $attention[] = ['title' => $handPicks->count().' early-season '.($handPicks->count() === 1 ? 'match needs' : 'matches need').' a tip by hand', 'note' => 'Game weeks 1–2: not enough form for the engine yet.', 'href' => route('admin.tips', ['needs' => 1])];
        }
        if ($n = $grading->lateCount()) {
            $attention[] = ['title' => "{$n} ".($n === 1 ? 'match has' : 'matches have').' no full-time result yet', 'note' => 'Kicked off over three hours ago. FootyStats may be late; check Grading.', 'href' => route('admin.grading', ['filter' => 'open'])];
        }
        foreach ($failed->unique('job') as $f) {
            $attention[] = ['title' => 'The '.$f->job.' job failed at '.$f->started_at->tz(PageRules::tz())->format('H:i'), 'note' => mb_substr((string) $f->message, 0, 140), 'href' => route('admin.settings')];
        }

        return view('admin.dashboard', [
            'kpis' => [
                ['Main tip win rate, 7 days', $hit && $hit->settled ? $hit->hit_rate.'%' : '–', $hit ? "{$hit->won} of {$hit->settled} won" : 'Starts after the first results'],
                ["Today's matches", $fixtures->count(), $fixtures->where('main', '>', 0)->count().' with a tip'],
                ["Today's slips", $slips->count(), $slips->where('codes_count', '>', 0)->count().' with booking codes'],
                ['Last data check', $import ? $import->started_at->tz(PageRules::tz())->format('H:i') : '–', $import ? ($import->status === 'ok' ? 'FootyStats OK' : 'FootyStats '.$import->status) : 'No import yet'],
            ],
            'attention' => $attention,
            'activity' => AdminActivity::latest('created_at')->limit(10)->get(),
            'logins' => AdminLogin::latest('created_at')->limit(6)->get(),
        ]);
    }
}

<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminActivity;
use App\Models\Fixture;
use App\Models\HomepagePick;
use App\Models\JobRun;
use App\Models\PageStat;
use App\Models\Slip;
use App\Models\User;
use App\Services\GradingQueue;
use App\Services\PageRules;

/** Admin Overview: today's numbers, what needs a person, and a shortcut to every module. */
class DashboardController extends Controller
{
    public function __invoke(GradingQueue $grading)
    {
        $today = PageRules::today()->toDateString();
        [$from, $to] = PageRules::dayBounds($today);
        $fixtures = Fixture::whereBetween('kickoff_at', [$from, $to])->whereHas('league', fn ($q) => $q->where('is_active', true))
            ->withCount(['predictions as main' => fn ($q) => $q->where('market', 'MAIN')])->get();
        $slips = Slip::withCount('codes')->whereDate('date', $today)->get();
        $hit = PageStat::where('page_key', 'today')->where('window_days', 7)->first();
        $import = JobRun::where('job', 'import')->latest('started_at')->first();
        $failed = JobRun::where('status', 'failed')->where('started_at', '>', now()->subHours(6))->latest('started_at')->get();
        $pending12 = GameOneTwoController::queue()->count();
        $homepage = HomepagePick::whereDate('date', $today)->count();
        $decide = $grading->needsDecisionCount();

        $attention = [];
        if ($decide) {
            $attention[] = ['title' => "{$decide} ".($decide === 1 ? 'result needs' : 'results need').' a decision', 'note' => 'The two score feeds disagree, or a match was postponed or abandoned.', 'href' => route('admin.grading', ['filter' => 'decide'])];
        }
        if ($n = $slips->where('codes_count', 0)->where('status', 'published')->count()) {
            $attention[] = ['title' => "{$n} of today's slips have no booking codes", 'note' => 'Add SportyBet, Bet9ja or 1xBet codes so they show on the slip pages.', 'href' => route('admin.slips')];
        }
        if ($pending12) {
            $attention[] = ['title' => $pending12.' early-season '.($pending12 === 1 ? 'match needs' : 'matches need').' a tip by hand', 'note' => 'Game weeks 1–2: not enough form for the engine yet.', 'href' => route('admin.game12')];
        }
        if (! $homepage) {
            $attention[] = ['title' => 'No homepage picks chosen for today', 'note' => 'The homepage lists the day\'s 10 strongest tips at odds 1.15–1.65 (15 Friday to Sunday); choose a Top Match, Best Bets and Top Predictions to lead it.', 'href' => route('admin.homepage')];
        }
        if ($n = $grading->lateCount()) {
            $attention[] = ['title' => "{$n} ".($n === 1 ? 'match has' : 'matches have').' no full-time result yet', 'note' => 'Kicked off over three hours ago. FootyStats may be late; check Grading.', 'href' => route('admin.grading', ['filter' => 'open'])];
        }
        foreach ($failed->unique('job') as $f) {
            $attention[] = ['title' => 'The '.$f->job.' job failed at '.$f->started_at->tz(PageRules::tz())->format('H:i'), 'note' => mb_substr((string) $f->message, 0, 140), 'href' => route('admin.settings')];
        }

        return view('admin.dashboard', [
            'stats' => [
                ['Fixtures today', $fixtures->count(), 'Matches in the leagues we cover', route('admin.predictions')],
                ['Published tips', $fixtures->where('main', '>', 0)->count(), $fixtures->where('main', 0)->count().' without a prediction', route('admin.predictions')],
                ['Homepage picks', $homepage, $homepage ? 'Chosen for today' : 'Engine tips only', route('admin.homepage')],
                ['Needs a decision', $decide, 'Results waiting in Grading', route('admin.grading', ['filter' => 'decide'])],
                ["Today's slips", $slips->count(), $slips->where('codes_count', '>', 0)->count().' with booking codes', route('admin.slips')],
                ['Main tip win rate', $hit && $hit->settled ? $hit->hit_rate.'%' : '–', $hit && $hit->settled ? "{$hit->won} of {$hit->settled} won, last 7 days" : 'Starts after the first results', route('admin.tipsboard')],
                ['Last data check', $import ? $import->started_at->tz(PageRules::tz())->format('H:i') : '–', $import ? ($import->status === 'ok' ? 'FootyStats OK' : 'FootyStats '.$import->status) : 'No import yet', route('admin.settings')],
                ['Admin users', User::where('is_active', true)->count(), 'Active CMS accounts', route('admin.admins')],
            ],
            'attention' => $attention,
            'modules' => [
                ['Core', 'Homepage', 'admin.homepage', 'tips'], ['Core', 'Predictions', 'admin.predictions', 'tips'],
                ['Core', 'Game 1–2 Manual', 'admin.game12', 'tips'], ['Core', 'Tips Dashboard', 'admin.tipsboard', 'tips'],
                ['Core', 'Slips & Codes', 'admin.slips', 'tips'], ['Core', 'Grading', 'admin.grading', 'tips'],
                ['Content', 'SEO', 'admin.seo', 'content'], ['Content', 'Contact links', 'admin.contact', 'content'],
                ['Setup', 'Leagues', 'admin.leagues', 'settings'], ['Setup', 'Settings', 'admin.settings', 'settings'],
                ['Administration', 'Admin Management', 'admin.admins', 'team'], ['Administration', 'Audit Logs', 'admin.audit', 'team'],
            ],
            'activity' => AdminActivity::latest('created_at')->limit(8)->get(),
        ]);
    }
}

<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Fixture;
use App\Services\ManualTips;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * Game weeks 1 and 2 are manual: the engine needs two games of form in the
 * competition first. The bookmaker prices come from FootyStats; staff choose
 * the tip and rating, and publishing locks it.
 */
class GameOneTwoController extends Controller
{
    /** Early-season fixtures in the next week (all, or only those still without a tip). */
    public static function query(bool $pendingOnly = true): Builder
    {
        $q = Fixture::query()->where('status', 'scheduled')->whereNotNull('matchday')->where('matchday', '<=', 2)
            ->whereBetween('kickoff_at', [now(), now()->addDays(7)])
            ->whereHas('league', fn ($l) => $l->where('is_active', true));

        return $pendingOnly ? $q->whereDoesntHave('predictions', fn ($p) => $p->where('market', 'MAIN')) : $q;
    }

    public static function queue()
    {
        return self::query()->get(['id']);
    }

    public function index(Request $r)
    {
        $game = in_array($r->query('game'), ['1', '2'], true) ? (int) $r->query('game') : null;
        $status = $r->query('status') === 'published' ? 'published' : 'pending';
        $s = trim((string) $r->query('q'));

        $all = self::query(false)->with(['league', 'home', 'away', 'odds', 'predictions', 'season'])->orderBy('kickoff_at')->get();
        $pending = fn ($f) => ! $f->predictions->contains('market', 'MAIN');
        $list = $all->filter(fn ($f) => $status === 'pending' ? $pending($f) : ! $pending($f));
        if ($game) {
            $list = $list->where('matchday', $game);
        }
        if ($s !== '') {
            $needle = mb_strtolower($s);
            $list = $list->filter(fn ($f) => str_contains(mb_strtolower($f->home->name.' '.$f->away->name.' '.$f->league->name), $needle));
        }

        return view('admin.game12', [
            'fixtures' => $list->values(), 'game' => $game, 'status' => $status, 'search' => $s,
            'counts' => [
                'Queue' => $all->filter($pending)->count(),
                'Game 1' => $all->filter($pending)->where('matchday', 1)->count(),
                'Game 2' => $all->filter($pending)->where('matchday', 2)->count(),
                'Published' => $all->reject($pending)->count(),
            ],
        ]);
    }

    public function publish(Request $r, Fixture $fixture, ManualTips $tips)
    {
        abort_if($fixture->kickoff_at->isPast(), 422, 'This match has kicked off.');
        $data = $r->validate([
            'MAIN' => 'required|in:'.implode(',', ManualTips::OPTIONS['MAIN']),
            'rating' => 'required|integer|between:1,4',
            'OU25' => 'nullable|in:O,U',
            'BTTS' => 'nullable|in:GG,NG',
            'score' => ['nullable', 'regex:/^\d{1,2}-\d{1,2}$/'],
            'note' => 'nullable|string|max:400',
        ], ['MAIN.required' => 'Choose the 1X2 tip.', 'rating.required' => 'Choose a rating.']);

        return PredictionsController::save($r, $fixture, $tips, $data, 'admin.game12');
    }
}

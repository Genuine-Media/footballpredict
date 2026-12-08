<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\TipsDashboard;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/** Tips Dashboard: odds tips for the next three days and how tips of that strength did over the past year. */
class TipsBoardController extends Controller
{
    public function __invoke(Request $r, TipsDashboard $board)
    {
        $tab = in_array($r->query('tab'), ['weekly', 'strength'], true) ? $r->query('tab') : 'upcoming';
        $mode = array_key_exists($r->query('market'), TipsDashboard::MODES) ? $r->query('market') : 'all';
        $history = $board->history($r->boolean('refresh'));
        $data = ['tab' => $tab, 'mode' => $mode, 'historyAt' => Carbon::parse($history['at'])];

        if ($tab === 'weekly') {
            return view('admin.tipsboard', $data + ['weeks' => $board->weekly($history)]);
        }
        if ($tab === 'strength') {
            return view('admin.tipsboard', $data + ['bands' => $board->strength($mode, $history)]);
        }

        $day = in_array($r->query('day'), ['0', '1', '2', '3'], true) ? (int) $r->query('day') : null;
        $min = in_array($r->query('min'), ['50', '60', '70', '80', '90'], true) ? (int) $r->query('min') : 0;
        $sort = in_array($r->query('sort'), ['chance', 'time'], true) ? $r->query('sort') : 'past';
        $s = trim((string) $r->query('q'));
        $up = $board->upcoming($mode, $history);
        $rows = collect($up['rows']);
        if ($day !== null) {
            $date = \App\Services\PageRules::today()->addDays($day)->toDateString();
            $rows = $rows->filter(fn ($x) => lagos($x['f']->kickoff_at, 'Y-m-d') === $date);
        }
        if ($min) {
            $rows = $rows->filter(fn ($x) => ($x['past_rate'] ?? 0) >= $min);
        }
        if ($r->boolean('hide_admin')) {
            $rows = $rows->reject(fn ($x) => $x['admin']);
        }
        if ($s !== '') {
            $needle = mb_strtolower($s);
            $rows = $rows->filter(fn ($x) => str_contains(mb_strtolower($x['f']->home->name.' '.$x['f']->away->name.' '.$x['f']->league->name), $needle));
        }
        $rows = match ($sort) {
            'chance' => $rows->sortByDesc(fn ($x) => $x['tip']['chance']),
            'time' => $rows->sortBy(fn ($x) => $x['f']->kickoff_at->timestamp),
            default => $rows->sortByDesc(fn ($x) => [$x['past_rate'] ?? -1, $x['tip']['chance']]),
        };

        return view('admin.tipsboard', $data + [
            'rows' => $rows->values(), 'up' => $up, 'day' => $day, 'min' => $min, 'sort' => $sort, 'search' => $s, 'hideAdmin' => $r->boolean('hide_admin'),
        ]);
    }
}

<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminActivity;
use App\Models\Fixture;
use App\Services\GradingQueue;
use App\Services\ResultsService;
use App\Services\WebCache;
use Illuminate\Http\Request;

/**
 * Results that need a person: the two score feeds disagree, or the match was
 * postponed or abandoned. Saving re-grades every pick on the match, its slips
 * and the hit rates. Any graded match can be overridden the same way.
 */
class GradingController extends Controller
{
    public function index(Request $r, GradingQueue $queue)
    {
        $filter = in_array($r->query('filter'), ['decide', 'graded', 'open', 'all'], true) ? $r->query('filter') : 'decide';
        $groups = $queue->grouped(7);
        $list = $filter === 'all' ? $groups->flatten() : $groups->get($filter, collect());

        return view('admin.grading.index', [
            'filter' => $filter,
            'counts' => ['decide' => $groups->get('decide', collect())->count(), 'graded' => $groups->get('graded', collect())->count(), 'open' => $groups->get('open', collect())->count(), 'all' => $groups->flatten()->count()],
            'fixtures' => $list->sortByDesc('kickoff_at')->values(),
        ]);
    }

    public function show(Fixture $fixture)
    {
        $fixture->load(['league', 'home', 'away', 'predictions']);

        return view('admin.grading.show', ['f' => $fixture, 'kind' => GradingQueue::kind($fixture), 'disagree' => GradingQueue::disagree($fixture)]);
    }

    public function decide(Request $r, Fixture $fixture, ResultsService $results)
    {
        $data = $r->validate([
            'choice' => 'required|in:footystats,apifootball,score,void,open',
            'home' => 'nullable|required_if:choice,score|integer|min:0|max:30',
            'away' => 'nullable|required_if:choice,score|integer|min:0|max:30',
            'note' => 'nullable|string|max:300',
        ]);
        $me = $r->user()->name;
        $name = $fixture->home->name.' v '.$fixture->away->name;
        $note = trim((string) ($data['note'] ?? '')) ?: null;

        switch ($data['choice']) {
            case 'footystats':
                abort_if($fixture->ft_home === null, 422, 'FootyStats has no full-time score for this match yet.');
                $fixture->update(['status' => 'finished', 'grading_status' => 'decided', 'grading_note' => $note, 'graded_by' => $me]);
                $text = "kept the FootyStats score {$fixture->ft_home}-{$fixture->ft_away}";
                break;
            case 'apifootball':
                abort_if($fixture->live_home === null, 422, 'API-Football has no score for this match.');
                $fixture->update(['status' => 'finished', 'ft_home' => $fixture->live_home, 'ft_away' => $fixture->live_away, 'grading_status' => 'decided', 'grading_note' => $note, 'graded_by' => $me]);
                $text = "used the API-Football score {$fixture->live_home}-{$fixture->live_away}";
                break;
            case 'score':
                $fixture->update(['status' => 'finished', 'ft_home' => (int) $data['home'], 'ft_away' => (int) $data['away'], 'grading_status' => 'decided', 'grading_note' => $note, 'graded_by' => $me]);
                $text = "set the score to {$data['home']}-{$data['away']}";
                break;
            case 'void':
                $fixture->update(['status' => $fixture->status === 'postponed' ? 'postponed' : 'abandoned', 'ft_home' => null, 'ft_away' => null, 'grading_status' => 'decided', 'grading_note' => $note, 'graded_by' => $me]);
                $text = 'made it void (picks leave the record)';
                break;
            default:
                $fixture->update(['grading_status' => 'open', 'grading_note' => $note, 'graded_by' => $me]);
                $text = 'kept it open';
        }

        $results->regrade($fixture->fresh());
        AdminActivity::log('grading.decide', "{$name}: {$text}".($note ? " — {$note}" : ''), ['fixture' => $fixture->id]);
        WebCache::flush('grading');

        return redirect()->route('admin.grading.show', $fixture)->with('toast', 'Saved. The Results page, slips and hit rates are updated.');
    }
}

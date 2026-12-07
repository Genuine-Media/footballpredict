<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminActivity;
use App\Models\BookingCode;
use App\Models\Slip;
use App\Services\PageRules;
use App\Services\SlipService;
use App\Services\WebCache;
use Illuminate\Http\Request;

/** Today's and tomorrow's slips: check the picks, add booking codes, rebuild before the legs lock. */
class SlipsController extends Controller
{
    public function index(Request $r, SlipService $slips)
    {
        $day = $r->query('day') === 'tomorrow' ? 'tomorrow' : 'today';
        $date = PageRules::today()->addDays($day === 'tomorrow' ? 1 : 0)->toDateString();
        $built = $slips->slipsOn($date);
        $rows = collect(SlipService::NAMES)->map(fn ($name, $type) => ['type' => $type, 'name' => $name, 'slip' => $built->get($type)]);

        return view('admin.slips.index', ['rows' => $rows, 'day' => $day, 'date' => $date]);
    }

    public function show(Slip $slip)
    {
        $slip->load(['legs.prediction.fixture.league', 'legs.prediction.fixture.home', 'legs.prediction.fixture.away', 'codes']);

        return view('admin.slips.show', ['slip' => $slip, 'name' => SlipService::NAMES[$slip->type] ?? $slip->type, 'locked' => SlipService::locked($slip), 'books' => config('footballpredict.bookmakers')]);
    }

    public function codes(Request $r, Slip $slip)
    {
        $books = config('footballpredict.bookmakers');
        $rules = [];
        foreach ($books as $key => $label) {
            $rules["codes.{$key}"] = ['nullable', 'string', 'regex:/^[A-Za-z0-9]{5,12}$/'];
        }
        $r->validate($rules, ['regex' => 'A code is 5 to 12 letters or numbers.']);
        $set = [];
        foreach ($books as $key => $label) {
            $code = strtoupper(trim((string) $r->input("codes.{$key}")));
            $existing = BookingCode::where('slip_id', $slip->id)->where('bookmaker', $key)->first();
            if ($code === '') {
                $existing?->delete();

                continue;
            }
            if (! $existing || $existing->code !== $code) {
                BookingCode::updateOrCreate(['slip_id' => $slip->id, 'bookmaker' => $key], ['code' => $code, 'added_by' => $r->user()->name, 'added_at' => now()]);
            }
            $set[] = "{$label} {$code}";
        }
        AdminActivity::log('slips.codes', 'Booking codes for '.(SlipService::NAMES[$slip->type] ?? $slip->type).' ('.$slip->date->format('j M').'): '.($set ? implode(', ', $set) : 'all removed'), ['slip' => $slip->id]);
        WebCache::flush('codes');

        return back()->with('toast', $set ? 'Codes saved. They show on the slip pages now; a bookmaker without a code stays hidden.' : 'Codes removed.');
    }

    public function rebuild(Slip $slip, SlipService $slips)
    {
        $slip->load('legs.prediction.fixture');
        abort_if(SlipService::locked($slip), 422, 'The legs lock one hour before the first kick-off.');
        $type = $slip->type;
        $date = $slip->date->toDateString();
        $result = $slips->rebuildType($type, $date);
        $new = Slip::where('type', $type)->whereDate('date', $date)->first();
        AdminActivity::log('slips.rebuild', 'Rebuilt '.(SlipService::NAMES[$type] ?? $type)." for {$date}: {$result}");
        WebCache::flush('slips');

        return $new ? redirect()->route('admin.slips.show', $new)->with('toast', 'Slip rebuilt from the latest tips. Booking codes from the old slip were removed: add new ones.')
            : redirect()->route('admin.slips')->with('toast', 'No mix of today\'s strongest picks fits this slip any more, so there is no slip.');
    }

    public function build(Request $r, SlipService $slips)
    {
        $day = $r->input('day') === 'tomorrow' ? 1 : 0;
        $date = PageRules::today()->addDays($day)->toDateString();
        $report = $slips->buildFor($date);
        $built = collect($report)->filter(fn ($s) => $s === 'built')->count();
        AdminActivity::log('slips.build', "Built slips for {$date}: {$built} new");
        WebCache::flush('slips');

        return back()->with('toast', $built ? "{$built} ".($built === 1 ? 'slip' : 'slips').' built.' : 'No new slips: the ones that could be built already exist.');
    }
}

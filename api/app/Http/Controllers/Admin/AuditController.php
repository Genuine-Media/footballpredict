<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminActivity;
use App\Services\PageRules;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/** Audit Logs: every admin action, with who made it and when. Super Admin only. */
class AuditController extends Controller
{
    public function __invoke(Request $r)
    {
        $q = AdminActivity::query();
        if ($s = trim((string) $r->query('q'))) {
            $q->where(fn ($w) => $w->where('user_name', 'like', "%{$s}%")->orWhere('action', 'like', "%{$s}%")->orWhere('summary', 'like', "%{$s}%"));
        }
        if ($a = $r->query('action')) {
            $q->where('action', $a);
        }
        $tz = PageRules::tz();
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $r->query('from'))) {
            $q->where('created_at', '>=', Carbon::parse($r->query('from'), $tz)->startOfDay()->utc());
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $r->query('to'))) {
            $q->where('created_at', '<=', Carbon::parse($r->query('to'), $tz)->endOfDay()->utc());
        }

        return view('admin.audit', [
            'rows' => $q->with('user')->latest('created_at')->latest('id')->paginate(50)->withQueryString(),
            'actions' => AdminActivity::query()->distinct()->orderBy('action')->pluck('action'),
            'total' => AdminActivity::count(),
            'f' => ['q' => $s, 'action' => $a, 'from' => $r->query('from'), 'to' => $r->query('to')],
        ]);
    }
}

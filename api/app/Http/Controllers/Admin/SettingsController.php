<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminActivity;
use App\Models\Fixture;
use App\Models\JobRun;
use App\Models\League;
use App\Models\Setting;
use App\Services\FootyStatsImporter;
use App\Services\LiveScoreService;
use App\Services\PageRules;
use App\Services\PredictionService;
use App\Services\WebCache;
use Illuminate\Http\Request;

class SettingsController extends Controller
{
    public function index()
    {
        $import = JobRun::where('job', 'import')->latest('started_at')->first();
        $okImport = JobRun::lastOk('import');
        $live = Fixture::max('live_updated_at');

        return view('admin.settings', [
            'feeds' => [
                ['key' => 'footystats', 'name' => 'FootyStats', 'what' => 'Fixtures, odds, full-time scores and grading', 'configured' => (bool) config('footballpredict.footystats.key'),
                    'state' => $okImport ? 'Last update '.$okImport->tz(PageRules::tz())->format('j M, H:i') : 'No update yet', 'error' => $import && $import->status === 'failed' ? $import->message : null],
                ['key' => 'apifootball', 'name' => 'API-Football', 'what' => 'In-play scores only (display)', 'configured' => (bool) config('footballpredict.api_football.key'),
                    'state' => $live ? 'Last live score '.\Illuminate\Support\Carbon::parse($live)->tz(PageRules::tz())->format('j M, H:i') : 'No live scores yet', 'error' => null],
            ],
            'rules' => [
                'lock' => (int) Setting::get('lock_minutes', 60), 'refresh' => (int) Setting::get('refresh_hours', 2),
                'min' => (float) Setting::get('home_odds_min', 1.10), 'max' => (float) Setting::get('home_odds_max', 1.50),
                'rated' => (int) Setting::get('rated_min', 3),
            ],
            'allowlist' => (string) Setting::get('admin_ip_allowlist', ''),
        ]);
    }

    public function leaguesIndex()
    {
        return view('admin.leagues', ['leagues' => League::orderBy('sort_order')->get()]);
    }

    /** WhatsApp and Telegram buttons on the site. */
    public function contactIndex()
    {
        return view('admin.contact', [
            'whatsapp' => (string) Setting::get('contact_whatsapp', ''),
            'telegram' => (string) Setting::get('contact_telegram', ''),
            'saved' => \App\Models\Setting::whereIn('key', ['contact_whatsapp', 'contact_telegram'])->max('updated_at'),
        ]);
    }

    public function contact(Request $r)
    {
        $d = $r->validate([
            'whatsapp' => ['nullable', 'string', 'max:30', 'regex:/^[\d\s+()-]*$/'],
            'telegram' => ['nullable', 'string', 'max:120', 'regex:/^(@[A-Za-z0-9_]{4,}|https:\/\/t\.me\/\S+)?$/'],
        ], ['whatsapp.regex' => 'Use digits only, country code first (e.g. 2348012345678).', 'telegram.regex' => 'Use a t.me link (https://t.me/…) or @name.']);
        $wa = preg_replace('/\D+/', '', (string) ($d['whatsapp'] ?? ''));
        $tg = trim((string) ($d['telegram'] ?? ''));
        Setting::put('contact_whatsapp', $wa);
        Setting::put('contact_telegram', $tg);
        AdminActivity::log('settings.contact', 'Contact links: WhatsApp '.($wa ?: 'hidden').', Telegram '.($tg ?: 'hidden'));
        WebCache::flush('contact');

        return back()->with('toast', 'Contact links saved.');
    }

    public function rules(Request $r)
    {
        $d = $r->validate([
            'lock' => 'required|in:30,60,120', 'refresh' => 'required|in:1,2,4',
            'min' => 'required|numeric|min:1.01|max:5', 'max' => 'required|numeric|gt:min|max:10', 'rated' => 'required|in:3,4',
        ], ['max.gt' => 'The lowest odds must be below the highest.']);
        Setting::put('lock_minutes', (int) $d['lock']);
        Setting::put('refresh_hours', (int) $d['refresh']);
        Setting::put('home_odds_min', round((float) $d['min'], 2));
        Setting::put('home_odds_max', round((float) $d['max'], 2));
        Setting::put('rated_min', (int) $d['rated']);
        AdminActivity::log('settings.rules', "Prediction rules: lock {$d['lock']} min before kick-off, refresh every {$d['refresh']} h, homepage odds {$d['min']}–{$d['max']}, sure pages ".((int) $d['rated'] === 4 ? 'Very High only' : 'High or Very High'));
        WebCache::flush('settings');

        return back()->with('toast', 'Rules saved.');
    }

    public function leagues(Request $r)
    {
        $changes = [];
        foreach (League::all() as $l) {
            $active = $r->boolean("active.{$l->id}");
            $featured = $r->boolean("featured.{$l->id}");
            $previews = $r->boolean("previews.{$l->id}");
            $season = $r->input("season.{$l->id}");
            $upd = ['is_active' => $active, 'is_featured' => $featured, 'has_previews' => $previews];
            if ($season !== null && $season !== '' && ctype_digit((string) $season) && (int) $season !== (int) $l->footystats_season_id) {
                app(FootyStatsImporter::class)->setSeason($l, (int) $season);
                $changes[] = "{$l->name} season {$season}";
            }
            $l->fill($upd);
            if ($l->isDirty()) {
                $changes[] = $l->name.': '.implode(', ', array_map(fn ($k) => $k.' '.($l->{$k} ? 'on' : 'off'), array_keys($l->getDirty())));
                $l->save();
            }
        }
        if ($changes) {
            AdminActivity::log('settings.leagues', 'Leagues: '.implode('; ', $changes));
            WebCache::flush('leagues');
        }

        return back()->with('toast', $changes ? 'Leagues saved.' : 'Nothing changed.');
    }

    public function check(string $feed, FootyStatsImporter $importer, PredictionService $predict, LiveScoreService $live)
    {
        try {
            if ($feed === 'footystats') {
                $today = PageRules::today();
                $n = JobRun::track('import', fn () => $importer->importDates([$today->toDateString(), $today->copy()->addDay()->toDateString()]));
                $p = $predict->run(1);
                $msg = "FootyStats OK: {$n} matches checked, {$p['predicted']} tips refreshed.";
            } else {
                $n = $live->run();
                $msg = config('footballpredict.api_football.key') ? "API-Football OK: {$n} live ".($n === 1 ? 'match' : 'matches').' updated.' : 'API-Football key is not set in .env.';
            }
            AdminActivity::log('settings.check', $msg);
            WebCache::flush('check');

            return back()->with('toast', $msg);
        } catch (\Throwable $e) {
            return back()->with('error', 'Check failed: '.mb_substr($e->getMessage(), 0, 300));
        }
    }

    public function security(Request $r)
    {
        $ips = array_values(array_filter(array_map('trim', preg_split('/[\s,]+/', (string) $r->input('allowlist')))));
        foreach ($ips as $ip) {
            if (! filter_var($ip, FILTER_VALIDATE_IP)) {
                return back()->with('error', "\"{$ip}\" is not an IP address.");
            }
        }
        if ($ips && ! in_array($r->ip(), $ips, true)) {
            return back()->with('error', 'Add your own IP ('.$r->ip().') too, or you would lock yourself out.');
        }
        Setting::put('admin_ip_allowlist', implode(',', $ips));
        AdminActivity::log('settings.security', $ips ? 'IP allowlist: '.implode(', ', $ips) : 'IP allowlist turned off');

        return back()->with('toast', $ips ? 'Only these IP addresses can open the admin now.' : 'IP allowlist off: any network can reach the sign-in page.');
    }
}

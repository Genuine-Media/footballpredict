<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminActivity;
use App\Models\League;
use App\Models\SeoPage;
use App\Services\WebCache;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/** Website SEO: pick a page of the site and set its search title, description, heading and intro. Empty fields keep the site's own text. */
class SeoController extends Controller
{
    /** Every page that can be overridden: [group => [path => label]]. */
    public static function pages(): array
    {
        $pages = config('footballpredict.seo_pages');
        $pages['League pages'] = League::where('is_active', true)->orderBy('sort_order')->get()
            ->mapWithKeys(fn (League $l) => [$l->path() => $l->name.' predictions'])->all();

        return $pages;
    }

    public function index(Request $r)
    {
        $custom = SeoPage::all()->reject(fn ($p) => $p->isEmpty())->keyBy('path');
        $group = (string) $r->query('group');
        $s = mb_strtolower(trim((string) $r->query('q')));
        $all = self::pages();
        $list = [];
        foreach ($all as $g => $pages) {
            if ($group !== '' && $group !== $g) {
                continue;
            }
            foreach ($pages as $path => $label) {
                if ($s !== '' && ! str_contains(mb_strtolower($label.' '.$path), $s)) {
                    continue;
                }
                $list[$g][$path] = $label;
            }
        }

        return view('admin.seo.index', [
            'list' => $list, 'custom' => $custom, 'groups' => array_keys($all), 'group' => $group, 'search' => $r->query('q'),
            'total' => array_sum(array_map('count', $all)),
        ]);
    }

    public function edit(Request $r)
    {
        $path = $this->path($r);
        $label = collect(self::pages())->flatMap(fn ($p) => $p)->get($path, $path);

        return view('admin.seo.edit', [
            'path' => $path, 'label' => $label, 'seo' => SeoPage::firstOrNew(['path' => $path]), 'defaults' => self::siteDefaults($path),
        ]);
    }

    /**
     * The page's own text (title, description, heading, intro, and the homepage's
     * footer article) as the website has it, read here so the fields open filled
     * in even when the browser can't reach the site. Null when the site can't be read.
     */
    public static function siteDefaults(string $path): ?array
    {
        $key = 'fp:seo-defaults:'.md5($path);
        if (is_array($hit = Cache::get($key))) {
            return $hit;
        }
        try {
            $res = Http::timeout(8)->acceptJson()
                // the host's firewall turns away script-like callers, even the site's own
                ->withUserAgent('Mozilla/5.0 (X11; Linux x86_64) FootballPredictAPI/1.0')
                ->get(rtrim((string) config('footballpredict.site_url'), '/').'/api/seo-defaults', ['path' => $path]);
            $d = $res->successful() ? $res->json() : null;
        } catch (\Throwable) {
            $d = null;
        }
        if (! is_array($d) || ! array_key_exists('title', $d)) {
            return null;
        }
        Cache::put($key, $d, 600);

        return $d;
    }

    public function save(Request $r)
    {
        $path = $this->path($r);
        $d = $r->validate([
            'title' => 'nullable|string|max:190', 'description' => 'nullable|string|max:320',
            'h1' => 'nullable|string|max:190', 'intro' => 'nullable|string|max:5000', 'body' => 'nullable|string|max:30000',
        ]);
        $seo = SeoPage::firstOrNew(['path' => $path]);
        $clean = fn ($k) => ($v = trim((string) ($d[$k] ?? ''))) !== '' ? $v : null;
        $seo->fill(['title' => $clean('title'), 'description' => $clean('description'), 'h1' => $clean('h1'), 'intro' => $clean('intro'), 'body' => $clean('body'), 'updated_by' => $r->user()->name])->save();
        AdminActivity::log('seo.update', "SEO for {$path}: ".($seo->isEmpty() ? 'back to the site\'s own text' : implode(', ', array_keys($seo->toSite()))), ['target' => 'Page '.$path]);
        WebCache::flush('seo');

        return redirect()->route('admin.seo.edit', ['path' => $path])->with('toast', $seo->isEmpty() ? 'Saved. This page uses the site\'s own text again.' : 'Saved. The page shows the new text within a minute.');
    }

    private function path(Request $r): string
    {
        $path = '/'.ltrim(trim((string) $r->input('path', $r->query('path'))), '/');
        abort_unless(collect(self::pages())->flatMap(fn ($p) => $p)->has($path), 404, 'That page can\'t be edited here.');

        return $path;
    }
}

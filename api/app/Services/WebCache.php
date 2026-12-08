<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/** Tells the Next.js site to drop its cached pages after a job changes picks or results. */
class WebCache
{
    public static function flush(string $reason = 'update'): void
    {
        $url = config('footballpredict.web_revalidate_url');
        if (! $url) {
            return;
        }
        try {
            Http::timeout(10)->withUserAgent('Mozilla/5.0 (X11; Linux x86_64) FootballPredictAPI/1.0')->post($url, ['secret' => config('footballpredict.web_revalidate_secret'), 'reason' => $reason]);
        } catch (\Throwable $e) {
            Log::warning('Web revalidate failed: '.$e->getMessage());
        }
    }
}

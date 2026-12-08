<?php

use Illuminate\Support\Carbon;

if (! function_exists('lagos')) {
    /** A time in Lagos (site) time, for the admin screens. */
    function lagos($time, string $format = 'j M, H:i'): string
    {
        if (! $time) {
            return '–';
        }

        return Carbon::parse($time)->tz(config('footballpredict.site_timezone', 'Africa/Lagos'))->format($format);
    }
}

if (! function_exists('tip_text')) {
    function tip_text(?string $market, ?string $selection): string
    {
        if (! $selection) {
            return '–';
        }

        return match ($market) {
            'OU25' => $selection === 'O' ? 'Over 2.5' : 'Under 2.5',
            default => $selection,
        };
    }
}

if (! function_exists('rating_name')) {
    /** Engine rating 1–4 as a word (admin only; the site never shows ratings). */
    function rating_name(?int $rating): string
    {
        return [4 => 'Very High', 3 => 'High', 2 => 'Normal', 1 => 'Low'][$rating] ?? '–';
    }
}

if (! function_exists('odds_fmt')) {
    function odds_fmt($odds): string
    {
        return $odds ? number_format((float) $odds, 2) : '–';
    }
}

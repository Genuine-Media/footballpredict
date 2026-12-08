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

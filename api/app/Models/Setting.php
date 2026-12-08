<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class Setting extends Model
{
    protected $primaryKey = 'key';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    /** A setting from the settings table, falling back to config footballpredict.defaults. */
    public static function get(string $key, mixed $default = null): mixed
    {
        $all = Cache::remember('fp.settings', 60, fn () => static::query()->pluck('value', 'key')->all());
        if (array_key_exists($key, $all)) {
            $v = json_decode($all[$key], true);

            return $v ?? $all[$key];
        }

        return data_get(config('footballpredict.defaults'), $key, $default);
    }

    public static function put(string $key, mixed $value): void
    {
        static::query()->updateOrCreate(['key' => $key], ['value' => json_encode($value)]);
        Cache::forget('fp.settings');
    }
}

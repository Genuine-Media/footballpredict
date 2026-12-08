<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class JobRun extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected $casts = ['started_at' => 'datetime', 'finished_at' => 'datetime'];

    /** Run a job body and record it, so the site can show "Last check" and admins can see failures. */
    public static function track(string $job, callable $fn): mixed
    {
        $run = static::create(['job' => $job, 'started_at' => now()]);
        try {
            $result = $fn();
            $run->update(['finished_at' => now(), 'status' => 'ok', 'message' => is_string($result) ? $result : json_encode($result)]);

            return $result;
        } catch (\Throwable $e) {
            $run->update(['finished_at' => now(), 'status' => 'failed', 'message' => mb_substr($e->getMessage(), 0, 1000)]);
            throw $e;
        }
    }

    public static function lastOk(string $job): ?\Illuminate\Support\Carbon
    {
        $v = static::where('job', $job)->where('status', 'ok')->latest('finished_at')->value('finished_at');

        return $v ? \Illuminate\Support\Carbon::parse($v) : null;
    }
}

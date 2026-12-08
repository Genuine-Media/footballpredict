<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LeagueStat extends Model
{
    protected $guarded = [];

    protected $casts = ['goals_avg' => 'float', 'corners_avg' => 'float'];

    public function league(): BelongsTo
    {
        return $this->belongsTo(League::class);
    }
}

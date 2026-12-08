<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TeamStat extends Model
{
    protected $guarded = [];

    protected $casts = ['home' => 'array', 'away' => 'array', 'streaks' => 'array', 'ppg' => 'float', 'ppg_last6' => 'float', 'goals_for_avg' => 'float', 'goals_against_avg' => 'float'];

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    public function season(): BelongsTo
    {
        return $this->belongsTo(Season::class);
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Prediction extends Model
{
    protected $guarded = [];

    protected $casts = [
        'is_locked' => 'boolean', 'locked_at' => 'datetime', 'generated_at' => 'datetime', 'settled_at' => 'datetime',
        'odds' => 'float', 'implied_prob' => 'float', 'probability' => 'float', 'gap' => 'float', 'home_ppg' => 'float', 'away_ppg' => 'float',
    ];

    public function fixture(): BelongsTo
    {
        return $this->belongsTo(Fixture::class);
    }
}

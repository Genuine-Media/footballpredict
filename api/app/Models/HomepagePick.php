<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A pick staff chose for the homepage on one date (Top Match, Best Bet or Top Prediction). */
class HomepagePick extends Model
{
    public const SLOTS = ['top' => 'Top Match', 'best' => 'Best Bets Today', 'pick' => "Today's Top Predictions"];

    /** How many rows each slot may hold. */
    public const LIMITS = ['top' => 1, 'best' => 5, 'pick' => 20];

    protected $guarded = [];

    protected $casts = ['date' => 'date', 'odds' => 'float'];

    public function fixture(): BelongsTo
    {
        return $this->belongsTo(Fixture::class);
    }

    public function prediction(): BelongsTo
    {
        return $this->belongsTo(Prediction::class);
    }
}

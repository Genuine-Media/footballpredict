<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Slip extends Model
{
    protected $guarded = [];

    protected $casts = ['date' => 'date', 'total_odds' => 'float', 'implied_prob' => 'float', 'settled_at' => 'datetime'];

    public function legs(): HasMany
    {
        return $this->hasMany(SlipLeg::class)->orderBy('position');
    }

    public function codes(): HasMany
    {
        return $this->hasMany(BookingCode::class);
    }
}

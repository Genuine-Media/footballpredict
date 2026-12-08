<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SlipLeg extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected $casts = ['odds_at_publish' => 'float'];

    public function slip(): BelongsTo
    {
        return $this->belongsTo(Slip::class);
    }

    public function prediction(): BelongsTo
    {
        return $this->belongsTo(Prediction::class);
    }
}

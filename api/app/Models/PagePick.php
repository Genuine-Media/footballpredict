<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PagePick extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected $casts = ['date' => 'date', 'published_at' => 'datetime'];

    public function prediction(): BelongsTo
    {
        return $this->belongsTo(Prediction::class);
    }

    public function slip(): BelongsTo
    {
        return $this->belongsTo(Slip::class);
    }
}

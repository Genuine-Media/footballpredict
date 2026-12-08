<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Season extends Model
{
    protected $guarded = [];

    protected $casts = ['is_current' => 'boolean', 'imported_at' => 'datetime'];

    public function league(): BelongsTo
    {
        return $this->belongsTo(League::class);
    }
}

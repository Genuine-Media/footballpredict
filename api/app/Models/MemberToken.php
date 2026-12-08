<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MemberToken extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected $casts = ['last_used_at' => 'datetime', 'created_at' => 'datetime'];

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }
}

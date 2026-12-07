<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AdminLogin extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected $casts = ['success' => 'boolean', 'created_at' => 'datetime'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function record(?User $user, ?string $email, bool $success, ?string $reason = null): void
    {
        static::create([
            'user_id' => $user?->id, 'email' => $email, 'success' => $success, 'reason' => $reason,
            'ip' => request()->ip(), 'user_agent' => mb_substr((string) request()->userAgent(), 0, 255), 'created_at' => now(),
        ]);
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Auth;

/** Every admin action, with who made it and when. */
class AdminActivity extends Model
{
    protected $table = 'admin_activity';

    public $timestamps = false;

    protected $guarded = [];

    protected $casts = ['details' => 'array', 'created_at' => 'datetime'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function log(string $action, string $summary, array $details = []): void
    {
        $u = Auth::user();
        static::create(['user_id' => $u?->id, 'user_name' => $u?->name ?? 'system', 'action' => $action, 'summary' => mb_substr($summary, 0, 500), 'details' => $details ?: null, 'created_at' => now()]);
    }
}

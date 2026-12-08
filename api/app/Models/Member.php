<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A site member (footballpredict.com account). Staff are App\Models\User. */
class Member extends Model
{
    protected $guarded = [];

    protected $hidden = ['password'];

    protected $casts = ['phone_verified_at' => 'datetime', 'email_verified_at' => 'datetime', 'whatsapp' => 'boolean', 'two_step' => 'boolean', 'prefs' => 'array', 'password' => 'hashed'];

    public function tokens(): HasMany
    {
        return $this->hasMany(MemberToken::class);
    }

    public function isVerified(): bool
    {
        return $this->phone_verified_at !== null || $this->email_verified_at !== null;
    }

    public function maskedPhone(): ?string
    {
        if (! $this->phone) {
            return null;
        }
        $cc = substr($this->phone, 0, 3);
        $rest = substr($this->phone, 3);

        return '+'.$cc.' '.substr($rest, 0, 3).' *** '.substr($rest, -4);
    }
}

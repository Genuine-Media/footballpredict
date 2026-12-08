<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Staff account for admin.footballpredict.com. Members (later) get their own
 * table and can never sign in here.
 */
class User extends Authenticatable
{
    public const ROLES = ['super_admin' => 'Super admin', 'editor' => 'Editor', 'analyst' => 'Analyst', 'support' => 'Support'];

    /** Who can do what (accounts and admin spec, "Roles and permissions"). */
    public const PERMISSIONS = [
        'dashboard' => ['label' => 'See the dashboard', 'roles' => ['super_admin', 'editor', 'analyst', 'support']],
        'previews' => ['label' => 'Review and publish previews', 'roles' => ['super_admin', 'editor', 'analyst']],
        'tips' => ['label' => 'Edit tips, bet slips and grading', 'roles' => ['super_admin', 'editor', 'analyst']],
        'codes' => ['label' => 'Add booking codes', 'roles' => ['super_admin', 'editor']],
        'blog' => ['label' => 'Write blog posts', 'roles' => ['super_admin', 'editor']],
        'members' => ['label' => 'See and help members', 'roles' => ['super_admin', 'support']],
        'members_suspend' => ['label' => 'Suspend or delete members', 'roles' => ['super_admin', 'support']],
        'team' => ['label' => 'Manage admins and roles', 'roles' => ['super_admin']],
        'settings' => ['label' => 'Site settings and payments', 'roles' => ['super_admin']],
    ];

    protected $fillable = ['name', 'email', 'password', 'role', 'is_active'];

    protected $hidden = ['password', 'remember_token', 'totp_secret', 'backup_codes'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'totp_secret' => 'encrypted',
            'totp_confirmed_at' => 'datetime',
            'backup_codes' => 'array',
            'is_active' => 'boolean',
            'last_login_at' => 'datetime',
        ];
    }

    public function can_(string $permission): bool
    {
        return $this->is_active && in_array($this->role, self::PERMISSIONS[$permission]['roles'] ?? [], true);
    }

    public function roleName(): string
    {
        return self::ROLES[$this->role] ?? $this->role;
    }

    public function initials(): string
    {
        $parts = preg_split('/\s+/', trim($this->name));

        return strtoupper(substr($parts[0] ?? '', 0, 1).substr($parts[1] ?? '', 0, 1)) ?: 'AD';
    }

    public function hasTwoStep(): bool
    {
        return $this->totp_secret && $this->totp_confirmed_at;
    }

    /** Ten new one-time backup codes; returns them in plain text once. */
    public function newBackupCodes(): array
    {
        $plain = [];
        for ($i = 0; $i < 10; $i++) {
            $plain[] = strtoupper(Str::random(4).'-'.Str::random(4));
        }
        $this->backup_codes = array_map(fn ($c) => Hash::make($c), $plain);
        $this->save();

        return $plain;
    }

    public function useBackupCode(string $code): bool
    {
        $code = strtoupper(trim($code));
        foreach ($this->backup_codes ?? [] as $i => $hash) {
            if (Hash::check($code, $hash)) {
                $codes = $this->backup_codes;
                unset($codes[$i]);
                $this->backup_codes = array_values($codes);
                $this->save();

                return true;
            }
        }

        return false;
    }

    public function trustedDevices(): HasMany
    {
        return $this->hasMany(AdminTrustedDevice::class);
    }

    public static function isWorkEmail(string $email): bool
    {
        $domain = config('footballpredict.admin_email_domain', 'footballpredict.com');

        return (bool) preg_match('/^[^@\s]+@'.preg_quote($domain, '/').'$/i', trim($email));
    }
}

<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;

/**
 * Staff account for admin.footballpredict.com. Members (later) get their own
 * table and can never sign in here.
 */
class User extends Authenticatable
{
    public const ROLES = ['super_admin' => 'Super Admin', 'editor' => 'Editor', 'analyst' => 'Analyst', 'support' => 'Support'];

    /** Who can do what (accounts and admin spec, "Roles and permissions"). */
    public const PERMISSIONS = [
        'dashboard' => ['label' => 'See the dashboard', 'roles' => ['super_admin', 'editor', 'analyst', 'support']],
        'previews' => ['label' => 'Review and publish previews', 'roles' => ['super_admin', 'editor', 'analyst']],
        'tips' => ['label' => 'Edit tips, bet slips and grading', 'roles' => ['super_admin', 'editor', 'analyst']],
        'codes' => ['label' => 'Add booking codes', 'roles' => ['super_admin', 'editor']],
        'content' => ['label' => 'SEO and contact links', 'roles' => ['super_admin', 'editor']],
        'blog' => ['label' => 'Write blog posts', 'roles' => ['super_admin', 'editor']],
        'members' => ['label' => 'See and help members', 'roles' => ['super_admin', 'support']],
        'members_suspend' => ['label' => 'Suspend or delete members', 'roles' => ['super_admin', 'support']],
        'team' => ['label' => 'Manage admins and roles', 'roles' => ['super_admin']],
        'settings' => ['label' => 'Site settings and payments', 'roles' => ['super_admin']],
    ];

    protected $fillable = ['name', 'email', 'password', 'role', 'is_active'];

    protected $hidden = ['password', 'remember_token', 'totp_secret', 'backup_codes'];

    /** A temporary password that is easy to read out and type: four groups of four, no look-alike characters. */
    public static function readablePassword(): string
    {
        $alphabet = 'abcdefghjkmnpqrstuvwxyz23456789';
        $out = '';
        for ($i = 0; $i < 16; $i++) {
            $out .= $alphabet[random_int(0, strlen($alphabet) - 1)].($i % 4 === 3 && $i < 15 ? '-' : '');
        }

        return $out;
    }

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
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

    public static function isWorkEmail(string $email): bool
    {
        $domain = config('footballpredict.admin_email_domain', 'footballpredict.com');

        return (bool) preg_match('/^[^@\s]+@'.preg_quote($domain, '/').'$/i', trim($email));
    }
}

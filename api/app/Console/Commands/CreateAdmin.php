<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class CreateAdmin extends Command
{
    protected $signature = 'fp:admin {email} {name} {--role=super_admin : super_admin, editor, analyst or support}';

    protected $description = 'Create an admin for admin.footballpredict.com (the first super admin; others are invited from the Admin team page)';

    public function handle(): int
    {
        $email = strtolower(trim($this->argument('email')));
        if (! User::isWorkEmail($email)) {
            $this->error('Use an @'.config('footballpredict.admin_email_domain').' email.');

            return self::FAILURE;
        }
        $role = $this->option('role');
        if (! isset(User::ROLES[$role])) {
            $this->error('Role must be one of: '.implode(', ', array_keys(User::ROLES)));

            return self::FAILURE;
        }
        $password = Str::password(16, symbols: false);
        $user = User::firstOrNew(['email' => $email]);
        $user->fill(['name' => $this->argument('name'), 'password' => $password, 'role' => $role, 'is_active' => true])->save();
        $this->info("{$user->name} <{$email}> is a ".User::ROLES[$role].'.');
        $this->line("Temporary password: {$password}");
        $this->line('At the first sign-in they link an authenticator app; change the password under My account.');

        return self::SUCCESS;
    }
}

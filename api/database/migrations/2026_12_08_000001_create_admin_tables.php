<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * admin.footballpredict.com: staff accounts with two-step sign-in, invites,
 * trusted browsers, sign-in and activity logs, and grading decisions.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->text('totp_secret')->nullable();          // encrypted
            $t->timestamp('totp_confirmed_at')->nullable();
            $t->text('backup_codes')->nullable();          // json of hashes
            $t->boolean('is_active')->default(true);
            $t->timestamp('last_login_at')->nullable();
            $t->string('last_login_ip', 45)->nullable();
        });

        Schema::create('admin_invites', function (Blueprint $t) {
            $t->id();
            $t->string('email');
            $t->string('role', 16);
            $t->string('token_hash', 64)->unique();
            $t->foreignId('invited_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('expires_at');
            $t->timestamp('accepted_at')->nullable();
            $t->timestamps();
        });

        Schema::create('admin_trusted_devices', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('token_hash', 64)->unique();
            $t->string('user_agent', 255)->nullable();
            $t->timestamp('expires_at');
            $t->timestamp('last_used_at')->nullable();
            $t->timestamps();
        });

        Schema::create('admin_logins', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('email')->nullable();
            $t->string('ip', 45)->nullable();
            $t->string('user_agent', 255)->nullable();
            $t->boolean('success')->default(false);
            $t->string('reason', 60)->nullable();
            $t->timestamp('created_at')->nullable()->index();
        });

        Schema::create('admin_activity', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('user_name')->nullable();
            $t->string('action', 60);
            $t->string('summary', 500);
            $t->json('details')->nullable();
            $t->timestamp('created_at')->nullable()->index();
        });

        Schema::table('fixtures', function (Blueprint $t) {
            // null = automatic; decided = an admin chose the result; open = kept open (postponed)
            $t->string('grading_status', 12)->nullable();
            $t->string('grading_note', 500)->nullable();
            $t->string('graded_by')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('fixtures', fn (Blueprint $t) => $t->dropColumn(['grading_status', 'grading_note', 'graded_by']));
        Schema::dropIfExists('admin_activity');
        Schema::dropIfExists('admin_logins');
        Schema::dropIfExists('admin_trusted_devices');
        Schema::dropIfExists('admin_invites');
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn(['totp_secret', 'totp_confirmed_at', 'backup_codes', 'is_active', 'last_login_at', 'last_login_ip']));
    }
};

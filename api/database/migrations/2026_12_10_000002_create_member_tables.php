<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Site members (design: Auth and Account): their own table, never staff. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('members', function (Blueprint $t) {
            $t->id();
            $t->string('name', 80);
            $t->string('phone', 20)->nullable()->unique(); // digits with country code, e.g. 2348031234567
            $t->string('email', 190)->nullable()->unique();
            $t->string('password');
            $t->string('country', 8)->default('ng');
            $t->timestamp('phone_verified_at')->nullable();
            $t->timestamp('email_verified_at')->nullable();
            $t->boolean('whatsapp')->default(false);
            $t->boolean('two_step')->default(false);
            $t->string('plan', 12)->default('free');
            $t->json('prefs')->nullable(); // leagues, alerts, odds format, pause_until
            $t->timestamps();
        });
        Schema::create('member_tokens', function (Blueprint $t) {
            $t->id();
            $t->foreignId('member_id')->constrained()->cascadeOnDelete();
            $t->string('token_hash', 64)->unique();
            $t->string('device', 120)->nullable();
            $t->string('ip', 45)->nullable();
            $t->timestamp('last_used_at')->nullable();
            $t->timestamp('created_at')->nullable();
        });
        Schema::create('member_codes', function (Blueprint $t) {
            $t->id();
            $t->string('target', 190); // phone digits or email
            $t->string('purpose', 12); // signup, reset
            $t->string('code_hash');
            $t->unsignedTinyInteger('attempts')->default(0);
            $t->timestamp('expires_at');
            $t->timestamp('created_at')->nullable();
            $t->index(['target', 'purpose']);
        });
        Schema::create('member_saved', function (Blueprint $t) {
            $t->id();
            $t->foreignId('member_id')->constrained()->cascadeOnDelete();
            $t->foreignId('fixture_id')->constrained()->cascadeOnDelete();
            $t->timestamp('created_at')->nullable();
            $t->unique(['member_id', 'fixture_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('member_saved');
        Schema::dropIfExists('member_codes');
        Schema::dropIfExists('member_tokens');
        Schema::dropIfExists('members');
    }
};

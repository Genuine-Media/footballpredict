<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Admin CMS (BetGenuine-style): homepage picks chosen by staff, expert match
 * analysis, and per-page SEO overrides for the site.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('homepage_picks', function (Blueprint $t) {
            $t->id();
            $t->date('date');
            // top = Top Match, best = Best Bets (4–5), pick = Today's Top Predictions (10–20)
            $t->string('slot', 8);
            $t->unsignedSmallInteger('position')->default(1);
            $t->foreignId('fixture_id')->constrained()->cascadeOnDelete();
            $t->foreignId('prediction_id')->nullable()->constrained()->nullOnDelete();
            $t->string('market', 8);
            $t->string('selection', 8);
            $t->decimal('odds', 7, 2)->nullable();
            $t->unsignedTinyInteger('rating')->nullable();
            $t->string('created_by')->nullable();
            $t->timestamps();
            $t->index(['date', 'slot']);
        });

        Schema::create('match_analyses', function (Blueprint $t) {
            $t->id();
            $t->foreignId('fixture_id')->unique()->constrained()->cascadeOnDelete();
            $t->foreignId('analyst_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('analyst_name')->nullable();
            $t->string('headline', 160)->nullable();
            $t->text('summary')->nullable();
            $t->text('body')->nullable();
            $t->text('key_stats')->nullable();
            $t->text('team_news')->nullable();
            $t->text('tactical')->nullable();
            $t->text('risk_note')->nullable();
            $t->string('status', 12)->default('draft'); // draft, published
            $t->timestamp('published_at')->nullable();
            $t->string('updated_by')->nullable();
            $t->timestamps();
        });

        Schema::create('seo_pages', function (Blueprint $t) {
            $t->id();
            $t->string('path', 190)->unique();
            $t->string('title', 190)->nullable();
            $t->string('description', 320)->nullable();
            $t->string('h1', 190)->nullable();
            $t->text('intro')->nullable();
            $t->string('updated_by')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('seo_pages');
        Schema::dropIfExists('match_analyses');
        Schema::dropIfExists('homepage_picks');
    }
};

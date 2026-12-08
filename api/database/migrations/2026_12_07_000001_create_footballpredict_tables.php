<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('leagues', function (Blueprint $t) {
            $t->id();
            $t->string('code', 8)->unique();           // ENG, NGA ...
            $t->string('name');
            $t->string('long_name')->nullable();
            $t->string('country');
            $t->string('country_slug');
            $t->string('league_slug');
            $t->string('page_path')->nullable();       // custom page, e.g. /npfl-predictions
            $t->string('footystats_name')->nullable(); // as matched in league-list
            $t->unsignedBigInteger('footystats_season_id')->nullable(); // current season
            $t->string('season_label')->nullable();
            $t->unsignedBigInteger('api_football_id')->nullable();
            $t->boolean('is_active')->default(true);
            $t->boolean('is_featured')->default(false);
            $t->boolean('has_previews')->default(false);
            $t->unsignedSmallInteger('sort_order')->default(0);
            $t->timestamps();
            $t->unique(['country_slug', 'league_slug']);
        });

        Schema::create('seasons', function (Blueprint $t) {
            $t->id();
            $t->foreignId('league_id')->constrained()->cascadeOnDelete();
            $t->unsignedBigInteger('footystats_id')->unique();
            $t->string('label');                       // 2025/2026 or 2026
            $t->unsignedInteger('year')->default(0);   // 20252026 or 2026, for ordering
            $t->boolean('is_current')->default(false);
            $t->timestamp('imported_at')->nullable();
            $t->timestamps();
        });

        Schema::create('teams', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('footystats_id')->unique();
            $t->unsignedBigInteger('api_football_id')->nullable()->index();
            $t->string('name');
            $t->string('short_code', 4)->nullable();
            $t->string('slug')->index();
            $t->string('image')->nullable();
            $t->timestamps();
        });

        Schema::create('fixtures', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('footystats_id')->unique();
            $t->unsignedBigInteger('api_football_id')->nullable()->index();
            $t->foreignId('league_id')->constrained();
            $t->foreignId('season_id')->nullable()->constrained();
            $t->foreignId('home_team_id')->constrained('teams');
            $t->foreignId('away_team_id')->constrained('teams');
            $t->timestamp('kickoff_at')->index();
            $t->integer('matchday')->nullable();
            // scheduled, live, finished, postponed, abandoned
            $t->string('status', 16)->default('scheduled')->index();
            $t->unsignedTinyInteger('live_home')->nullable();
            $t->unsignedTinyInteger('live_away')->nullable();
            $t->string('live_minute', 8)->nullable();  // 58', HT, 90+2'
            $t->string('live_status', 8)->nullable();  // API-Football short status
            $t->timestamp('live_updated_at')->nullable();
            $t->unsignedTinyInteger('ft_home')->nullable();
            $t->unsignedTinyInteger('ft_away')->nullable();
            $t->unsignedTinyInteger('ht_home')->nullable();
            $t->unsignedTinyInteger('ht_away')->nullable();
            $t->smallInteger('corners_home')->nullable();
            $t->smallInteger('corners_away')->nullable();
            $t->decimal('xg_home', 4, 2)->nullable();
            $t->decimal('xg_away', 4, 2)->nullable();
            $t->string('stadium')->nullable();
            $t->string('slug');                         // arsenal-vs-chelsea-prediction
            $t->timestamps();
            $t->index(['league_id', 'kickoff_at']);
            $t->index(['home_team_id', 'kickoff_at']);
            $t->index(['away_team_id', 'kickoff_at']);
            $t->index(['league_id', 'slug']);
        });

        Schema::create('odds', function (Blueprint $t) {
            $t->id();
            $t->foreignId('fixture_id')->constrained()->cascadeOnDelete();
            $t->string('market', 8);     // 1X2, DC, OU25, OU15, BTTS, CS, CRN95
            $t->string('selection', 8);  // 1, X, 2, 1X, 12, X2, O, U, GG, NG, 2-1
            $t->decimal('odds', 7, 2);
            $t->decimal('opening_odds', 7, 2)->nullable();
            $t->timestamp('fetched_at')->nullable();
            $t->unique(['fixture_id', 'market', 'selection']);
        });

        Schema::create('predictions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('fixture_id')->constrained()->cascadeOnDelete();
            // MAIN = the engine's main tip (1, X, 2, 1X, X2), DC, OU25, BTTS, CS,
            // FAV = the bookmaker favourite (homepage top picks)
            $t->string('market', 8);
            $t->string('selection', 8);
            $t->unsignedTinyInteger('rating')->nullable(); // 1 Low, 2 Normal, 3 High, 4 Very High; never shown
            $t->decimal('gap', 4, 2)->nullable();
            $t->decimal('home_ppg', 4, 2)->nullable();
            $t->decimal('away_ppg', 4, 2)->nullable();
            $t->string('predicted_score', 7)->nullable();
            $t->decimal('odds', 7, 2)->nullable();
            $t->decimal('implied_prob', 5, 2)->nullable();
            $t->string('model_version', 32);
            $t->boolean('is_locked')->default(false);
            $t->timestamp('locked_at')->nullable();
            $t->timestamp('generated_at')->nullable();
            $t->string('result', 8)->nullable();          // won, lost, void
            $t->timestamp('settled_at')->nullable();
            $t->string('note', 500)->nullable();           // analyst note (admin)
            $t->string('checked_by')->nullable();          // set only when a person checked it
            $t->timestamps();
            $t->unique(['fixture_id', 'market']);
            $t->index(['market', 'rating']);
        });

        Schema::create('prediction_edits', function (Blueprint $t) {
            $t->id();
            $t->foreignId('prediction_id')->constrained()->cascadeOnDelete();
            $t->json('before');
            $t->json('after');
            $t->string('edited_by')->nullable();
            $t->timestamp('created_at')->nullable();
        });

        Schema::create('slips', function (Blueprint $t) {
            $t->id();
            $t->string('type', 16);   // odds2, odds4, odds5, odds10, odds20, odds50, acca_*, cs_double, banker
            $t->date('date');
            $t->decimal('total_odds', 9, 2);
            $t->decimal('implied_prob', 5, 2);
            $t->string('status', 12)->default('published'); // published, won, lost, void
            $t->timestamp('settled_at')->nullable();
            $t->timestamps();
            $t->unique(['type', 'date']);
        });

        Schema::create('slip_legs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('slip_id')->constrained()->cascadeOnDelete();
            $t->foreignId('prediction_id')->constrained();
            $t->decimal('odds_at_publish', 7, 2);
            $t->string('result', 8)->nullable();
            $t->unsignedTinyInteger('position')->default(0);
        });

        Schema::create('booking_codes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('slip_id')->constrained()->cascadeOnDelete();
            $t->string('bookmaker', 16);
            $t->string('code', 16);
            $t->string('added_by')->nullable();
            $t->timestamp('added_at')->nullable();
            $t->unique(['slip_id', 'bookmaker']);
        });

        Schema::create('page_picks', function (Blueprint $t) {
            $t->id();
            $t->string('page_key', 40);
            $t->date('date');
            $t->foreignId('prediction_id')->nullable()->constrained()->cascadeOnDelete();
            $t->foreignId('slip_id')->nullable()->constrained()->cascadeOnDelete();
            $t->unsignedSmallInteger('position')->default(0);
            $t->timestamp('published_at')->nullable();
            $t->index(['page_key', 'date']);
            $t->unique(['page_key', 'date', 'prediction_id', 'slip_id'], 'page_picks_unique');
        });

        Schema::create('page_stats', function (Blueprint $t) {
            $t->id();
            $t->string('page_key', 40);
            $t->unsignedSmallInteger('window_days');
            $t->unsignedInteger('won')->default(0);
            $t->unsignedInteger('settled')->default(0);
            $t->decimal('hit_rate', 5, 2)->nullable();
            $t->timestamp('updated_at')->nullable();
            $t->unique(['page_key', 'window_days']);
        });

        Schema::create('team_stats', function (Blueprint $t) {
            $t->id();
            $t->foreignId('team_id')->constrained()->cascadeOnDelete();
            $t->foreignId('season_id')->constrained()->cascadeOnDelete();
            $t->unsignedSmallInteger('played')->default(0);
            $t->unsignedSmallInteger('won')->default(0);
            $t->unsignedSmallInteger('drawn')->default(0);
            $t->unsignedSmallInteger('lost')->default(0);
            $t->unsignedSmallInteger('goals_for')->default(0);
            $t->unsignedSmallInteger('goals_against')->default(0);
            $t->unsignedSmallInteger('points')->default(0);
            $t->decimal('ppg', 4, 2)->default(0);
            $t->decimal('ppg_last6', 4, 2)->nullable();
            $t->string('form', 12)->nullable();          // last 6, oldest first: WDLWWW
            $t->decimal('goals_for_avg', 4, 2)->default(0);
            $t->decimal('goals_against_avg', 4, 2)->default(0);
            $t->unsignedTinyInteger('over25_pct')->default(0);
            $t->unsignedTinyInteger('btts_pct')->default(0);
            $t->unsignedTinyInteger('clean_sheet_pct')->default(0);
            $t->unsignedTinyInteger('failed_to_score_pct')->default(0);
            $t->json('home')->nullable();                // played, won, drawn, lost, gf, ga, points, ppg
            $t->json('away')->nullable();
            $t->json('streaks')->nullable();             // current runs
            $t->unsignedSmallInteger('position')->nullable();
            $t->timestamps();
            $t->unique(['team_id', 'season_id']);
        });

        Schema::create('league_stats', function (Blueprint $t) {
            $t->id();
            $t->foreignId('league_id')->constrained()->cascadeOnDelete();
            $t->foreignId('season_id')->constrained()->cascadeOnDelete();
            $t->unsignedSmallInteger('matches')->default(0);
            $t->decimal('goals_avg', 4, 2)->default(0);
            $t->unsignedTinyInteger('over15_pct')->default(0);
            $t->unsignedTinyInteger('over25_pct')->default(0);
            $t->unsignedTinyInteger('btts_pct')->default(0);
            $t->unsignedTinyInteger('home_win_pct')->default(0);
            $t->unsignedTinyInteger('draw_pct')->default(0);
            $t->unsignedTinyInteger('away_win_pct')->default(0);
            $t->decimal('corners_avg', 4, 1)->nullable();
            $t->timestamps();
            $t->unique(['league_id', 'season_id']);
        });

        Schema::create('settings', function (Blueprint $t) {
            $t->string('key')->primary();
            $t->text('value')->nullable();
            $t->timestamps();
        });

        Schema::create('job_runs', function (Blueprint $t) {
            $t->id();
            $t->string('job', 40)->index();
            $t->timestamp('started_at');
            $t->timestamp('finished_at')->nullable();
            $t->string('status', 12)->default('running'); // running, ok, failed
            $t->text('message')->nullable();
        });

        Schema::table('users', function (Blueprint $t) {
            $t->string('role', 16)->default('editor')->after('email');
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('role'));
        foreach (['job_runs', 'settings', 'league_stats', 'team_stats', 'page_stats', 'page_picks', 'booking_codes', 'slip_legs', 'slips', 'prediction_edits', 'predictions', 'odds', 'fixtures', 'teams', 'seasons', 'leagues'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};

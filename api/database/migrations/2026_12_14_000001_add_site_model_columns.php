<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * BetGenuine's site model (App\Engine\BetGenuineSiteModel): the prices it worked from, kept from the
 * first prediction as BetGenuine keeps them; the chances it shows for the match; each tip's chance.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fixtures', function (Blueprint $t) {
            $t->json('model_odds')->nullable()->after('xg_away');
            $t->json('probs')->nullable()->after('model_odds');
        });
        Schema::table('predictions', function (Blueprint $t) {
            $t->decimal('probability', 5, 2)->nullable()->after('implied_prob');
        });
    }

    public function down(): void
    {
        Schema::table('fixtures', function (Blueprint $t) {
            $t->dropColumn(['model_odds', 'probs']);
        });
        Schema::table('predictions', function (Blueprint $t) {
            $t->dropColumn('probability');
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** League logos from FootyStats (league-season → image), shown in place of the text badge. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('leagues', function (Blueprint $t) {
            $t->string('image')->nullable()->after('league_slug');
        });
    }

    public function down(): void
    {
        Schema::table('leagues', function (Blueprint $t) {
            $t->dropColumn('image');
        });
    }
};

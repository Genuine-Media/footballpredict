<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Where a match's full-time score came from: "live" (API-Football at the final whistle,
 * graded straight away), "footystats" (FootyStats' result, which confirms it later) or
 * an admin decision (grading_status = decided).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fixtures', function (Blueprint $t) {
            $t->string('result_source', 12)->nullable()->after('ht_away');
        });
    }

    public function down(): void
    {
        Schema::table('fixtures', function (Blueprint $t) {
            $t->dropColumn('result_source');
        });
    }
};

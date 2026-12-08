<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The SEO article at the bottom of a page (homepage), set in the admin's SEO page. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('seo_pages', function (Blueprint $t) {
            $t->text('body')->nullable()->after('intro');
        });
    }

    public function down(): void
    {
        Schema::table('seo_pages', function (Blueprint $t) {
            $t->dropColumn('body');
        });
    }
};

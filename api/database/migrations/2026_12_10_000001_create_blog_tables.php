<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The blog (design: Blog): posts written in the admin, and daily reads for "Most read this week". */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('blog_posts', function (Blueprint $t) {
            $t->id();
            $t->string('title', 160);
            $t->string('slug', 170)->unique();
            $t->string('category', 12)->default('guides'); // guides, slips, africa, news
            $t->string('excerpt', 300)->nullable();
            $t->longText('body')->nullable();
            $t->string('cover', 20)->default('chances');
            $t->string('author', 80)->default('FootballPredict Desk');
            $t->boolean('is_featured')->default(false);
            $t->string('status', 12)->default('draft'); // draft, published
            $t->timestamp('published_at')->nullable();
            $t->string('updated_by')->nullable();
            $t->timestamps();
            $t->index(['status', 'published_at']);
        });
        Schema::create('blog_views', function (Blueprint $t) {
            $t->id();
            $t->foreignId('blog_post_id')->constrained()->cascadeOnDelete();
            $t->date('date');
            $t->unsignedInteger('views')->default(0);
            $t->unique(['blog_post_id', 'date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('blog_views');
        Schema::dropIfExists('blog_posts');
    }
};

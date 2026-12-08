<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/** A blog post (design: Blog). The body is plain text: blank lines between paragraphs, "## " for a heading, "- " for a list item. */
class BlogPost extends Model
{
    public const CATEGORIES = ['guides' => 'Guides', 'slips' => 'Slips & codes', 'africa' => 'African football', 'news' => 'News'];

    /** The cover pictures drawn by the site. */
    public const COVERS = [
        'chances' => '1X2 chances', 'stadium' => 'Stadium at night', 'slip' => 'Bet slip', 'dc' => 'Double chance (X2)',
        'convert' => 'Booking code convert', 'bars' => 'Bar chart (green)', 'trend' => 'Line chart', 'grade' => 'Graded tips',
        'goals' => 'Over 2.5 goals', 'gauge' => 'Gauge (18+)',
    ];

    protected $guarded = [];

    protected $casts = ['published_at' => 'datetime', 'is_featured' => 'boolean'];

    public function scopeLive(Builder $q): Builder
    {
        return $q->where('status', 'published')->whereNotNull('published_at')->where('published_at', '<=', now());
    }

    public static function uniqueSlug(string $title, ?int $except = null): string
    {
        $base = Str::slug(Str::limit($title, 150, '')) ?: 'post';
        $slug = $base;
        for ($i = 2; static::where('slug', $slug)->when($except, fn ($q) => $q->where('id', '!=', $except))->exists(); $i++) {
            $slug = $base.'-'.$i;
        }

        return $slug;
    }

    /** Minutes to read at about 200 words a minute. */
    public function readMin(): int
    {
        return max(1, (int) round(str_word_count(strip_tags((string) $this->body)) / 200));
    }

    public function card(): array
    {
        return [
            'slug' => $this->slug, 'path' => '/blog/'.$this->slug, 'title' => $this->title, 'excerpt' => $this->excerpt,
            'category' => $this->category, 'category_label' => self::CATEGORIES[$this->category] ?? $this->category,
            'cover' => $this->cover, 'author' => $this->author, 'featured' => $this->is_featured,
            'published_at' => $this->published_at?->toIso8601ZuluString(), 'read_min' => $this->readMin(),
        ];
    }
}

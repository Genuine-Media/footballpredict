<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Expert analysis written for a match (the homepage Top Match). Shown on the site once published. */
class MatchAnalysis extends Model
{
    public const FIELDS = [
        'headline' => 'Headline',
        'summary' => 'Short summary',
        'body' => 'Full expert analysis',
        'key_stats' => 'Key stats',
        'team_news' => 'Team news',
        'tactical' => 'Tactical view',
        'risk_note' => 'Risk note',
    ];

    protected $guarded = [];

    protected $casts = ['published_at' => 'datetime'];

    public function fixture(): BelongsTo
    {
        return $this->belongsTo(Fixture::class);
    }

    public function isPublished(): bool
    {
        return $this->status === 'published';
    }

    /** What the site shows. */
    public function toSite(): array
    {
        return [
            'analyst' => $this->analyst_name,
            'headline' => $this->headline,
            'summary' => $this->summary,
            'body' => $this->body,
            'key_stats' => $this->key_stats,
            'team_news' => $this->team_news,
            'tactical' => $this->tactical,
            'risk_note' => $this->risk_note,
            'published_at' => $this->published_at?->toIso8601ZuluString(),
        ];
    }
}

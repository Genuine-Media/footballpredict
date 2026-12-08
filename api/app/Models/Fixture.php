<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Fixture extends Model
{
    protected $guarded = [];

    protected $casts = ['kickoff_at' => 'datetime', 'live_updated_at' => 'datetime', 'model_odds' => 'array', 'probs' => 'array'];

    public function league(): BelongsTo
    {
        return $this->belongsTo(League::class);
    }

    public function season(): BelongsTo
    {
        return $this->belongsTo(Season::class);
    }

    public function home(): BelongsTo
    {
        return $this->belongsTo(Team::class, 'home_team_id');
    }

    public function away(): BelongsTo
    {
        return $this->belongsTo(Team::class, 'away_team_id');
    }

    public function odds(): HasMany
    {
        return $this->hasMany(Odd::class);
    }

    public function predictions(): HasMany
    {
        return $this->hasMany(Prediction::class);
    }

    public function path(): string
    {
        return '/'.$this->league->country_slug.'/'.$this->league->league_slug.'/'.$this->slug;
    }

    public function isFinished(): bool
    {
        return $this->status === 'finished' && $this->ft_home !== null;
    }

    public function isLive(): bool
    {
        return $this->status === 'live';
    }
}

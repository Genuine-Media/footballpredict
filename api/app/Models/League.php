<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class League extends Model
{
    protected $guarded = [];

    protected $casts = ['is_active' => 'boolean', 'is_featured' => 'boolean', 'has_previews' => 'boolean'];

    public function fixtures(): HasMany
    {
        return $this->hasMany(Fixture::class);
    }

    public function seasons(): HasMany
    {
        return $this->hasMany(Season::class);
    }

    public function currentSeason(): ?Season
    {
        return $this->seasons()->where('is_current', true)->first();
    }

    public function path(): string
    {
        return $this->page_path ?: '/'.$this->country_slug.'/'.$this->league_slug.'/predictions';
    }

    public function summary(): array
    {
        return [
            'code' => $this->code,
            'name' => $this->name,
            'long_name' => $this->long_name ?: $this->name,
            'country' => $this->country,
            'country_slug' => $this->country_slug,
            'league_slug' => $this->league_slug,
            'path' => $this->path(),
            'stats_path' => '/'.$this->country_slug.'/'.$this->league_slug.'/statistics',
            'featured' => $this->is_featured,
        ];
    }
}

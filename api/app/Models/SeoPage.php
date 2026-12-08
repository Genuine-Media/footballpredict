<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Custom title, description, heading and intro for one page of the site. Empty fields keep the site's own text. */
class SeoPage extends Model
{
    protected $guarded = [];

    public function isEmpty(): bool
    {
        return ! $this->title && ! $this->description && ! $this->h1 && ! $this->intro && ! $this->body;
    }

    public function toSite(): array
    {
        return array_filter([
            'title' => $this->title,
            'description' => $this->description,
            'h1' => $this->h1,
            'intro' => $this->intro,
            'body' => $this->body,
        ], fn ($v) => $v !== null && $v !== '');
    }
}

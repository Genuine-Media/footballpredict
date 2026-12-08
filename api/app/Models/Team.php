<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Team extends Model
{
    protected $guarded = [];

    public function summary(): array
    {
        return ['id' => $this->id, 'name' => $this->name, 'code' => $this->short_code, 'slug' => $this->slug, 'image' => $this->image];
    }
}

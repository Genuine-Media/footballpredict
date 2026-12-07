<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PageStat extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected $casts = ['hit_rate' => 'float', 'updated_at' => 'datetime'];
}

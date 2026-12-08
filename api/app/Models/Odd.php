<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Odd extends Model
{
    protected $table = 'odds';

    public $timestamps = false;

    protected $guarded = [];

    protected $casts = ['odds' => 'float', 'opening_odds' => 'float', 'fetched_at' => 'datetime'];
}

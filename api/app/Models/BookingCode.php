<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BookingCode extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected $casts = ['added_at' => 'datetime'];
}

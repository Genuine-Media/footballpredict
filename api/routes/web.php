<?php

use Illuminate\Support\Facades\Route;

Route::get('/', fn () => response()->json(['service' => 'footballpredict-api', 'docs' => 'See README.md']));

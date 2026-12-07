<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminActivity;
use Illuminate\Http\Request;

class ActivityController extends Controller
{
    public function __invoke(Request $r)
    {
        return view('admin.activity', ['rows' => AdminActivity::latest('created_at')->paginate(50)]);
    }
}

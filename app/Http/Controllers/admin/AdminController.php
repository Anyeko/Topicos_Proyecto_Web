<?php

namespace App\Http\Controllers\admin;

use App\Http\Controllers\Controller;
use App\Models\Brand;
use App\Models\Schedule;
use App\Models\User;
use App\Models\Vehicle;

class AdminController extends Controller
{
    public function index()
    {
        return view('admin.index', [
            'vehicles' => Vehicle::count(),
            'available' => Vehicle::where('status', Vehicle::STATUS_AVAILABLE)->count(),
            'personnel' => User::whereNotNull('usertype_id')->count(),
            'brands' => Brand::count(),
            'schedules' => Schedule::count(),
        ]);
    }
}

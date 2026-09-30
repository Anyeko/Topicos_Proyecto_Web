<?php

namespace App\Http\Controllers\admin;

use App\Http\Controllers\Controller;
use App\Models\Attendance;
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
            'personnel' => User::personnel()->count(),
            'presentToday' => Attendance::whereDate('date', now())->count(),
            'brands' => Brand::count(),
            'schedules' => Schedule::count(),
        ]);
    }
}

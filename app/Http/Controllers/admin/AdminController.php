<?php

namespace App\Http\Controllers\admin;

use App\Http\Controllers\Controller;
use App\Support\HomeSummary;

class AdminController extends Controller
{
    /** El inicio: cómo va el día de un vistazo, lo que necesita atención y el buscador de módulos (ver {@see HomeSummary}). */
    public function index()
    {
        return view('admin.index', ['home' => HomeSummary::for(auth()->user())->toArray()]);
    }
}

<?php

namespace App\Http\Controllers\v1\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

class ManageProviderController extends Controller
{
    //
    public function index()
    {

        return view('dashboard.providers.index');

    }
}

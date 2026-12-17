<?php

namespace App\Http\Controllers;

/** Public marketing page. Visitors sign in with Google or email from here. */
class LandingController extends Controller
{
    public function index()
    {
        return view('landing');
    }
}
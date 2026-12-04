<?php

namespace App\Http\Controllers;

/** Admin pages ask for a fresh Clerk sign-in every 15 minutes (see ClerkAuthController). */
class ConfirmPasswordController extends Controller
{
    public function show()
    {
        return view('auth.confirm-password');
    }
}

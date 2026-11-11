<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\LoginRequest;
use App\Services\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AuthController extends Controller
{
    public function form()
    {
        return view('admin.login');
    }

    public function login(LoginRequest $r)
    {
        if (! Auth::attempt([...$r->validated(), 'is_admin' => true])) {
            Audit::record('login.failed');

            return back()->withErrors(['email' => 'Invalid credentials.']);
        }
        $r->session()->regenerate();
        Audit::record('login.succeeded');

        return redirect()->intended('/');
    }

    public function logout(Request $r)
    {
        Audit::record('logout');
        Auth::logout();
        $r->session()->invalidate();
        $r->session()->regenerateToken();

        return redirect('/login');
    }
}

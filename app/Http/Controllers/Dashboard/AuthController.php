<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Http\Requests\Dashboard\Auth\LoginRequest;
use Illuminate\Support\Facades\Auth;
use Mcamara\LaravelLocalization\Facades\LaravelLocalization;

class AuthController extends Controller
{
    public function login()
    {
        return view('dashboard.pages.auth.login');
    }

    public function loginAction(LoginRequest $loginRequest)
    {
        if (Auth::attempt($loginRequest->validated()))
        {
            $this->flash(__('Welcome Home!'));
            return redirect()->route('Admin.home');
        }
        $this->flash(__('Invalid credentials!'), 'error');
        return redirect()->back();
    }

    public function logout()
    {
        Auth::logout();
        return redirect(LaravelLocalization::localizeUrl('/admin/login'));
    }
}

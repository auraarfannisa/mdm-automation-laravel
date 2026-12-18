<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    // LOGIN ADMIN
    public function loginAdmin(Request $request)
    {
        return $this->authenticate($request, 'Admin');
    }

    // LOGIN USER
    public function loginUser(Request $request)
    {
        return $this->authenticate($request, 'User');
    }

    // PROSES LOGIN BERDASARKAN ROLE
    private function authenticate(Request $request, string $role)
    {
        $credentials = $request->validate([
            'username' => ['required', 'string'],
            'password' => ['required', 'string'],
        ]);

        $user = User::where('username', $credentials['username'])->first();

        if (
            !$user ||
            !Hash::check($credentials['password'], $user->password) ||
            $user->role !== $role
        ) {
            return back()
                ->withErrors([
                    'username' => 'Username, password, atau jenis akun tidak sesuai.',
                ])
                ->onlyInput('username');
        }

        Auth::login($user);

        $request->session()->regenerate();

        return redirect()->intended('/');
    }

    // LOGOUT
    public function logout(Request $request)
    {
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/login');
    }
}

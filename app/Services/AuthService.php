<?php

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

class AuthService
{
    public function login(Request $request): void
    {
        $email = (string) $request->input('email');
        $password = (string) $request->input('password');
        $remember = (bool) $request->boolean('remember');

        if ($email === '' || $password === '') {
            throw ValidationException::withMessages([
                'email' => 'Введите email и пароль.',
            ]);
        }

        $key = 'login:'.sha1($request->ip().'|'.$email);
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages([
                'email' => 'Слишком много попыток. Попробуйте позже.',
            ]);
        }

        if (!Auth::attempt(['email' => $email, 'password' => $password], $remember)) {
            RateLimiter::hit($key, 60);
            throw ValidationException::withMessages([
                'email' => 'Неверные учетные данные.',
            ]);
        }

        $request->session()->regenerate();
        RateLimiter::clear($key);
    }

    public function logout(Request $request): void
    {
        Auth::guard()->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
    }
}

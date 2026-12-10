<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class SessionController extends Controller
{
    public function create(): View
    {
        return view('login', ['configured' => config('tracker.password_hash') !== '']);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(['password' => ['required', 'string', 'max:1024']]);
        $key = 'tracker-login:'.$request->ip();

        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages([
                'password' => 'Too many attempts. Try again in '.RateLimiter::availableIn($key).' seconds.',
            ]);
        }

        $hash = config('tracker.password_hash');
        if (! is_string($hash) || $hash === '') {
            throw ValidationException::withMessages(['password' => 'Login is not configured. Run php artisan tracker:password on the server.']);
        }

        if (! Hash::check($data['password'], $hash)) {
            RateLimiter::hit($key, 60);
            throw ValidationException::withMessages(['password' => 'Incorrect password.']);
        }

        RateLimiter::clear($key);
        $request->session()->regenerate();
        $request->session()->put('tracker_auth', hash('sha256', $hash));

        return redirect()->route('tasks.index');
    }

    public function destroy(Request $request): RedirectResponse
    {
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}

<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUnlocked
{
    public function handle(Request $request, Closure $next): Response
    {
        $hash = config('tracker.password_hash');

        if (! is_string($hash) || $hash === '' ||
            ! hash_equals(hash('sha256', $hash), (string) $request->session()->get('tracker_auth', ''))) {
            $request->session()->forget('tracker_auth');

            return redirect()->route('login');
        }

        return $next($request);
    }
}

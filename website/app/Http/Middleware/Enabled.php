<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class Enabled
{
    public function handle(Request $r, Closure $next)
    {
        if (! $r->user()->enabled) {
            Auth::logout();
            $r->session()->invalidate();
            $r->session()->regenerateToken();

            return $r->expectsJson() ? response()->json(['message' => 'Akun dinonaktifkan.'], 401) : redirect('/login')->withErrors(['email' => 'Akun dinonaktifkan. Hubungi admin.']);
        }

        return $next($r);
    }
}

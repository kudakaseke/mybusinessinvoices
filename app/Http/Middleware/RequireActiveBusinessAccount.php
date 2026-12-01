<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class RequireActiveBusinessAccount
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->routeIs('super-admin.*', 'logout') && $request->user('web')?->suspended_at !== null) {
            Auth::guard('web')->logout();
            $request->session()->forget('password_hash_web');
            $request->session()->regenerate(true);
            abort(403, 'This business account is suspended.');
        }

        return $next($request);
    }
}

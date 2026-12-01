<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

class RequireSuperAdmin
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $guard = Auth::guard('super-admin');
        $admin = $guard->user();
        Gate::forUser($admin)->authorize('access-super-admin');

        $session = $request->session();
        if (! hash_equals($guard->hashPasswordForCookie($admin->getAuthPassword()), $session->get('password_hash_super-admin', ''))) {
            $guard->logoutCurrentDevice();
            $session->forget('password_hash_super-admin');
            abort(403);
        }

        return $next($request);
    }
}

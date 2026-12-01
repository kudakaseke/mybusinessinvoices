<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\SuperAdmin;
use App\Notifications\ConfirmSuperAdminLogin;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

class SuperAdminSessionController extends Controller
{
    public function show(): View
    {
        return view('auth.super-admin-login');
    }

    public function authenticate(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string', 'max:72'],
        ]);
        $admin = SuperAdmin::where('email', SuperAdmin::EMAIL)->first();
        if (! $admin
            || strlen($credentials['password']) > 72
            || ! Hash::check($credentials['password'], $admin->password)
            || Str::lower($credentials['email']) !== $admin->email) {
            return to_route('super-admin.login')->withErrors(['email' => __('auth.failed')]);
        }

        $sendKey = 'super-admin:confirmation-mail:'.$admin->id;
        if (RateLimiter::hit($sendKey, 60) > 3) {
            return to_route('super-admin.login')->withErrors(['email' => 'Please wait a minute before requesting another sign-in code.']);
        }

        $session = $request->session();
        Auth::guard('super-admin')->logoutCurrentDevice();
        $session->forget('password_hash_super-admin');
        $session->regenerate(true);

        $code = sprintf('%06d', random_int(0, 999999));
        $sessionHash = hash('sha256', $session->getId());
        $codeHash = $this->confirmationCodeHash($code, $sessionHash);
        $updated = SuperAdmin::whereKey($admin->id)->where('password', $admin->password)->update([
            'login_token_hash' => $codeHash,
            'login_session_hash' => $sessionHash,
            'login_expires_at' => now()->addMinutes(SuperAdmin::CONFIRMATION_MINUTES),
        ]);
        if ($updated !== 1) {
            return to_route('super-admin.login')->withErrors(['email' => 'Your sign-in could not be started. Please try again.']);
        }

        try {
            $admin->notify(new ConfirmSuperAdminLogin($code));
        } catch (TransportExceptionInterface) {
            SuperAdmin::whereKey($admin->id)->where('login_token_hash', $codeHash)->update([
                'login_token_hash' => null,
                'login_session_hash' => null,
                'login_expires_at' => null,
            ]);
            Log::warning('Super admin confirmation email failed.', ['super_admin_id' => $admin->id]);

            return to_route('super-admin.login')->withErrors(['email' => 'The sign-in email could not be sent. Please try again.']);
        }

        return to_route('super-admin.confirmation');
    }

    public function showConfirmation(Request $request): View|RedirectResponse
    {
        if (! $this->pendingChallenge($request)->exists()) {
            return to_route('super-admin.login')->withErrors(['email' => 'Start a new sign-in to receive a confirmation code.']);
        }

        return view('auth.super-admin-confirm');
    }

    public function confirm(Request $request): RedirectResponse
    {
        $challenge = $this->pendingChallenge($request);
        $admin = (clone $challenge)->first();
        if (! $admin) {
            return to_route('super-admin.login')->withErrors(['email' => 'Start a new sign-in to receive a confirmation code.']);
        }

        $code = $request->input('code');
        if (! is_string($code) || ! preg_match('/\A[0-9]{6}\z/', $code)) {
            return to_route('super-admin.confirmation')->withErrors(['code' => 'Enter the six-digit code.']);
        }

        $attemptKey = 'super-admin:confirmation-attempts:'.$admin->login_token_hash;
        if (RateLimiter::hit($attemptKey, SuperAdmin::CONFIRMATION_MINUTES * 60) > 5) {
            return to_route('super-admin.login')->withErrors(['email' => 'Too many attempts. Sign in again to request a new code.']);
        }

        if (! hash_equals($admin->login_token_hash, $this->confirmationCodeHash($code, $admin->login_session_hash))) {
            return to_route('super-admin.confirmation')->withErrors(['code' => 'That code is incorrect. Try again.']);
        }

        $consumed = $challenge->whereKey($admin->id)
            ->where('password', $admin->password)
            ->where('login_token_hash', $admin->login_token_hash)
            ->update([
                'login_token_hash' => null,
                'login_session_hash' => null,
                'login_expires_at' => null,
            ]);
        if ($consumed !== 1) {
            return to_route('super-admin.login')->withErrors(['email' => 'Start a new sign-in to receive a confirmation code.']);
        }

        Auth::guard('super-admin')->login($admin);
        Log::notice('Super admin signed in.', ['super_admin_id' => $admin->id, 'ip' => $request->ip()]);

        return to_route('super-admin.panel')->withHeaders(['Cache-Control' => 'private, no-store']);
    }

    public function destroy(Request $request): RedirectResponse
    {
        $guard = Auth::guard('super-admin');
        $adminId = $guard->id();
        $guard->logoutCurrentDevice();
        $request->session()->forget('password_hash_super-admin');
        $request->session()->regenerate(true);
        Log::notice('Super admin signed out.', ['super_admin_id' => $adminId, 'ip' => $request->ip()]);

        return to_route('super-admin.login');
    }

    /** @return Builder<SuperAdmin> */
    private function pendingChallenge(Request $request): Builder
    {
        return SuperAdmin::where('email', SuperAdmin::EMAIL)
            ->whereNotNull('login_token_hash')
            ->where('login_session_hash', hash('sha256', $request->session()->getId()))
            ->where('login_expires_at', '>', now());
    }

    private function confirmationCodeHash(string $code, string $sessionHash): string
    {
        return hash_hmac('sha256', 'super-admin-sign-in:'.$sessionHash.':'.$code, config('app.key'));
    }
}

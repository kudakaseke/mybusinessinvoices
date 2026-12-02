<?php

use App\Models\SuperAdmin;
use App\Models\User;
use App\Notifications\ConfirmSuperAdminLogin;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Symfony\Component\Mailer\Exception\TransportException;

function superAdminSessionCookie(TestResponse $response): string
{
    return $response->getCookie(config('session.cookie'))->getValue();
}

test('the admin confirmation uses the configured inbox and keeps the existing sign-in email', function (?string $inbox, string $recipient) {
    config(['auth.super_admin_confirmation_email' => $inbox, 'mail.default' => 'array']);
    SuperAdmin::factory()->create(['password' => 'A long test password']);

    $this->post(route('super-admin.authenticate'), ['email' => SuperAdmin::EMAIL, 'password' => 'A long test password'])
        ->assertRedirect(route('super-admin.confirmation'));

    $message = Mail::getSymfonyTransport()->messages()->sole();
    expect($message->getEnvelope()->getRecipients())->toHaveCount(1);
    expect($message->getEnvelope()->getRecipients()[0]->getAddress())->toBe($recipient);
    $this->assertGuest('super-admin');
})->with([
    'configured inbox' => ['admin-inbox@example.com', 'admin-inbox@example.com'],
    'default inbox' => [null, SuperAdmin::EMAIL],
]);

test('the super admin sign-in page is public and the panel denies guests and business accounts', function () {
    $this->get('/laravel/access-admin/')
        ->assertOk()
        ->assertSee('Super admin sign-in');
    $this->get(route('super-admin.panel'))->assertForbidden();

    $businessOwner = User::factory()->create(['email' => SuperAdmin::EMAIL]);
    $this->actingAs($businessOwner);
    $this->get(route('super-admin.panel'))->assertForbidden();
    $this->post(route('super-admin.logout'))->assertForbidden();
    $this->assertAuthenticatedAs($businessOwner, 'web');
});

test('an ordinary account with the admin email cannot request a confirmation', function () {
    Notification::fake();
    User::factory()->create(['email' => SuperAdmin::EMAIL]);

    $this->post(route('super-admin.authenticate'), ['email' => SuperAdmin::EMAIL, 'password' => 'password'])
        ->assertRedirect(route('super-admin.login'))
        ->assertSessionHasErrors('email');

    Notification::assertNothingSent();
    $this->assertGuest('super-admin');
});

test('invalid credentials do not send mail and repeated attempts are throttled', function () {
    Notification::fake();
    SuperAdmin::factory()->create();
    $credentials = ['email' => SuperAdmin::EMAIL, 'password' => 'Incorrect password'];

    foreach (range(1, 5) as $attempt) {
        $this->post(route('super-admin.authenticate'), $credentials)
            ->assertRedirect(route('super-admin.login'))
            ->assertSessionHasErrors('email')
            ->assertSessionMissing('_old_input.password');
    }
    $this->post(route('super-admin.authenticate'), $credentials)->assertTooManyRequests();

    Notification::assertNothingSent();
    $this->assertGuest('super-admin');
});

test('the emailed code signs in once in the requesting browser and each login requires confirmation', function () {
    Notification::fake();
    $password = 'A long test password';
    $admin = SuperAdmin::factory()->create(['password' => $password]);
    $credentials = ['email' => Str::upper(SuperAdmin::EMAIL), 'password' => $password];
    $cookieName = config('session.cookie');

    $login = $this->post(route('super-admin.authenticate'), $credentials)
        ->assertRedirect(route('super-admin.confirmation'));
    $pendingCookie = superAdminSessionCookie($login);
    $this->assertGuest('super-admin');
    $this->withCookie($cookieName, $pendingCookie)->get(route('super-admin.panel'))->assertForbidden();

    $notification = Notification::sent($admin, ConfirmSuperAdminLogin::class)->sole();
    $code = $notification->code;
    $email = $notification->toMail($admin);
    expect($code)->toMatch('/^[0-9]{6}$/')
        ->and($email->introLines)->toContain($code)
        ->and($email->actionUrl)->toBeNull();
    $this->get(route('super-admin.confirmation'))->assertOk()
        ->assertSee('Confirmation code')
        ->assertSee('autocomplete="one-time-code"', false);

    $this->post(route('super-admin.confirm'), ['code' => 'invalid'])
        ->assertRedirect(route('super-admin.confirmation'))
        ->assertSessionHasErrors('code')
        ->assertSessionMissing('_old_input.code');
    $this->withCookie($cookieName, Str::random(40))->post(route('super-admin.confirm'), ['code' => $code])
        ->assertRedirect(route('super-admin.login'));
    $this->assertGuest('super-admin');

    $confirmed = $this->withCookie($cookieName, $pendingCookie)->post(route('super-admin.confirm'), ['code' => $code])
        ->assertRedirect(route('super-admin.panel'));
    $adminCookie = superAdminSessionCookie($confirmed);
    expect($adminCookie)->not->toBe($pendingCookie);
    $this->assertAuthenticatedAs($admin, 'super-admin')->assertGuest('web');

    Auth::forgetGuards();
    $this->withCookie($cookieName, $adminCookie)->get(route('super-admin.panel'))
        ->assertOk()
        ->assertSee('Super admin overview');

    $logout = $this->post(route('super-admin.logout'))->assertRedirect(route('super-admin.login'));
    $this->assertGuest('super-admin');
    $this->withCookie($cookieName, superAdminSessionCookie($logout))->get(route('super-admin.panel'))->assertForbidden();
    $this->withCookie($cookieName, $pendingCookie)->post(route('super-admin.confirm'), ['code' => $code])
        ->assertRedirect(route('super-admin.login'));

    $this->post(route('super-admin.authenticate'), $credentials)->assertRedirect(route('super-admin.confirmation'));
    $this->assertGuest('super-admin');
    Notification::assertSentToTimes($admin, ConfirmSuperAdminLogin::class, 2);
});

test('confirmation codes expire after ten minutes', function () {
    Notification::fake();
    $password = 'A long test password';
    $admin = SuperAdmin::factory()->create(['password' => $password]);
    $login = $this->post(route('super-admin.authenticate'), ['email' => $admin->email, 'password' => $password]);
    $code = Notification::sent($admin, ConfirmSuperAdminLogin::class)->sole()->code;

    $this->travel(11)->minutes();
    $this->withCookie(config('session.cookie'), superAdminSessionCookie($login))
        ->post(route('super-admin.confirm'), ['code' => $code])->assertRedirect(route('super-admin.login'));
    $this->assertGuest('super-admin');
});

test('a confirmation code cannot be used after five incorrect attempts', function () {
    Notification::fake();
    $password = 'A long test password';
    $admin = SuperAdmin::factory()->create(['password' => $password]);
    $login = $this->post(route('super-admin.authenticate'), ['email' => $admin->email, 'password' => $password]);
    $code = Notification::sent($admin, ConfirmSuperAdminLogin::class)->sole()->code;
    $incorrectCode = $code === '000000' ? '111111' : '000000';
    $this->withCookie(config('session.cookie'), superAdminSessionCookie($login));

    foreach (range(1, 5) as $attempt) {
        $this->post(route('super-admin.confirm'), ['code' => $incorrectCode])
            ->assertRedirect(route('super-admin.confirmation'))
            ->assertSessionHasErrors('code');
    }

    $this->post(route('super-admin.confirm'), ['code' => $code])
        ->assertRedirect(route('super-admin.login'))
        ->assertSessionHasErrors(['email' => 'Too many attempts. Sign in again to request a new code.']);
    $this->assertGuest('super-admin');
});

test('a mail delivery failure leaves the admin unauthenticated and allows a new sign-in attempt', function () {
    $password = 'A long test password';
    $admin = SuperAdmin::factory()->create(['password' => $password]);
    $credentials = ['email' => $admin->email, 'password' => $password];
    Notification::shouldReceive('send')->once()->andThrow(new TransportException('SMTP unavailable'));

    $this->post(route('super-admin.authenticate'), $credentials)
        ->assertRedirect(route('super-admin.login'))
        ->assertSessionHasErrors('email');
    $this->assertGuest('super-admin');

    Notification::fake();
    $this->post(route('super-admin.authenticate'), $credentials)->assertRedirect(route('super-admin.confirmation'));
    Notification::assertSentTo($admin, ConfirmSuperAdminLogin::class);
});

test('setting the password creates the admin and rotation invalidates active sessions and pending codes', function () {
    Notification::fake();
    $password = 'A long test password';
    $this->artisan('super-admin:set-password')
        ->expectsQuestion('New password for '.SuperAdmin::EMAIL, $password)
        ->expectsQuestion('Confirm the new password', $password)
        ->assertSuccessful();

    $admin = SuperAdmin::sole();
    expect($admin->email)->toBe('codedevsolutions2026@gmail.com')
        ->and(Hash::check($password, $admin->password))->toBeTrue();

    $credentials = ['email' => $admin->email, 'password' => $password];
    $cookieName = config('session.cookie');
    $login = $this->post(route('super-admin.authenticate'), $credentials);
    $code = Notification::sent($admin, ConfirmSuperAdminLogin::class)->sole()->code;
    $confirmed = $this->withCookie($cookieName, superAdminSessionCookie($login))->post(route('super-admin.confirm'), ['code' => $code])
        ->assertRedirect(route('super-admin.panel'));

    $pending = $this->withCookie($cookieName, Str::random(40))->post(route('super-admin.authenticate'), $credentials);
    $pendingCode = Notification::sent($admin, ConfirmSuperAdminLogin::class)->last()->code;

    $newPassword = 'A different long password';
    $this->artisan('super-admin:set-password')
        ->expectsQuestion('New password for '.SuperAdmin::EMAIL, $newPassword)
        ->expectsQuestion('Confirm the new password', $newPassword)
        ->assertSuccessful();
    expect(Hash::check($newPassword, $admin->fresh()->password))->toBeTrue();

    Auth::forgetGuards();
    $this->withCookie($cookieName, superAdminSessionCookie($confirmed))->get(route('super-admin.panel'))->assertForbidden();
    $this->withCookie($cookieName, superAdminSessionCookie($pending))->post(route('super-admin.confirm'), ['code' => $pendingCode])
        ->assertRedirect(route('super-admin.login'));
});

test('password setup rejects mismatched input and cannot run noninteractively', function () {
    $this->artisan('super-admin:set-password')
        ->expectsQuestion('New password for '.SuperAdmin::EMAIL, 'A long test password')
        ->expectsQuestion('Confirm the new password', 'A different password')
        ->assertFailed();
    $this->artisan('super-admin:set-password', ['--no-interaction' => true])->assertFailed();

    $this->assertDatabaseEmpty('super_admins');
});

<?php

use App\Http\Controllers\Auth\SuperAdminSessionController;
use App\Http\Controllers\Auth\VerifyEmailController;
use App\Http\Controllers\SuperAdminAuditController;
use App\Http\Controllers\SuperAdminBillingController;
use App\Http\Controllers\SuperAdminBusinessController;
use App\Http\Controllers\SuperAdminDashboardController;
use App\Http\Controllers\SuperAdminHealthController;
use App\Http\Middleware\RequireSuperAdmin;
use App\Livewire\Actions\Logout;
use Illuminate\Support\Facades\Route;
use Livewire\Volt\Volt;

Route::middleware('guest')->group(function () {
    Volt::route('login', 'auth.login')
        ->name('login');

    Volt::route('register', 'auth.register')
        ->name('register');

    Volt::route('forgot-password', 'auth.forgot-password')
        ->name('password.request');

    Volt::route('reset-password/{token}', 'auth.reset-password')
        ->name('password.reset');

});

Volt::route('verify-email', 'auth.verify-email')
    ->name('verification.notice');

Route::middleware('auth')->group(function () {
    Route::get('verify-email/{id}/{hash}', VerifyEmailController::class)
        ->middleware(['signed', 'throttle:6,1'])
        ->name('verification.verify');

    Volt::route('confirm-password', 'auth.confirm-password')
        ->name('password.confirm');
});

Route::post('logout', Logout::class)
    ->name('logout');

Route::prefix('laravel/access-admin')->name('super-admin.')->controller(SuperAdminSessionController::class)->group(function () {
    Route::get('/', 'show')->middleware('cache.headers:private;no_store')->name('login');
    Route::post('/', 'authenticate')->middleware('throttle:super-admin-login')->name('authenticate');
    Route::get('confirm', 'showConfirmation')->middleware('cache.headers:private;no_store')->name('confirmation');
    Route::post('confirm', 'confirm')->middleware('throttle:6,1')->name('confirm');
});

Route::prefix('super-admin')->name('super-admin.')->middleware([RequireSuperAdmin::class, 'cache.headers:private;no_store'])->group(function () {
    Route::get('/', SuperAdminDashboardController::class)->name('panel');
    Route::get('activity/{measure}', [SuperAdminDashboardController::class, 'activity'])
        ->whereIn('measure', ['invoices', 'quotations', 'receipts', 'payments'])->name('activity');
    Route::get('businesses', [SuperAdminBusinessController::class, 'index'])->name('businesses.index');
    Route::get('businesses/{business}', [SuperAdminBusinessController::class, 'show'])->whereNumber('business')->name('businesses.show');
    Route::patch('businesses/{business}', [SuperAdminBusinessController::class, 'update'])->whereNumber('business')->name('businesses.update');
    Route::post('businesses/{business}/lifetime', [SuperAdminBusinessController::class, 'grantLifetime'])->whereNumber('business')->name('businesses.lifetime');
    Route::get('billing', SuperAdminBillingController::class)->name('billing.index');
    Route::get('system-health', [SuperAdminHealthController::class, 'index'])->name('health.index');
    Route::post('system-health/{failure}/retry', [SuperAdminHealthController::class, 'retry'])->whereNumber('failure')->name('health.retry');
    Route::post('system-health/{failure}/resolve', [SuperAdminHealthController::class, 'resolve'])->whereNumber('failure')->name('health.resolve');
    Route::get('audit-logs', SuperAdminAuditController::class)->name('audit.index');
    Route::post('logout', [SuperAdminSessionController::class, 'destroy'])->name('logout');
});

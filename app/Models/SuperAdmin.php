<?php

namespace App\Models;

use App\Notifications\ConfirmSuperAdminLogin;
use Database\Factories\SuperAdminFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Notifications\Notification;

class SuperAdmin extends Authenticatable
{
    /** @use HasFactory<SuperAdminFactory> */
    use HasFactory, Notifiable;

    public const EMAIL = 'codedevsolutions2026@gmail.com';

    public const CONFIRMATION_MINUTES = 10;

    protected $fillable = ['email', 'password'];

    protected $hidden = ['password', 'login_token_hash', 'login_session_hash'];

    public function routeNotificationForMail(?Notification $notification = null): string
    {
        $recipient = config('auth.super_admin_confirmation_email');

        if ($notification instanceof ConfirmSuperAdminLogin && is_string($recipient) && filter_var($recipient, FILTER_VALIDATE_EMAIL)) {
            return $recipient;
        }

        return $this->email;
    }

    protected function casts(): array
    {
        return ['password' => 'hashed', 'login_expires_at' => 'datetime'];
    }
}

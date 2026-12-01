<?php

namespace App\Models;

use Database\Factories\SuperAdminFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class SuperAdmin extends Authenticatable
{
    /** @use HasFactory<SuperAdminFactory> */
    use HasFactory, Notifiable;

    public const EMAIL = 'codedevsolutions2026@gmail.com';

    public const CONFIRMATION_MINUTES = 10;

    protected $fillable = ['email', 'password'];

    protected $hidden = ['password', 'login_token_hash', 'login_session_hash'];

    protected function casts(): array
    {
        return ['password' => 'hashed', 'login_expires_at' => 'datetime'];
    }
}

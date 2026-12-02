<?php

namespace App\Models;

use App\Currencies;
use App\EmailVerificationCodes;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected $attributes = ['quotations_enabled' => true];

    /** @return list<string> */
    public function preferredCurrencies(): array
    {
        $currencies = array_values(array_diff($this->default_currencies ?? [], [Currencies::LEGACY_ZWL]));

        return $currencies ?: Currencies::DEFAULTS;
    }

    public function baseCurrency(): string
    {
        if ($this->base_currency === Currencies::LEGACY_ZWL) {
            return $this->target_currency === 'USD' ? 'ZWG' : 'USD';
        }

        return $this->base_currency ?? 'USD';
    }

    public function targetCurrency(): string
    {
        if ($this->target_currency === Currencies::LEGACY_ZWL) {
            return $this->baseCurrency() === 'ZWG' ? 'USD' : 'ZWG';
        }

        return $this->target_currency ?? 'ZWG';
    }

    public function exchangeRateForCurrencyPair(): ?string
    {
        return in_array(Currencies::LEGACY_ZWL, [$this->base_currency, $this->target_currency], true)
            ? null
            : $this->exchange_rate;
    }

    /** @return list<string> */
    public function currencyChoices(): array
    {
        return array_values(array_unique([$this->baseCurrency(), $this->targetCurrency(), ...$this->preferredCurrencies()]));
    }

    /** @return array<string, array<string, string>> */
    public static function featureGroups(): array
    {
        return [
            'Main' => ['analytics' => 'Analytics', 'reports' => 'Reports', 'calendar' => 'Calendar'],
            'Finance' => ['saved_drafts' => 'Saved drafts', 'quotations' => 'Quotations', 'statements' => 'Statements', 'credit_notes' => 'Credit notes'],
            'Manage' => ['products' => 'Products', 'clients' => 'Clients'],
        ];
    }

    public function showsFeature(string $feature): bool
    {
        return $feature === 'quotations' ? $this->quotations_enabled : (bool) ($this->feature_preferences[$feature] ?? true);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function quotations(): HasMany
    {
        return $this->hasMany(Quotation::class);
    }

    public function activityLogs(): HasMany
    {
        return $this->hasMany(ActivityLog::class);
    }

    public function planName(): string
    {
        return $this->lifetime_access_granted_at === null ? 'Free' : 'Lifetime';
    }

    public function accountStatus(): string
    {
        return match (true) {
            $this->suspended_at !== null => 'Suspended',
            $this->email_verified_at === null => 'Email pending',
            $this->business_profile_completed_at === null => 'Setup pending',
            default => 'Active',
        };
    }

    protected static function booted(): void
    {
        static::deleting(function (User $user): void {
            if (! Storage::disk('local')->deleteDirectory('receipts/'.$user->id)) {
                throw new \RuntimeException('Unable to remove account receipts.');
            }
            if (! Storage::disk('local')->deleteDirectory('business-logos/'.$user->id)) {
                throw new \RuntimeException('Unable to remove account logo.');
            }
            Password::deleteToken($user);
            $user->revokeSessions();
            Cache::forget('email-verification:'.$user->id);
            RateLimiter::clear('email-verification:'.$user->id.':send');
            RateLimiter::clear('email-verification:'.$user->id.':attempts');
        });
    }

    public function revokeSessions(?string $except = null): void
    {
        if (config('session.driver') === 'database') {
            DB::connection(config('session.connection'))->table(config('session.table', 'sessions'))
                ->where('user_id', $this->id)
                ->when($except !== null, fn ($query) => $query->where('id', '!=', $except))->delete();
        }
    }

    public function sendEmailVerificationNotification(): void
    {
        app(EmailVerificationCodes::class)->send($this);
    }

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'business_name', 'business_address', 'business_email', 'business_phone', 'business_logo_path',
        'whatsapp_number', 'website', 'default_currencies', 'base_currency',
        'target_currency', 'exchange_rate', 'usd_to_zwg_rate', 'default_tax_rate',
        'business_profile_completed_at', 'payment_reminders_enabled', 'quotations_enabled', 'feature_preferences',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'suspended_at' => 'datetime',
            'lifetime_access_granted_at' => 'datetime',
            'payment_reminders_enabled' => 'boolean',
            'quotations_enabled' => 'boolean',
            'feature_preferences' => 'array',
            'password' => 'hashed',
            'default_currencies' => 'array',
            'business_profile_completed_at' => 'datetime',
            'exchange_rate' => 'decimal:6',
            'default_tax_rate' => 'decimal:2',
        ];
    }

    /**
     * Get the user's initials
     */
    public function initials(): string
    {
        return Str::of($this->name)
            ->explode(' ')
            ->map(fn (string $name) => Str::of($name)->substr(0, 1))
            ->implode('');
    }
}

<?php

namespace App\Models;

use Database\Factories\AdminAuditLogFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AdminAuditLog extends Model
{
    /** @use HasFactory<AdminAuditLogFactory> */
    use HasFactory;

    public const ACTIONS = [
        'business.suspended' => 'Account suspended',
        'business.reactivated' => 'Account reactivated',
        'business.lifetime_granted' => 'Lifetime access granted',
        'failure.retried' => 'PDF retry',
        'failure.resolved' => 'Failure resolved',
    ];

    protected $fillable = ['super_admin_id', 'actor_email', 'business_id', 'action', 'reason', 'changes'];

    /** @param array<string, mixed> $changes */
    public static function record(SuperAdmin $admin, string $action, ?int $businessId, string $reason, array $changes): void
    {
        static::create([
            'super_admin_id' => $admin->id,
            'actor_email' => $admin->email,
            'business_id' => $businessId,
            'action' => $action,
            'reason' => $reason,
            'changes' => $changes,
        ]);
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(User::class, 'business_id');
    }

    protected function casts(): array
    {
        return ['changes' => 'array'];
    }
}

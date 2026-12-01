<?php

namespace Database\Factories;

use App\Models\AdminAuditLog;
use App\Models\SuperAdmin;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AdminAuditLog>
 */
class AdminAuditLogFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'super_admin_id' => SuperAdmin::factory(),
            'actor_email' => SuperAdmin::EMAIL,
            'business_id' => User::factory(),
            'action' => 'business.suspended',
            'reason' => fake()->sentence(),
            'changes' => ['status' => ['before' => 'Active', 'after' => 'Suspended']],
        ];
    }
}

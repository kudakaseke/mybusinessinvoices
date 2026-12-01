<?php

namespace Database\Factories;

use App\Models\PlatformFailure;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PlatformFailure>
 */
class PlatformFailureFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'business_id' => User::factory(),
            'channel' => 'pdf',
            'subject' => 'invoice',
            'subject_id' => null,
            'error_type' => 'RuntimeException',
        ];
    }
}

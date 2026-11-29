<?php

namespace Database\Factories;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AuditLog>
 */
class AuditLogFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'request_id' => fake()->uuid(),
            'actor_id' => User::factory(),
            'actor_name' => fake()->name(),
            'actor_username' => fake()->userName(),
            'event' => 'updated',
            'auditable_type' => User::class,
            'auditable_id' => '1',
            'old_values' => ['is_active' => true],
            'new_values' => ['is_active' => false],
            'metadata' => null,
            'route_name' => 'admin.users.index',
            'method' => 'POST',
            'url' => 'http://localhost/admin/usuarios',
            'ip_address' => '127.0.0.1',
            'user_agent' => 'Pest',
        ];
    }
}

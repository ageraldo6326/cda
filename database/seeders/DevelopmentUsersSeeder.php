<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Seeder;

class DevelopmentUsersSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        if (! app()->environment('local')) {
            $this->command?->warn('Las cuentas de desarrollo se omitieron porque el entorno no es local.');

            return;
        }

        $accounts = [
            [
                'name' => 'Administrador de desarrollo',
                'username' => 'admin',
                'email' => 'admin@local.test',
                'password' => 'admin',
                'role' => UserRole::Superadmin,
            ],
            [
                'name' => 'Anfitrión de desarrollo',
                'username' => 'anfitrion',
                'email' => 'anfitrion@local.test',
                'password' => 'anfitrion',
                'role' => UserRole::Operator,
            ],
        ];

        foreach ($accounts as $account) {
            $hasCollision = User::query()
                ->where('username', $account['username'])
                ->orWhere('email', $account['email'])
                ->exists();

            if ($hasCollision) {
                $this->command?->warn("La cuenta [{$account['username']}] ya existe y se omitió sin cambios.");

                continue;
            }

            User::query()->create([
                ...$account,
                'is_active' => true,
            ]);

            $this->command?->info("Cuenta de desarrollo [{$account['username']}] creada.");
        }
    }
}

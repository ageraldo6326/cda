<?php

namespace App\Console\Commands;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class InitializeSuperAdministrator extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'admin:initialize-superadmin
                            {--user= : ID, nombre de usuario o correo de una cuenta existente}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Inicializa de forma controlada el primer superadministrador';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        if (User::query()->where('role', UserRole::Superadmin->value)->active()->exists()) {
            $this->error('Ya existe un superadministrador activo. Crea cuentas adicionales desde la interfaz.');

            return self::FAILURE;
        }

        $user = $this->findExistingUser();

        if ($this->option('user') !== null && $user === null) {
            $this->error('No se encontró la cuenta indicada.');

            return self::FAILURE;
        }

        $name = $user?->name ?? (string) $this->ask('Nombre completo');
        $username = (string) $this->ask('Nombre de usuario', $user?->username);
        $email = $user?->email ?? (string) $this->ask('Correo electrónico');
        $password = (string) $this->secret('Contraseña');
        $passwordConfirmation = (string) $this->secret('Confirmar contraseña');

        $validator = Validator::make([
            'name' => $name,
            'username' => User::normalizeUsername($username),
            'email' => $email,
            'password' => $password,
            'password_confirmation' => $passwordConfirmation,
        ], [
            'name' => ['required', 'string', 'max:255'],
            'username' => [
                'required',
                'string',
                'max:80',
                'regex:/\A[a-z0-9._-]+\z/',
                Rule::unique(User::class, 'username')->ignore($user?->id),
            ],
            'email' => ['required', 'email', 'max:255', Rule::unique(User::class, 'email')->ignore($user?->id)],
            'password' => ['required', 'confirmed', Password::defaults()],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        try {
            DB::transaction(function () use ($user, $validator): void {
                $validated = $validator->validated();
                $superAdministrator = $user === null
                    ? new User
                    : User::query()->lockForUpdate()->findOrFail($user->id);

                $superAdministrator->fill([
                    'name' => $validated['name'],
                    'username' => $validated['username'],
                    'email' => $validated['email'],
                    'password' => $validated['password'],
                    'role' => UserRole::Superadmin,
                    'is_active' => true,
                ]);
                $superAdministrator->save();
            }, 5);
        } catch (UniqueConstraintViolationException) {
            $this->error('El nombre de usuario o correo ya está en uso.');

            return self::FAILURE;
        }

        $this->info('El primer superadministrador fue inicializado correctamente.');

        return self::SUCCESS;
    }

    private function findExistingUser(): ?User
    {
        $identifier = $this->option('user');

        if (! is_string($identifier) || blank($identifier)) {
            return null;
        }

        return User::query()
            ->where(function (Builder $query) use ($identifier): void {
                if (ctype_digit($identifier)) {
                    $query->orWhere('id', (int) $identifier);
                }

                $query
                    ->orWhere('username', User::normalizeUsername($identifier))
                    ->orWhere('email', $identifier);
            })
            ->first();
    }
}

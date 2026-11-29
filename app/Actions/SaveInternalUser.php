<?php

namespace App\Actions;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SaveInternalUser
{
    /**
     * @param  array{name: string, username: string, email: string, role: string, password?: string|null}  $attributes
     */
    public function execute(?User $user, array $attributes): User
    {
        try {
            return DB::transaction(function () use ($user, $attributes): User {
                $activeSuperAdministrators = User::query()
                    ->where('role', UserRole::Superadmin->value)
                    ->active()
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get();

                $internalUser = $user === null
                    ? new User
                    : User::query()->internal()->lockForUpdate()->findOrFail($user->id);

                if ($internalUser->exists
                    && $internalUser->is_active
                    && $internalUser->isSuperAdministrator()
                    && $attributes['role'] !== UserRole::Superadmin->value
                    && $activeSuperAdministrators->count() <= 1) {
                    throw ValidationException::withMessages([
                        'role' => 'Debe permanecer al menos un superadministrador activo.',
                    ]);
                }

                $values = Arr::only($attributes, ['name', 'username', 'email', 'role']);

                if (filled($attributes['password'] ?? null)) {
                    $values['password'] = $attributes['password'];
                }

                if (! $internalUser->exists) {
                    $values['is_active'] = true;
                }

                $internalUser->fill($values);
                $internalUser->save();

                return $internalUser->refresh();
            }, 5);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([
                'username' => 'Este nombre de usuario ya está en uso.',
            ]);
        }
    }
}

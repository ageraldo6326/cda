<?php

namespace App\Actions;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ChangeInternalUserStatus
{
    public function __construct(private RecordAuditLog $audit) {}

    public function execute(User $user, bool $isActive): User
    {
        return DB::transaction(function () use ($user, $isActive): User {
            $activeSuperAdministrators = User::query()
                ->where('role', UserRole::Superadmin->value)
                ->active()
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $internalUser = User::query()
                ->internal()
                ->lockForUpdate()
                ->findOrFail($user->id);

            if (! $isActive
                && $internalUser->is_active
                && $internalUser->isSuperAdministrator()
                && $activeSuperAdministrators->count() <= 1) {
                throw ValidationException::withMessages([
                    'status' => 'No se puede desactivar al último superadministrador activo.',
                ]);
            }

            $internalUser->is_active = $isActive;

            if (! $isActive) {
                $internalUser->remember_token = Str::random(60);
            }

            $internalUser->save();

            if (! $isActive) {
                $revokedSessions = DB::table('sessions')->where('user_id', $internalUser->id)->delete();
                $this->audit->record(
                    event: 'sessions_revoked',
                    subject: $internalUser,
                    metadata: ['revoked_sessions' => $revokedSessions],
                );
            }

            return $internalUser->refresh();
        }, 5);
    }
}

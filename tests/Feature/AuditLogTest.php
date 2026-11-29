<?php

use App\Actions\ChangeInternalUserStatus;
use App\Models\AuditLog;
use App\Models\Group;
use App\Models\User;
use Livewire\Volt\Volt;

it('audits model creation updates and deletion with the authenticated actor', function () {
    $actor = User::factory()->superAdministrator()->create();
    $this->actingAs($actor);

    $group = Group::factory()->create(['name' => 'Grupo de auditoría']);
    $group->update(['name' => 'Grupo actualizado']);
    $group->delete();

    $events = AuditLog::query()
        ->where('auditable_type', Group::class)
        ->where('auditable_id', (string) $group->id)
        ->orderBy('id')
        ->get();

    expect($events->pluck('event')->all())->toBe(['created', 'updated', 'deleted'])
        ->and($events->every(fn (AuditLog $log): bool => $log->actor_id === $actor->id))->toBeTrue()
        ->and($events[1]->old_values['name'])->toBe('Grupo de auditoría')
        ->and($events[1]->new_values['name'])->toBe('Grupo actualizado');
});

it('redacts credentials and personal data from audited values', function () {
    $actor = User::factory()->superAdministrator()->create();
    $target = User::factory()->operator()->create();
    $this->actingAs($actor);

    $target->update([
        'email' => 'dato.sensible@example.test',
        'password' => 'Nueva-clave-secreta-123',
    ]);

    $audit = AuditLog::query()
        ->where('event', 'updated')
        ->where('auditable_type', User::class)
        ->where('auditable_id', (string) $target->id)
        ->latest('id')
        ->firstOrFail();
    $encodedValues = json_encode([$audit->old_values, $audit->new_values]);

    expect($audit->new_values['email'])->toBe('[PROTEGIDO]')
        ->and($audit->new_values['password'])->toBe('[PROTEGIDO]')
        ->and($encodedValues)->not->toContain('dato.sensible@example.test')
        ->and($encodedValues)->not->toContain('Nueva-clave-secreta-123');
});

it('audits successful and failed logins and logout without storing passwords', function () {
    $user = User::factory()->operator()->create();

    Volt::test('auth.login')
        ->set('username', $user->username)
        ->set('password', 'wrong-password')
        ->call('login')
        ->assertHasErrors(['username']);

    Volt::test('auth.login')
        ->set('username', $user->username)
        ->set('password', 'password')
        ->call('login')
        ->assertHasNoErrors();

    $this->post(route('admin.logout'))->assertRedirect(route('admin.login'));

    $failed = AuditLog::query()->where('event', 'login_failed')->firstOrFail();

    expect(AuditLog::query()->where('event', 'login')->where('actor_id', $user->id)->exists())->toBeTrue()
        ->and(AuditLog::query()->where('event', 'logout')->where('actor_id', $user->id)->exists())->toBeTrue()
        ->and($failed->actor_id)->toBeNull()
        ->and($failed->metadata['username'])->toBe($user->username)
        ->and(json_encode($failed->metadata))->not->toContain('wrong-password');
});

it('records session revocation when an internal account is disabled', function () {
    $actor = User::factory()->superAdministrator()->create();
    $target = User::factory()->operator()->create();
    $this->actingAs($actor);

    app(ChangeInternalUserStatus::class)->execute($target, false);

    $audit = AuditLog::query()
        ->where('event', 'sessions_revoked')
        ->where('auditable_type', User::class)
        ->where('auditable_id', (string) $target->id)
        ->firstOrFail();

    expect($audit->actor_id)->toBe($actor->id)
        ->and($audit->metadata['revoked_sessions'])->toBe(0);
});

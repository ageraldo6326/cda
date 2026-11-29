<?php

use App\Models\AuditLog;
use App\Models\User;

it('allows only superadministrators to consult the central audit log', function () {
    $superAdministrator = User::factory()->superAdministrator()->create();
    $operator = User::factory()->operator()->create();

    $this->actingAs($operator)
        ->get(route('admin.audit-logs.index'))
        ->assertForbidden();

    $response = $this->actingAs($superAdministrator)
        ->get(route('admin.audit-logs.index'));

    $response
        ->assertOk()
        ->assertSee('Auditoría central')
        ->assertHeader('X-Request-ID');
});

it('renders protected audit values as escaped text', function () {
    $superAdministrator = User::factory()->superAdministrator()->create();
    AuditLog::factory()->create([
        'actor_id' => $superAdministrator->id,
        'actor_name' => '<script>alert("audit")</script>',
        'new_values' => ['name' => '<img src=x onerror=alert(1)>'],
    ]);

    $response = $this->actingAs($superAdministrator)->get(route('admin.audit-logs.index'));

    $response
        ->assertOk()
        ->assertSee('&lt;script&gt;alert(&quot;audit&quot;)&lt;/script&gt;', false)
        ->assertDontSee('<script>alert("audit")</script>', false)
        ->assertDontSee('<img src=x onerror=alert(1)>', false);
});

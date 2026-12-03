<?php

use App\Models\ScheduleEntry;
use App\Models\User;

/*
 * The web dashboard's schedule board and team roster show and change everyone's names, emails,
 * staff details and shifts, so only dashboard admins can use them. Everyone keeps full use of
 * their own notes, events and work schedule, which is all the Khmer Calendar app calls.
 */

it('keeps team data from people who are not admins', function (string $method, string $uri): void {
    $staff = User::factory()->create(['staff_id' => 'AKM001', 'position' => 'Nurse']);
    $entry = ScheduleEntry::query()->create([
        'owner_id' => $staff->id,
        'scheduled_date' => '2026-12-03',
        'task' => 'Stock count',
    ]);
    $uri = str_replace(['{user}', '{entry}'], [(string) $staff->id, (string) $entry->id], $uri);

    $this->withHeaders(authHeaders())
        ->json($method, "/api/v1/{$uri}")
        ->assertForbidden()
        ->assertJsonPath('message', 'Only dashboard admins can use the team roster and the schedule board.');

    $this->assertModelExists($entry);
    expect($staff->refresh()->staff_id)->toBe('AKM001');
})->with([
    'schedule list' => ['GET', 'schedules'],
    'schedule summary' => ['GET', 'schedules/summary'],
    'everyone\'s names and emails' => ['GET', 'schedules/users'],
    'schedule export' => ['GET', 'schedules/export'],
    'schedule import' => ['POST', 'schedules/import'],
    'new schedule' => ['POST', 'schedules'],
    'one schedule' => ['GET', 'schedules/{entry}'],
    'schedule edit' => ['PATCH', 'schedules/{entry}'],
    'schedule delete' => ['DELETE', 'schedules/{entry}'],
    'who is working today' => ['GET', 'work-schedule/today'],
    'roster' => ['GET', 'work-schedule/roster'],
    'roster export' => ['GET', 'work-schedule/roster/export'],
    'roster import' => ['POST', 'work-schedule/roster/import'],
    'roster cell' => ['PUT', 'work-schedule/roster/cell'],
    'staff details' => ['PUT', 'work-schedule/roster/staff/{user}'],
    'clearing staff shifts' => ['DELETE', 'work-schedule/roster/staff/{user}'],
]);

it('lets dashboard admins use the team roster and the schedule board', function (): void {
    $headers = adminHeaders();

    $this->withHeaders($headers)->getJson('/api/v1/schedules/users')->assertOk();
    $this->withHeaders($headers)->getJson('/api/v1/schedules')->assertOk();
    $this->withHeaders($headers)->getJson('/api/v1/work-schedule/roster?date=2026-12-03')->assertOk();
    $this->withHeaders($headers)->getJson('/api/v1/work-schedule/today?date=2026-12-03')->assertOk();
});

it('lets everyone use their own work schedule without being an admin', function (): void {
    $user = User::factory()->create();
    $headers = authHeaders($user);
    $assignments = array_fill(0, 31, null);
    $assignments[0] = '12';

    $this->withHeaders($headers)->getJson('/api/v1/work-schedule/settings')->assertOk();
    $this->withHeaders($headers)
        ->putJson('/api/v1/work-schedule/settings', ['remind' => false])
        ->assertOk()
        ->assertJsonPath('data.settings.remind', false);
    $this->withHeaders($headers)
        ->putJson('/api/v1/work-schedule/cycles/2026-11-26', ['assignments' => $assignments])
        ->assertOk();
    $this->withHeaders($headers)
        ->getJson('/api/v1/work-schedule/cycles/2026-11-26')
        ->assertOk()
        ->assertJsonPath('data.assignments.0', '12');
    $this->withHeaders($headers)
        ->getJson('/api/v1/work-schedule/days?from=2026-11-26&to=2026-11-26')
        ->assertOk()
        ->assertJsonPath('data.0.shift_template.code', '12');

    // Naming yourself with user_id is fine too.
    $this->withHeaders($headers)
        ->getJson("/api/v1/work-schedule/days?user_id={$user->id}&from=2026-11-26&to=2026-11-26")
        ->assertOk()
        ->assertJsonPath('data.0.shift_template.code', '12');
});

it("stops people who are not admins from using someone else's work schedule", function (string $method, string $uri, array $body): void {
    $owner = User::factory()->create();
    $uri = str_replace('{owner}', (string) $owner->id, $uri);
    if (($body['user_id'] ?? null) === '{owner}') {
        $body['user_id'] = $owner->id;
    }

    $this->withHeaders(authHeaders())
        ->json($method, "/api/v1/{$uri}", $body)
        ->assertForbidden()
        ->assertJsonPath('message', "Only dashboard admins can see or change someone else's work schedule.");

    // Nothing was created or changed for the owner either.
    foreach (['work_schedule_settings', 'work_shift_templates', 'work_schedule_cycles'] as $table) {
        $this->assertDatabaseMissing($table, ['user_id' => $owner->id]);
    }
})->with([
    'settings' => ['GET', 'work-schedule/settings?user_id={owner}', []],
    'settings update' => ['PUT', 'work-schedule/settings', ['user_id' => '{owner}', 'remind' => false]],
    'one cycle' => ['GET', 'work-schedule/cycles/2026-11-26?user_id={owner}', []],
    'cycle update' => ['PUT', 'work-schedule/cycles/2026-11-26', ['user_id' => '{owner}', 'assignments' => ['12']]],
    'work days' => ['GET', 'work-schedule/days?user_id={owner}&from=2026-11-26&to=2026-11-26', []],
    'an account that does not exist' => ['GET', 'work-schedule/days?user_id=999999&from=2026-11-26&to=2026-11-26', []],
]);

it("lets dashboard admins use anyone's work schedule", function (): void {
    $owner = User::factory()->create();
    $headers = adminHeaders();
    $assignments = array_fill(0, 31, null);
    $assignments[0] = '12';

    $this->withHeaders($headers)
        ->putJson('/api/v1/work-schedule/cycles/2026-11-26', ['user_id' => $owner->id, 'assignments' => $assignments])
        ->assertOk();

    $this->withHeaders(authHeaders($owner))
        ->getJson('/api/v1/work-schedule/cycles/2026-11-26')
        ->assertOk()
        ->assertJsonPath('data.assignments.0', '12');

    $this->withHeaders($headers)
        ->getJson('/api/v1/work-schedule/settings?user_id=999999')
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['user_id']);
});

it('never makes anyone an admin when they sign up', function (): void {
    $this->postJson('/api/v1/auth/register', [
        'name' => 'Sneaky',
        'email' => 'sneaky@example.com',
        'password' => 'password123',
        'is_admin' => true,
    ])->assertCreated();

    expect(User::query()->where('email', 'sneaky@example.com')->firstOrFail()->isAdmin())->toBeFalse();
});

it('tells the dashboard whether the signed-in account is an admin', function (): void {
    $this->withHeaders(authHeaders())
        ->getJson('/api/v1/auth/me')
        ->assertOk()
        ->assertJsonPath('data.is_admin', false);

    $this->withHeaders(adminHeaders())
        ->getJson('/api/v1/auth/me')
        ->assertOk()
        ->assertJsonPath('data.is_admin', true);
});

it('makes an account a dashboard admin from the command line, and back again', function (): void {
    $lead = User::factory()->create(['name' => 'Ward Lead', 'email' => 'lead@example.com']);

    $this->artisan('user:admin', ['email' => 'lead@example.com'])
        ->expectsOutputToContain('Ward Lead is now a dashboard admin.')
        ->assertSuccessful();
    expect($lead->refresh()->isAdmin())->toBeTrue();

    $this->artisan('user:admin', ['email' => 'lead@example.com', '--revoke' => true])
        ->expectsOutputToContain('Ward Lead is no longer a dashboard admin.')
        ->assertSuccessful();
    expect($lead->refresh()->isAdmin())->toBeFalse();

    $this->artisan('user:admin', ['email' => 'nobody@example.com'])->assertFailed();
});

<?php

use App\Models\CalendarEvent;
use App\Models\HolidayEvent;
use App\Models\Note;
use App\Models\ScheduleEntry;
use App\Models\User;
use App\Models\WorkScheduleCycle;
use App\Models\WorkScheduleDay;
use App\Models\WorkScheduleSetting;
use App\Models\WorkShiftTemplate;

/*
 * DELETE /api/v1/auth/me, called by the Khmer Calendar app's Profile → Delete account.
 *
 * To check that deletion also works where the database does not enforce foreign keys, run:
 *   DB_FOREIGN_KEYS=false php artisan test --filter=AccountDeletion
 */

/** @return array{template: WorkShiftTemplate, cycle: WorkScheduleCycle} */
function seedAccountData(User $user): array
{
    $template = WorkShiftTemplate::query()->create([
        'user_id' => $user->id,
        'code' => 'DAY',
        'name' => 'Day shift',
        'start_time' => '07:00',
        'end_time' => '19:00',
    ]);
    $cycle = WorkScheduleCycle::query()->create([
        'user_id' => $user->id,
        'cycle_start_date' => '2026-11-26',
        'cycle_end_date' => '2026-12-25',
    ]);
    WorkScheduleDay::query()->create([
        'user_id' => $user->id,
        'work_schedule_cycle_id' => $cycle->id,
        'work_date' => '2026-12-01',
        'day_offset' => 5,
        'work_shift_template_id' => $template->id,
    ]);
    WorkScheduleSetting::query()->create(['user_id' => $user->id, 'system_type' => 2]);
    Note::query()->create(['user_id' => $user->id, 'date' => '2026-12-01', 'text' => 'Family dinner']);
    CalendarEvent::query()->create(['user_id' => $user->id, 'title' => 'Dentist', 'starts_at' => '2026-12-02 09:00:00']);
    HolidayEvent::query()->create(['user_id' => $user->id, 'name_en' => "Mum's birthday", 'date' => '2026-05-22']);
    ScheduleEntry::query()->create(['owner_id' => $user->id, 'scheduled_date' => '2026-12-03', 'task' => 'Stock count']);

    return ['template' => $template, 'cycle' => $cycle];
}

it('deletes the account and everything it owns', function (): void {
    $dara = User::factory()->create(['email' => 'dara@example.com', 'password' => 'secret-password']);
    $sokha = User::factory()->create();
    seedAccountData($dara);
    seedAccountData($sokha);
    $headers = authHeaders($dara);
    authHeaders($sokha);

    $this->withHeaders($headers)
        ->deleteJson('/api/v1/auth/me')
        ->assertNoContent();

    $this->assertModelMissing($dara);
    $userTables = [
        'api_tokens', 'notes', 'events', 'holiday_events', 'work_shift_templates',
        'work_schedule_settings', 'work_schedule_cycles', 'work_schedule_days',
    ];
    foreach ($userTables as $table) {
        $this->assertDatabaseMissing($table, ['user_id' => $dara->id]);
        $this->assertDatabaseHas($table, ['user_id' => $sokha->id]);
    }
    $this->assertDatabaseMissing('schedule_entries', ['owner_id' => $dara->id]);
    $this->assertDatabaseHas('schedule_entries', ['owner_id' => $sokha->id]);

    // The old token and password stop working, and the email can be used again.
    $this->withHeaders($headers)
        ->getJson('/api/v1/auth/me')
        ->assertUnauthorized();

    $this->postJson('/api/v1/auth/login', [
        'email' => 'dara@example.com',
        'password' => 'secret-password',
    ])->assertUnprocessable();

    $this->postJson('/api/v1/auth/register', [
        'name' => 'Dara',
        'email' => 'dara@example.com',
        'password' => 'password123',
    ])->assertCreated();
});

it('requires authentication to delete an account', function (): void {
    User::factory()->create();

    $this->deleteJson('/api/v1/auth/me')->assertUnauthorized();
    $this->withHeaders(['Authorization' => 'Bearer not-a-real-token'])
        ->deleteJson('/api/v1/auth/me')
        ->assertUnauthorized();

    $this->assertDatabaseCount('users', 1);
});

it('keeps what other people made, without the deleted user in it', function (): void {
    $dara = User::factory()->create();
    $manager = User::factory()->create();
    $daraData = seedAccountData($dara);
    $managerData = seedAccountData($manager);

    $assignedEntry = ScheduleEntry::query()->create([
        'owner_id' => $manager->id,
        'assignee_id' => $dara->id,
        'scheduled_date' => '2026-12-04',
        'task' => 'Night check',
    ]);
    $managerDayWithDarasShift = WorkScheduleDay::query()->create([
        'user_id' => $manager->id,
        'work_schedule_cycle_id' => $managerData['cycle']->id,
        'work_date' => '2026-12-02',
        'day_offset' => 6,
        'work_shift_template_id' => $daraData['template']->id,
    ]);

    $this->withHeaders(authHeaders($dara))
        ->deleteJson('/api/v1/auth/me')
        ->assertNoContent();

    expect($assignedEntry->refresh()->assignee_id)->toBeNull();
    expect($managerDayWithDarasShift->refresh()->work_shift_template_id)->toBeNull();
    $this->assertDatabaseHas('work_shift_templates', ['id' => $managerData['template']->id]);
});

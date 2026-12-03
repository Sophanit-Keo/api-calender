<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\BuddhistEventController;
use App\Http\Controllers\Api\V1\CalendarController;
use App\Http\Controllers\Api\V1\EventController;
use App\Http\Controllers\Api\V1\HolidayEventController;
use App\Http\Controllers\Api\V1\NoteController;
use App\Http\Controllers\Api\V1\PublicHolidayController;
use App\Http\Controllers\Api\V1\ScheduleEntryController;
use App\Http\Controllers\Api\V1\WorkScheduleController;
use App\Http\Middleware\AuthenticateApiToken;
use App\Http\Middleware\EnsureUserIsAdmin;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    Route::post('auth/register', [AuthController::class, 'register']);
    Route::post('auth/login', [AuthController::class, 'login']);

    Route::middleware(AuthenticateApiToken::class)->group(function (): void {
        Route::get('auth/me', [AuthController::class, 'me']);
        Route::delete('auth/me', [AuthController::class, 'destroy']);
        Route::post('auth/logout', [AuthController::class, 'logout']);

        Route::get('calendar/convert', [CalendarController::class, 'convert']);
        Route::get('calendar/day', [CalendarController::class, 'day']);
        Route::get('calendar/month', [CalendarController::class, 'month']);
        Route::get('public-holidays', [PublicHolidayController::class, 'index']);
        Route::get('buddhist-events', [BuddhistEventController::class, 'index']);

        Route::apiResource('notes', NoteController::class);
        Route::apiResource('events', EventController::class);
        Route::apiResource('holiday-events', HolidayEventController::class);

        // Everyone's own work schedule. Only dashboard admins may pass someone else's user_id.
        Route::get('work-schedule/settings', [WorkScheduleController::class, 'settings']);
        Route::put('work-schedule/settings', [WorkScheduleController::class, 'updateSettings']);
        Route::get('work-schedule/cycles/{cycle_start_date}', [WorkScheduleController::class, 'cycle']);
        Route::put('work-schedule/cycles/{cycle_start_date}', [WorkScheduleController::class, 'updateCycle']);
        Route::get('work-schedule/days', [WorkScheduleController::class, 'days']);

        // The web dashboard's schedule board and team roster show and change everyone's names,
        // emails, staff details and shifts, so only dashboard admins can use them.
        Route::middleware(EnsureUserIsAdmin::class)->group(function (): void {
            Route::get('schedules/summary', [ScheduleEntryController::class, 'summary']);
            Route::get('schedules/users', [ScheduleEntryController::class, 'users']);
            Route::get('schedules/export', [ScheduleEntryController::class, 'export']);
            Route::post('schedules/import', [ScheduleEntryController::class, 'import']);
            Route::apiResource('schedules', ScheduleEntryController::class)->parameters(['schedules' => 'scheduleEntry']);

            Route::get('work-schedule/today', [WorkScheduleController::class, 'today']);
            Route::get('work-schedule/roster', [WorkScheduleController::class, 'roster']);
            Route::get('work-schedule/roster/export', [WorkScheduleController::class, 'exportRoster']);
            Route::post('work-schedule/roster/import', [WorkScheduleController::class, 'importRoster']);
            Route::put('work-schedule/roster/cell', [WorkScheduleController::class, 'updateRosterCell']);
            Route::put('work-schedule/roster/staff/{user}', [WorkScheduleController::class, 'updateRosterStaff']);
            Route::delete('work-schedule/roster/staff/{user}', [WorkScheduleController::class, 'clearRosterStaff']);
        });
    });
});

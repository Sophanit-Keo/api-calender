<?php

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('user:admin {email : The email the person signs in with} {--revoke : Take admin rights away instead}', function (string $email): int {
    $user = User::query()->where('email', trim($email))->first();

    if ($user === null) {
        $this->error('No account uses that email. Sign up first, in the app or on the dashboard, then run this again.');

        return Command::FAILURE;
    }

    $user->forceFill(['is_admin' => ! $this->option('revoke')])->save();

    $this->info($user->is_admin
        ? "{$user->name} is now a dashboard admin."
        : "{$user->name} is no longer a dashboard admin.");
    $this->line('Dashboard admins in total: '.User::query()->where('is_admin', true)->count());

    return Command::SUCCESS;
})->purpose('Let an account use the schedule board and team roster on the dashboard (or stop it with --revoke)');

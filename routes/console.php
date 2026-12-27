<?php

use App\Models\TeamInvitation;
use Illuminate\Support\Facades\Schedule;

Schedule::call(function () {
    TeamInvitation::query()
        ->whereNotNull('expires_at')
        ->where('expires_at', '<', now())
        ->delete();
})->daily()->description('Delete expired team invitations');

Schedule::command('malka:send-campaigns')->everyMinute()->runInBackground();
Schedule::command('malka:consume-events')->everyMinute()->withoutOverlapping(2)->onOneServer()->runInBackground()
    ->when(fn () => filled(config('malka.ses_queue_url')));
Schedule::command('malka:check-reputation')->everyMinute()->withoutOverlapping(10)->onOneServer();
Schedule::command('malka:maintenance')->everyFiveMinutes()->withoutOverlapping()->onOneServer();
Schedule::command('malka:check-domains')->hourly()->withoutOverlapping()->onOneServer();

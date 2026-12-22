<?php

namespace App\Console;

use App\Jobs\ProcessPendingBillTransaction;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * Define the application's command schedule.
     */
    protected function schedule(Schedule $schedule): void
    {
        $schedule->job(new ProcessPendingBillTransaction())->everyMinute();
        $schedule->command('devices:lift-restrictions')->hourly();
        $schedule->command('logs:archive')->daily();
        $schedule->command('sugo:reconcile-webhooks')->everyFiveMinutes()->withoutOverlapping();
        $schedule->command('crypto:expire-intents')->hourly()->withoutOverlapping();
        $schedule->command('payment:reconcile-webhooks')->everyFiveMinutes()->withoutOverlapping();
    }

    /**
     * Register the commands for the application.
     */
    protected function commands(): void
    {
        $this->load(__DIR__.'/Commands');

        require base_path('routes/console.php');
    }
}

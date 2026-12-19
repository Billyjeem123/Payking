<?php

namespace App\Console;

use App\Jobs\DispatchCardSyncs;
use App\Jobs\ProcessPendingBettingTransaction;
use App\Jobs\ProcessPendingCardWithdrawals;
use App\Jobs\ProcessPendingBillTransaction;
use App\Jobs\SyncVirtualCardStatuses;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;
use thiagoalessio\TesseractOCR\Process;

class Kernel extends ConsoleKernel
{
    /**
     * Define the application's command schedule.
     */
    protected function schedule(Schedule $schedule): void
    {
        $schedule->command('bridge:process')->everyMinute()->withoutOverlapping(10);
        // $schedule->command('inspire')->hourly();

//        $schedule->command('horizon')->everyMinute();

//        $schedule->command('referrals:process-rewards')
//            ->dailyAt('00:00')
//            ->withoutOverlapping()
//            ->runInBackground();

//        $schedule->command('referrals:process-rewards')
//            ->twiceDaily(0, 12)
//            ->withoutOverlapping()
//            ->runInBackground();

        $schedule->job(new ProcessPendingCardWithdrawals)->everyMinute();
        $schedule->job(new ProcessPendingBettingTransaction)->everyMinute();
        $schedule->job(new ProcessPendingBillTransaction())->everyMinute();
        $schedule->command('devices:lift-restrictions')->hourly();
       // $schedule->command('ai:cleanup-images')->weekly()->sundays()->at('12:00');
        $schedule->command('logs:archive')->daily();
        $schedule->command('investments:check-due')
            ->hourly()
            ->withoutOverlapping(30)
            ->onOneServer()
            ->runInBackground();
        $schedule->job(new DispatchCardSyncs)->everyThirtyMinutes()->withoutOverlapping();
        $schedule->command('quidax:reconcile-webhooks')->everyFiveMinutes()->withoutOverlapping();
        $schedule->command('quidax:sweep-platform-fees')->hourly()->withoutOverlapping(30);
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

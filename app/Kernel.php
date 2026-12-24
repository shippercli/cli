<?php

declare(strict_types=1);

namespace App;

use Illuminate\Console\Scheduling\Schedule;
use LaravelZero\Framework\Kernel as ConsoleKernel;

final class Kernel extends ConsoleKernel
{
    /**
     * Define the application's command schedule.
     */
    protected function schedule(Schedule $schedule): void
    {
        // $schedule->command('inspire')->hourly();
    }

    /**
     * Laravel Zero hands an unknown command to the configured default command.
     * Shipper has none, so let the console report the unknown command instead.
     */
    protected function ensureDefaultCommand(mixed $input): void
    {
        $this->bootstrap();
    }

    /**
     * Register the commands for the application.
     */
    protected function commands(): void
    {
        $this->load(__DIR__.'/Commands');

        require \base_path('routes/console.php');
    }
}

<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    protected function schedule(Schedule $schedule): void
    {
        // ============================================================
        // CRYPTO & TRADING SYNC (The Global Market Resonance)
        // ============================================================
        // Fetch live BTC price every minute (updates Cache & broadcasts event)
        $schedule->command('trading:record-btc-price')->everyMinute()->withoutOverlapping();
        
        // Sync altcoin prices from CoinGecko every 5 minutes
        $schedule->command('crypto:sync-prices')->everyFiveMinutes()->withoutOverlapping();
        
        // Sync historical candles from Binance every 5 minutes
        $schedule->command('trading:sync-candles')->everyFiveMinutes()->withoutOverlapping();

        // ============================================================
        // LOTTERY SCHEDULED JOBS
        // ============================================================
        $schedule->job(new \App\Jobs\Lottery\UpdateTournamentRankings)->everyFiveMinutes();
        $schedule->job(new \App\Jobs\Lottery\DistributeTournamentPrizes)->everyTenMinutes();
        $schedule->job(new \App\Jobs\Lottery\CleanupLotterySpins)->hourly();
        $schedule->job(new \App\Jobs\Lottery\UpdateLeaderboardCache)->everyMinute();
        $schedule->job(new \App\Jobs\Lottery\WarmupLotteryCache)->everyTenMinutes();
        $schedule->job(new \App\Jobs\Lottery\ProcessJackpotContributions)->everyMinute();
        $schedule->job(new \App\Jobs\Lottery\CheckJackpotMustDrop)->everyFiveMinutes();
        $schedule->job(new \App\Jobs\Lottery\ResetDailyMissions)->dailyAt('00:00');
        $schedule->job(new \App\Jobs\Lottery\AwardStreakBonuses)->dailyAt('00:05');

        // ============================================================
        // 🜂 CHART WARMING — keeps first-hit latency at < 50ms
        // ============================================================
        $schedule->call(function () {
            $pair = \App\Models\TradingPair::where('symbol', 'BTCUSDT')->first();
            if ($pair) {
                app(\App\Services\Trading\ChartService::class)->warmCache($pair->id);
            }
        })->everyMinute()->withoutOverlapping()->name('warm-chart-cache');

        // ============================================================
        // HOUSEKEEPING
        // ============================================================
        $schedule->command('cache:prune-stale-tags')->hourly();
    }

    protected function commands(): void
    {
        $this->load(__DIR__ . '/Commands');
        require base_path('routes/console.php');
    }
}

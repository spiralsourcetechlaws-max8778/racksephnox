<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use App\Models\TradingPair;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // 🜂 PERFORMANCE FIX: Cache the trading pair check for 24 hours
        // This prevents a 2.6-second DB query on every USSD request.
        Cache::remember('trading_pair_exists_check', now()->addDay(), function () {
            try {
                if (Schema::hasTable('trading_pairs')) {
                    if (TradingPair::count() === 0) {
                        TradingPair::create([
                            'symbol'         => 'BTCUSDT',
                            'base_currency'  => 'BTC',
                            'quote_currency' => 'USDT',
                            'is_active'      => 1,
                        ]);
                    }
                }
            } catch (\Throwable $e) {
                \Log::warning('AppServiceProvider: trading pair check failed: ' . $e->getMessage());
            }
            return true;
        });
    }
}

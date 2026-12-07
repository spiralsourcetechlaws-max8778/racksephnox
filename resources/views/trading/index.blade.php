@extends('layouts.app')

@section('title', 'Bitcoin Trading Console')

@section('content')
<div id="tradingRoot" class="py-8">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">

        {{-- HEADER --}}
        <div class="flex flex-col md:flex-row justify-between items-start md:items-center mb-6 gap-4">
            <div>
                <h1 class="text-3xl md:text-4xl font-bold golden-title flex items-center gap-3 flex-wrap">
                    ₿ Bitcoin Trading Console
                    <span id="connBadge" class="text-[10px] px-2 py-1 rounded-full bg-gray-500/30 text-gray-300 font-normal tracking-wider">
                        <span id="connDot" class="inline-block w-1.5 h-1.5 rounded-full bg-gray-400 mr-1"></span>
                        <span id="connText">CONNECTING</span>
                    </span>
                </h1>
                <p class="text-gold-400 text-sm mt-1">
                    Live Market Price:
                    <span id="liveBtcPrice" class="text-gold font-bold">KES {{ number_format($btcPrice ?? 0, 2) }}</span>
                    <span id="priceDelta" class="text-xs ml-2"></span>
                </p>
            </div>
            <div class="flex gap-4">
                <div class="text-right">
                    <p class="text-xs text-gold-400 uppercase tracking-widest">Trading Balance</p>
                    <p class="text-xl md:text-2xl font-bold text-gold">KES {{ number_format($tradingAccount->balance ?? 0, 2) }}</p>
                </div>
                <div class="text-right">
                    <p class="text-xs text-gold-400 uppercase tracking-widest">BTC Balance</p>
                    <p class="text-xl md:text-2xl font-bold text-gold">{{ number_format($tradingAccount->btc_balance ?? 0, 8) }} BTC</p>
                </div>
            </div>
        </div>

        {{-- WALLET ⇄ TRADING TRANSFER --}}
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-4">
            <div class="card-golden p-4">
                <div class="flex justify-between items-start mb-2">
                    <div>
                        <p class="text-xs text-gold-400 uppercase tracking-widest">KES Wallet</p>
                        <p class="text-lg font-bold text-gold">KES {{ number_format($walletBalance ?? 0, 2) }}</p>
                    </div>
                    <i class="fas fa-wallet text-gold/40"></i>
                </div>
                <form method="POST" action="{{ route('trading.transfer.in') }}" class="flex gap-2 mt-2">
                    @csrf
                    <input type="number" name="amount" min="1" step="1" required placeholder="Amount to transfer" class="input-golden flex-1 text-sm">
                    <button type="submit" class="btn-golden text-xs px-3 py-1.5 whitespace-nowrap">Deposit →</button>
                </form>
                <p class="text-[10px] text-gold-400/50 mt-1">Move funds from wallet to trading</p>
            </div>

            <div class="card-golden p-4">
                <div class="flex justify-between items-start mb-2">
                    <div>
                        <p class="text-xs text-gold-400 uppercase tracking-widest">Trading Account</p>
                        <p class="text-lg font-bold text-gold">KES {{ number_format($tradingAccount->balance ?? 0, 2) }}</p>
                    </div>
                    <i class="fas fa-chart-line text-gold/40"></i>
                </div>
                <form method="POST" action="{{ route('trading.transfer.out') }}" class="flex gap-2 mt-2">
                    @csrf
                    <input type="number" name="amount" min="1" step="1" required placeholder="Amount to withdraw" class="input-golden flex-1 text-sm">
                    <button type="submit" class="btn-outline-silver text-xs px-3 py-1.5 whitespace-nowrap">← Withdraw</button>
                </form>
                <p class="text-[10px] text-gold-400/50 mt-1">Move funds from trading to wallet</p>
            </div>
        </div>

        {{-- FLASH --}}
        @if(session('success'))
            <div class="mb-4 bg-green-500/20 border border-green-500/40 rounded-xl p-3 text-green-300 text-sm">
                <i class="fas fa-check-circle mr-1"></i> {{ session('success') }}
            </div>
        @endif
        @if($errors->any())
            <div class="mb-4 bg-red-500/20 border border-red-500/40 rounded-xl p-3 text-red-300 text-sm">
                <i class="fas fa-exclamation-circle mr-1"></i> {{ $errors->first() }}
            </div>
        @endif

        {{-- CHART + ORDER ENTRY --}}
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-6">
            <div class="lg:col-span-2 card-golden p-5" id="chartPanel">
                <div class="flex flex-col md:flex-row justify-between items-start md:items-center mb-4 gap-3">
                    <h2 class="text-lg font-bold text-gold flex items-center gap-2">
                        📈 Price Chart
                        <span id="countdown" class="text-[10px] text-gold-400/60 font-normal"></span>
                    </h2>
                    <div class="flex flex-wrap gap-1.5 items-center">
                        @foreach(['1m','5m','15m','1h','4h','1d'] as $iv)
                            <button onclick="changeTimeframe('{{ $iv }}')" data-interval="{{ $iv }}" class="interval-btn btn-outline-silver text-xs px-3 py-1 transition {{ $iv === '1h' ? 'active' : '' }}">{{ $iv }}</button>
                        @endforeach
                        <span class="w-px h-5 bg-gold/20 mx-1"></span>
                        <button onclick="toggleFullscreen()" title="Fullscreen (F)" class="btn-outline-silver text-xs px-2 py-1">⛶</button>
                        <button onclick="screenshotChart()" title="Screenshot (S)" class="btn-outline-silver text-xs px-2 py-1">📷</button>
                        <button onclick="resetZoom()" title="Reset (R)" class="btn-outline-silver text-xs px-2 py-1">🔍</button>
                    </div>
                </div>

                {{-- CANVAS CONTAINER: Forced White Background & Height --}}
                <div id="chart" style="height: 450px; width: 100%; position: relative; background-color: #FFFFFF; border-radius: 8px; overflow: hidden; border: 1px solid #E2E8F0;"></div>

                <div class="flex justify-between items-center mt-2 gap-2">
                    <div id="chartStatus" class="text-xs text-gold-400 min-h-[18px]">Initialising chart…</div>
                    <div id="crosshairPanel" class="text-[10px] text-gold-400/70 font-mono hidden"></div>
                </div>

                <div class="mt-3 flex flex-wrap gap-2 justify-center">
                    @foreach(['MA','EMA','BOLL','MACD','RSI','KDJ','OBV'] as $ind)
                        <button onclick="toggleIndicator('{{ $ind }}')" data-ind="{{ $ind }}" class="indicator-btn btn-outline-silver text-xs px-3 py-1">{{ $ind }}</button>
                    @endforeach
                </div>
            </div>

            {{-- ORDER ENTRY (Truncated for brevity, keeps same structure) --}}
            <div class="card-golden p-5">
                <h2 class="text-lg font-bold text-gold mb-4">⚡ Place Order</h2>
                <div class="flex gap-2 mb-4">
                    <button id="buyTab" class="flex-1 py-2 rounded-lg font-bold transition-all bg-green-500/25 text-green-400">BUY</button>
                    <button id="sellTab" class="flex-1 py-2 rounded-lg font-bold transition-all bg-red-500/10 text-red-400/60">SELL</button>
                </div>
                <div id="buyForm">
                    <form method="POST" action="{{ route('trading.buy') }}" class="space-y-3">
                        @csrf
                        <input type="number" step="0.00000001" min="0.0001" name="amount_btc" class="input-golden w-full" placeholder="Amount (BTC)" required>
                        <select name="order_type" class="input-golden w-full order-type-select">
                            <option value="market">Market</option>
                            <option value="limit">Limit</option>
                            <option value="stop">Stop</option>
                        </select>
                        <button type="submit" class="btn-golden w-full mt-2 py-3 font-bold">🟢 Buy BTC</button>
                    </form>
                </div>
                <div id="sellForm" class="hidden">
                    <form method="POST" action="{{ route('trading.sell') }}" class="space-y-3">
                        @csrf
                        <input type="number" step="0.00000001" min="0.0001" name="amount_btc" class="input-golden w-full" placeholder="Amount (BTC)" required>
                        <select name="order_type" class="input-golden w-full order-type-select">
                            <option value="market">Market</option>
                            <option value="limit">Limit</option>
                            <option value="stop">Stop</option>
                        </select>
                        <button type="submit" class="btn-golden w-full mt-2 py-3 font-bold bg-gradient-to-r from-red-500 to-rose-600">🔴 Sell BTC</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/klinecharts@9.8.10/dist/klinecharts.min.js"></script>
<script>
(function () {
    'use strict';

    const CONFIG = { candleRefreshMs: 5000, orderBookRefreshMs: 3000, maxRetries: 10, backoffBase: 1000, backoffMax: 30000, timezone: 'Africa/Nairobi' };
    const state = { chart: null, currentInterval: '1h', candleTimer: null, countdownTimer: null, candleRetries: 0, lastPrice: null, activeIndicators: {}, paused: false };
    
    const el = {
        chart:      document.getElementById('chart'),
        status:     document.getElementById('chartStatus'),
        countdown:  document.getElementById('countdown'),
        price:      document.getElementById('liveBtcPrice'),
        priceDelta: document.getElementById('priceDelta'),
    };

    const setStatus = (msg, isErr = false) => {
        if (!el.status) return;
        el.status.textContent = msg;
        el.status.style.color = isErr ? '#EF5350' : '#D4AF37';
    };

    function initChart() {
        if (!el.chart || typeof klinecharts === 'undefined') {
            setStatus('⚠️ Chart library failed to load', true);
            return;
        }

        // 🜂 INITIALIZE WITH LIGHT THEME
        state.chart = klinecharts.init(el.chart);

        // 🜂 FORCE STYLES VIA API (v9 requirement)
        state.chart.setStyles({
            grid: {
                show: true,
                horizontal: { color: '#F1F5F9' },
                vertical:   { color: '#F1F5F9' },
            },
            candle: {
                bar: {
                    upColor:   '#10B981', downColor: '#EF4444',
                    upBorderColor: '#10B981', downBorderColor: '#EF4444',
                    upWickColor:   '#10B981', downWickColor:   '#EF4444',
                },
                priceMark: {
                    last: { show: true, upColor: '#10B981', downColor: '#EF4444', text: { color: '#FFFFFF' } },
                },
            },
            xAxis: {
                axisLine: { color: '#CBD5E1' },
                tickLine: { color: '#CBD5E1' },
                tickText: { color: '#475569' },
            },
            yAxis: {
                axisLine: { color: '#CBD5E1' },
                tickLine: { color: '#CBD5E1' },
                tickText: { color: '#475569' },
            },
        });

        // Ensure the canvas actually fills the white container
        state.chart.resize(el.chart.clientWidth, el.chart.clientHeight);
        
        window.addEventListener('resize', () => {
            state.chart.resize(el.chart.clientWidth, el.chart.clientHeight);
        });

        loadCandles();
        startTimers();
    }

    async function loadCandles() {
        try {
            setStatus('Fetching...');
            const res = await fetch(`/trading/candles/${state.currentInterval}`, {
                headers: { 'Accept': 'application/json' },
                cache: 'no-store'
            });
            if (!res.ok) throw new Error(`HTTP ${res.status}`);

            const raw = await res.json();
            if (!Array.isArray(raw) || raw.length === 0) {
                setStatus(`⚠️ No candles found.`, true);
                return;
            }

            // Map raw data to klinecharts format
            const mapped = raw.map(c => ({
                timestamp: new Date(c.open_time).getTime(),
                open:   parseFloat(c.open),
                high:   parseFloat(c.high),
                low:    parseFloat(c.low),
                close:  parseFloat(c.close),
                volume: parseFloat(c.volume || 0),
            })).sort((a, b) => a.timestamp - b.timestamp);

            // 🜂 APPLY DATA
            state.chart.applyNewData(mapped);
            state.chart.scrollToRealTime();
            
            setStatus(`✅ ${mapped.length} candles loaded`);
            
            const last = mapped[mapped.length - 1].close;
            if (el.price) el.price.textContent = 'KES ' + last.toLocaleString();

        } catch (e) {
            console.error(e);
            setStatus(`⚠️ Retry in 5s...`, true);
            setTimeout(loadCandles, 5000);
        }
    }

    function startTimers() {
        if (state.candleTimer) clearInterval(state.candleTimer);
        state.candleTimer = setInterval(loadCandles, CONFIG.candleRefreshMs);
    }

    window.changeTimeframe = function (interval) {
        state.currentInterval = interval;
        document.querySelectorAll('.interval-btn').forEach(btn => {
            btn.classList.toggle('active', btn.dataset.interval === interval);
        });
        loadCandles();
    };

    document.addEventListener('DOMContentLoaded', initChart);
})();
</script>
@endsection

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
                    <span id="pricePulse" class="inline-block w-1.5 h-1.5 rounded-full bg-green-400 ml-2 opacity-0"></span>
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

        {{-- WALLET ⇄ TRADING --}}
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
                        <span id="perfBadge" class="text-[9px] text-gold-400/40 font-mono hidden"></span>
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

                <div id="chart" style="height: 450px; width: 100%; position: relative; background-color: #FFFFFF; border-radius: 8px; overflow: hidden; border: 1px solid #E2E8F0; will-change: transform; contain: layout style paint;"></div>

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

<script src="{{ asset('js/klinecharts.min.js') }}"></script>
<script>
(function () {
    'use strict';

    // ═══════════════════════════════════════════════════════════
    //  CONFIG — all tunables in one place
    // ═══════════════════════════════════════════════════════════
    const IS_MOBILE = window.matchMedia('(max-width: 768px)').matches;

    const CONFIG = {
        candleRefreshMs:  30000,   // 🜂 30s polling (was 5s)
        priceRefreshMs:   60000,   // 🜂 60s price polling fallback (WS is primary)
        fetchTimeoutMs:   20000,   // Abort slow fetches at 20s
        maxRetries:       6,
        backoffBase:      3000,
        backoffMax:       60000,
        cacheTtlMs:       25000,   // Serve from client cache if < 25s old
        resizeDebounceMs: 250,
        timezone:         'Africa/Nairobi',
        limitMobile:      200,     // 🜂 Fewer candles on mobile
        limitDesktop:     300,
    };

    // ═══════════════════════════════════════════════════════════
    //  STATE
    // ═══════════════════════════════════════════════════════════
    const state = {
        chart:            null,
        currentInterval:  '1h',
        candleTimer:      null,
        priceTimer:       null,
        countdownTimer:   null,
        candleRetries:    0,
        lastPrice:        null,
        activeIndicators: {},
        isFullscreen:     false,
        paused:           false,
        lastLoadedAt:     0,
        lastLoadedIv:     null,
    };

    // 🜂 CLIENT-SIDE CACHE — instant timeframe switch
    const candleCache = new Map();  // interval -> { data, ts }

    const el = {
        chart:      document.getElementById('chart'),
        status:     document.getElementById('chartStatus'),
        countdown:  document.getElementById('countdown'),
        price:      document.getElementById('liveBtcPrice'),
        priceDelta: document.getElementById('priceDelta'),
        pricePulse: document.getElementById('pricePulse'),
        connBadge:  document.getElementById('connBadge'),
        connDot:    document.getElementById('connDot'),
        connText:   document.getElementById('connText'),
        panel:      document.getElementById('chartPanel'),
        crosshair:  document.getElementById('crosshairPanel'),
        perf:       document.getElementById('perfBadge'),
    };

    // ═══════════════════════════════════════════════════════════
    //  HELPERS
    // ═══════════════════════════════════════════════════════════
    const setStatus = (msg, isErr = false) => {
        if (!el.status) return;
        el.status.textContent = msg;
        el.status.style.color = isErr ? '#EF5350' : '#D4AF37';
    };

    const setPerf = (msg) => {
        if (!el.perf) return;
        el.perf.textContent = msg;
        el.perf.classList.remove('hidden');
    };

    const setConnection = (mode) => {
        const map = {
            live:         { color: 'bg-green-400',  badge: 'bg-green-500/20 text-green-300',  label: 'LIVE' },
            connecting:   { color: 'bg-yellow-400', badge: 'bg-yellow-500/20 text-yellow-300', label: 'CONNECTING' },
            reconnecting: { color: 'bg-orange-400', badge: 'bg-orange-500/20 text-orange-300', label: 'RECONNECTING' },
            offline:      { color: 'bg-red-500',    badge: 'bg-red-500/20 text-red-300',       label: 'OFFLINE' },
        };
        const s = map[mode] || map.connecting;
        el.connDot?.classList.remove('bg-gray-400','bg-green-400','bg-yellow-400','bg-orange-400','bg-red-500');
        el.connDot?.classList.add(s.color);
        el.connBadge?.classList.remove('bg-gray-500/30','bg-green-500/20','bg-yellow-500/20','bg-orange-500/20','bg-red-500/20');
        el.connBadge?.classList.add(...s.badge.split(' '));
        if (el.connText) el.connText.textContent = s.label;
    };

    async function fetchJson(url, timeoutMs) {
        const controller = new AbortController();
        const timer = setTimeout(() => controller.abort(), timeoutMs);
        try {
            const res = await fetch(url, {
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'Sec-CH-UA-Mobile': IS_MOBILE ? '?1' : '?0',
                },
                credentials: 'same-origin',
                signal: controller.signal,
                cache: 'no-store',
            });
            if (res.status === 304) return '304';
            if (!res.ok) throw new Error(`HTTP ${res.status}`);
            return await res.json();
        } finally {
            clearTimeout(timer);
        }
    }

    // ═══════════════════════════════════════════════════════════
    //  CHART
    // ═══════════════════════════════════════════════════════════
    function initChart() {
        if (!el.chart || typeof klinecharts === 'undefined') {
            setStatus('⚠️ Chart library failed to load — check /js/klinecharts.min.js', true);
            setConnection('offline');
            return;
        }

        state.chart = klinecharts.init(el.chart);

        // 🜂 PERFORMANCE-MODE STYLES
        state.chart.setStyles({
            grid: {
                show: !IS_MOBILE,  // 🜂 No grid on mobile (faster)
                horizontal: { color: '#F1F5F9' },
                vertical:   { color: '#F1F5F9' },
            },
            candle: {
                bar: {
                    upColor: '#10B981', downColor: '#EF4444',
                    upBorderColor: '#10B981', downBorderColor: '#EF4444',
                    upWickColor: '#10B981', downWickColor: '#EF4444',
                },
                priceMark: {
                    last: { show: true, upColor: '#10B981', downColor: '#EF4444', text: { color: '#FFFFFF' } },
                    // 🜂 Hide high/low marks — saves 2 draws per candle
                    high: { show: false },
                    low: { show: false },
                },
                // 🜂 Disable the tooltip animations (faster hover)
                tooltip: { showRule: 'none' },
            },
            xAxis: {
                axisLine: { color: '#CBD5E1' }, tickLine: { color: '#CBD5E1' }, tickText: { color: '#475569' },
            },
            yAxis: {
                axisLine: { color: '#CBD5E1' }, tickLine: { color: '#CBD5E1' }, tickText: { color: '#475569' },
            },
        });

        // 🜂 DEBOUNCED RESIZE
        let resizeTimer = null;
        const onResize = () => {
            if (resizeTimer) clearTimeout(resizeTimer);
            resizeTimer = setTimeout(() => {
                if (state.chart && el.chart) {
                    state.chart.resize(el.chart.clientWidth, el.chart.clientHeight);
                }
            }, CONFIG.resizeDebounceMs);
        };
        window.addEventListener('resize', onResize);
        window.addEventListener('orientationchange', onResize);

        // 🜂 CROSSHAIR — hidden on mobile touch by default
        if (!IS_MOBILE) {
            try {
                state.chart.subscribeAction('onCrosshairChange', (data) => {
                    if (!data || !data.kLineData) {
                        el.crosshair?.classList.add('hidden');
                        return;
                    }
                    const k = data.kLineData;
                    const time = new Date(k.timestamp).toLocaleString('en-KE', { timeZone: CONFIG.timezone });
                    el.crosshair.innerHTML =
                        `<span class="text-gold">${time}</span> · ` +
                        `O ${Number(k.open).toLocaleString()} · ` +
                        `H ${Number(k.high).toLocaleString()} · ` +
                        `L ${Number(k.low).toLocaleString()} · ` +
                        `C <span class="${k.close >= k.open ? 'text-green-400' : 'text-red-400'}">${Number(k.close).toLocaleString()}</span>`;
                    el.crosshair.classList.remove('hidden');
                });
            } catch (e) { /* optional */ }
        }

        // Initial size
        state.chart.resize(el.chart.clientWidth, el.chart.clientHeight);

        loadCandles();
        startTimers();
        wireWebSocket();
    }

    // ═══════════════════════════════════════════════════════════
    //  CANDLE LOADING — cache-aware
    // ═══════════════════════════════════════════════════════════
    async function loadCandles(force = false) {
        const iv = state.currentInterval;
        const cached = candleCache.get(iv);
        const now = Date.now();

        // 🜂 INSTANT: serve from cache if fresh (< 25s)
        if (!force && cached && (now - cached.ts < CONFIG.cacheTtlMs)) {
            applyCandles(cached.data, iv, false);
            setStatus(`⚡ ${cached.data.length} candles (cache) · ${iv}`);
            return;
        }

        // 🜂 SHOW STALE: show cached data immediately while fetching fresh
        if (cached) {
            applyCandles(cached.data, iv, false);
            setStatus(`↻ Refreshing ${iv}…`);
        } else {
            setConnection('connecting');
            setStatus(`Fetching ${iv}…`);
        }

        try {
            const t0 = performance.now();
            const raw = await fetchJson(`/trading/candles/${iv}`, CONFIG.fetchTimeoutMs);

            // 🜂 304 — server says "nothing changed"
            if (raw === '304' && cached) {
                candleCache.set(iv, { data: cached.data, ts: now });
                setStatus(`✅ ${cached.data.length} candles (304) · ${iv}`);
                setConnection('live');
                return;
            }

            if (!Array.isArray(raw) || raw.length === 0) {
                setStatus(`⚠️ No candle data for ${iv}`, true);
                scheduleRetry('empty data');
                return;
            }

            const mapped = raw.map(c => {
                const t = c.time ?? c.open_time;
                if (!t) return null;
                const ts = typeof t === 'number'
                    ? (t > 1e12 ? t : t * 1000)
                    : new Date(String(t).includes('T') ? t : String(t).replace(' ', 'T')).getTime();
                if (!Number.isFinite(ts)) return null;
                return {
                    timestamp: ts,
                    open:   parseFloat(c.open),
                    high:   parseFloat(c.high),
                    low:    parseFloat(c.low),
                    close:  parseFloat(c.close),
                    volume: parseFloat(c.volume || 0),
                };
            }).filter(Boolean).sort((a, b) => a.timestamp - b.timestamp);

            if (!mapped.length) {
                setStatus('⚠️ Candle data malformed', true);
                scheduleRetry('malformed');
                return;
            }

            // 🜂 UPDATE CACHE
            candleCache.set(iv, { data: mapped, ts: now });

            // 🜂 APPLY
            applyCandles(mapped, iv, true);

            const t1 = performance.now();
            setPerf(`${Math.round(t1 - t0)}ms`);

            state.candleRetries = 0;
            setConnection('live');
            setStatus(`✅ ${mapped.length} candles · ${iv} · ${new Date().toLocaleTimeString('en-KE')}`);

        } catch (e) {
            const isAbort = e.name === 'AbortError';
            const reason = isAbort ? 'Server slow' : e.message;
            setStatus(`⚠️ ${reason}`, true);
            scheduleRetry(reason);
        }
    }

    function applyCandles(data, iv, scrollToRight) {
        if (!state.chart) return;
        const isSameInterval = state.lastLoadedIv === iv;

        state.chart.applyNewData(data);

        // 🜂 Only scroll to right edge on first load or interval switch
        // Don't yank user back if they've scrolled left to inspect history
        if (!isSameInterval || scrollToRight) {
            state.chart.scrollToRealTime();
        }

        state.lastLoadedIv = iv;
        state.lastLoadedAt = Date.now();

        // 🜂 Sync header price
        const last = data[data.length - 1].close;
        if (el.price && last) {
            el.price.textContent = 'KES ' + last.toLocaleString('en-KE', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        }
    }

    function scheduleRetry(reason) {
        state.candleRetries++;
        if (state.candleRetries > CONFIG.maxRetries) {
            setConnection('offline');
            setStatus(`❌ Gave up after ${CONFIG.maxRetries} attempts (${reason})`, true);
            return;
        }
        const backoff = Math.min(
            CONFIG.backoffMax,
            CONFIG.backoffBase * Math.pow(2, Math.min(state.candleRetries - 1, 4))
        );
        setConnection('reconnecting');
        setTimeout(() => loadCandles(true), backoff);
    }

    // ═══════════════════════════════════════════════════════════
    //  TIMERS
    // ═══════════════════════════════════════════════════════════
    function startTimers() {
        stopTimers();
        if (state.paused) return;

        state.candleTimer = setInterval(() => loadCandles(), CONFIG.candleRefreshMs);
        state.priceTimer  = setInterval(refreshPrice, CONFIG.priceRefreshMs);
        startCountdown();
    }

    function stopTimers() {
        if (state.candleTimer)    { clearInterval(state.candleTimer);    state.candleTimer = null; }
        if (state.priceTimer)     { clearInterval(state.priceTimer);     state.priceTimer = null; }
        if (state.countdownTimer) { clearInterval(state.countdownTimer); state.countdownTimer = null; }
        if (el.countdown) el.countdown.textContent = '';
    }

    function startCountdown() {
        if (state.countdownTimer) clearInterval(state.countdownTimer);
        const cycleMs = CONFIG.candleRefreshMs;
        let elapsed = 0;
        state.countdownTimer = setInterval(() => {
            elapsed += 500;
            const remaining = Math.max(0, cycleMs - elapsed);
            if (el.countdown) el.countdown.textContent = `· refresh in ${(remaining / 1000).toFixed(0)}s`;
            if (elapsed >= cycleMs) elapsed = 0;
        }, 500);
    }

    // ═══════════════════════════════════════════════════════════
    //  PRICE REFRESH (fallback if WS is down)
    // ═══════════════════════════════════════════════════════════
    async function refreshPrice() {
        try {
            const data = await fetchJson('/trading/price', 8000);
            if (data && data.price_kes) {
                updateHeaderPrice(data.price_kes);
            }
        } catch (e) {
            // silent — WS is the primary path
        }
    }

    function updateHeaderPrice(kes) {
        if (!el.price || !kes) return;
        const prev = state.lastPrice;
        el.price.textContent = 'KES ' + Number(kes).toLocaleString('en-KE', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

        // 🜂 Pulse indicator
        if (el.pricePulse) {
            el.pricePulse.style.opacity = '1';
            setTimeout(() => { el.pricePulse.style.opacity = '0'; }, 400);
        }

        if (prev && prev !== kes) {
            const delta = kes - prev;
            const pct = ((delta / prev) * 100).toFixed(2);
            const up = delta > 0;
            el.price.style.color = up ? '#10B981' : '#EF4444';
            setTimeout(() => { el.price.style.color = '#D4AF37'; }, 800);
            if (el.priceDelta) {
                el.priceDelta.textContent = `${up ? '▲' : '▼'} ${Math.abs(delta).toLocaleString()} (${pct}%)`;
                el.priceDelta.style.color = up ? '#10B981' : '#EF4444';
            }
        }
        state.lastPrice = kes;
    }

    // ═══════════════════════════════════════════════════════════
    //  WEBSOCKET — live push (instant price)
    // ═══════════════════════════════════════════════════════════
    function wireWebSocket() {
        if (typeof window.Echo === 'undefined') {
            console.log('[WS] Echo not loaded — using polling only');
            return;
        }

        try {
            // 🜂 CHANNEL: matches BtcPriceUpdated::broadcastOn() → 'trading'
            // 🜂 EVENT:   matches BtcPriceUpdated::broadcastAs() → 'BtcPriceUpdated' (dot prefix)
            // 🜂 FIELDS:  price_kes, price_usd, recorded_at
            window.Echo.channel('trading')
                .listen('.BtcPriceUpdated', (e) => {
                    const kes = Number(e?.price_kes ?? 0);
                    const usd = Number(e?.price_usd ?? 0);

                    if (!Number.isFinite(kes) || kes <= 0) {
                        console.warn('[WS] Invalid price payload', e);
                        return;
                    }

                    updateHeaderPrice(kes);

                    // 🜂 Invalidate candle cache so next poll fetches the new candle
                    candleCache.delete(state.currentInterval);

                    console.log('[WS] Live price push:', { kes, usd, at: e.recorded_at });
                })
                .error((err) => {
                    console.warn('[WS] Channel error:', err);
                });

            console.log('[WS] Subscribed to trading channel, awaiting BtcPriceUpdated events');

            console.log('[WS] Subscribed to btc-price channel');
        } catch (e) {
            console.warn('[WS] Subscription failed:', e.message);
        }
    }

    // ═══════════════════════════════════════════════════════════
    //  TIMEFRAME SWITCH — instant (cache first)
    // ═══════════════════════════════════════════════════════════
    window.changeTimeframe = function (interval) {
        if (!interval || interval === state.currentInterval) return;

        state.currentInterval = interval;
        state.candleRetries = 0;

        document.querySelectorAll('.interval-btn').forEach(btn => {
            btn.classList.toggle('active', btn.dataset.interval === interval);
        });

        // 🜂 INSTANT: cached data shows immediately, then refetches
        const cached = candleCache.get(interval);
        if (cached) {
            applyCandles(cached.data, interval, true);
            setStatus(`⚡ ${cached.data.length} candles (cached) · ${interval}`);
        }

        loadCandles();
    };

    // ═══════════════════════════════════════════════════════════
    //  INDICATORS
    // ═══════════════════════════════════════════════════════════
    const INDICATOR_PARAMS = {
        MA:   [{ calcParams: [5, 10, 30, 60] }],
        EMA:  [{ calcParams: [6, 12, 20] }],
        BOLL: [{ calcParams: [20, 2] }],
        MACD: [{ calcParams: [12, 26, 9] }],
        RSI:  [{ calcParams: [6, 12, 24] }],
        KDJ:  [{ calcParams: [9, 3, 3] }],
        OBV:  [{ calcParams: [30] }],
    };

    window.toggleIndicator = function (name) {
        if (!state.chart) { setStatus('⚠️ Chart not ready', true); return; }
        const btn = document.querySelector(`.indicator-btn[data-ind="${name}"]`);
        const existing = state.activeIndicators[name];

        if (existing) {
            state.chart.removeIndicator('candle_pane', existing);
            delete state.activeIndicators[name];
            btn?.classList.remove('active');
            return;
        }

        try {
            const id = state.chart.createIndicator(name, false, { id: 'candle_pane' }, INDICATOR_PARAMS[name] || [{}]);
            if (id) {
                state.activeIndicators[name] = id;
                btn?.classList.add('active');
            }
        } catch (e) {
            setStatus(`⚠️ ${name}: ${e.message}`, true);
        }
    };

    // ═══════════════════════════════════════════════════════════
    //  UI CONTROLS
    // ═══════════════════════════════════════════════════════════
    window.toggleFullscreen = function () {
        if (!state.isFullscreen) {
            el.panel?.classList.add('fixed','inset-0','z-50','p-6','overflow-auto');
            el.panel?.classList.remove('card-golden');
            state.isFullscreen = true;
        } else {
            el.panel?.classList.remove('fixed','inset-0','z-50','p-6','overflow-auto');
            el.panel?.classList.add('card-golden');
            state.isFullscreen = false;
        }
        setTimeout(() => {
            if (state.chart && el.chart) {
                state.chart.resize(el.chart.clientWidth, state.isFullscreen ? window.innerHeight - 120 : 450);
            }
        }, 100);
    };

    window.screenshotChart = function () {
        if (!state.chart) return;
        try {
            const url = state.chart.getConvertPictureUrl(true, 'png');
            const a = document.createElement('a');
            a.href = url;
            a.download = `racksephnox-chart-${Date.now()}.png`;
            a.click();
        } catch (e) { setStatus('⚠️ Screenshot failed', true); }
    };

    window.resetZoom = function () {
        candleCache.delete(state.currentInterval);
        loadCandles(true);
    };

    document.addEventListener('keydown', (e) => {
        if (['INPUT','TEXTAREA','SELECT'].includes(document.activeElement?.tagName)) return;
        if (e.ctrlKey || e.metaKey || e.altKey) return;
        const map = { '1':'1m', '2':'5m', '3':'15m', '4':'1h', '5':'4h', '6':'1d' };
        if (map[e.key]) { window.changeTimeframe(map[e.key]); return; }
        const k = e.key.toLowerCase();
        if (k === 'f') window.toggleFullscreen();
        if (k === 's') window.screenshotChart();
        if (k === 'r') window.resetZoom();
    });

    function bindTabs() {
        const buyTab  = document.getElementById('buyTab');
        const sellTab = document.getElementById('sellTab');
        const buyForm = document.getElementById('buyForm');
        const sellForm= document.getElementById('sellForm');

        buyTab?.addEventListener('click', () => {
            buyForm?.classList.remove('hidden');
            sellForm?.classList.add('hidden');
            buyTab.classList.remove('bg-green-500/10','text-green-400/60');
            buyTab.classList.add('bg-green-500/25','text-green-400');
            sellTab.classList.remove('bg-red-500/25','text-red-400');
            sellTab.classList.add('bg-red-500/10','text-red-400/60');
        });
        sellTab?.addEventListener('click', () => {
            sellForm?.classList.remove('hidden');
            buyForm?.classList.add('hidden');
            sellTab.classList.remove('bg-red-500/10','text-red-400/60');
            sellTab.classList.add('bg-red-500/25','text-red-400');
            buyTab.classList.remove('bg-green-500/25','text-green-400');
            buyTab.classList.add('bg-green-500/10','text-green-400/60');
        });
    }

    function bindOrderTypeSelects() {
        document.querySelectorAll('.order-type-select').forEach(sel => {
            sel.addEventListener('change', function () {
                const form = this.closest('form');
                if (!form) return;
                const show = ['limit','stop'].includes(this.value);
                form.querySelectorAll('.limit-fields').forEach(el => el.classList.toggle('hidden', !show));
            });
        });
    }

    // 🜂 PAGE VISIBILITY
    document.addEventListener('visibilitychange', () => {
        if (document.hidden) {
            state.paused = true;
            stopTimers();
            setStatus('Paused — tab in background');
        } else {
            state.paused = false;
            setConnection('connecting');
            loadCandles();
            refreshPrice();
            startTimers();
        }
    });

    // ═══════════════════════════════════════════════════════════
    //  BOOT
    // ═══════════════════════════════════════════════════════════
    document.addEventListener('DOMContentLoaded', () => {
        setConnection('connecting');
        bindTabs();
        bindOrderTypeSelects();

        let attempts = 0;
        const boot = () => {
            if (typeof klinecharts !== 'undefined') {
                initChart();
                return;
            }
            if (++attempts > 20) {
                setStatus('⚠️ Chart library unavailable — verify /js/klinecharts.min.js', true);
                setConnection('offline');
                return;
            }
            setTimeout(boot, 200);
        };
        boot();
    });

    // Active-button style
    const style = document.createElement('style');
    style.textContent = `
        .interval-btn.active, .indicator-btn.active {
            background: rgba(212, 175, 55, 0.3);
            color: #FFD700;
            border-color: #D4AF37;
            box-shadow: 0 0 8px rgba(212, 175, 55, 0.3);
        }
        #liveBtcPrice { transition: color 0.2s ease; display: inline-block; }
        #pricePulse { transition: opacity 0.3s ease; }
        #chart canvas { image-rendering: -webkit-optimize-contrast; }
    `;
    document.head.appendChild(style);
})();
</script>
@endsection

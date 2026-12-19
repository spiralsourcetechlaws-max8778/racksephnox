<?php

namespace App\Http\Controllers\Api;

use App\Events\Ussd\SessionEnded;
use App\Events\Ussd\SessionStarted;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\UssdLog;
use App\Services\Ussd\Flows\AbstractFlow;
use App\Services\Ussd\Flows\BalanceFlow;
use App\Services\Ussd\Flows\DepositFlow;
use App\Services\Ussd\Flows\InvestFlow;
use App\Services\Ussd\Flows\RegisterFlow;
use App\Services\Ussd\Flows\WithdrawFlow;
use App\Services\Ussd\UssdContext;
use App\Services\Ussd\UssdResponse;
use App\Services\Ussd\UssdSessionManager;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class UssdController extends Controller
{
    public function __construct(
        private UssdSessionManager $sessionManager,
        private RegisterFlow $registerFlow,
        private BalanceFlow $balanceFlow,
        private DepositFlow $depositFlow,
        private WithdrawFlow $withdrawFlow,
        private InvestFlow $investFlow,
    ) {}

    // ════════════════════════════════════════════════════════════
    //  MAIN ENTRY POINT
    // ════════════════════════════════════════════════════════════
    public function handle(Request $request)
    {
        $startedAt = microtime(true);

        $sessionId   = (string) $request->input('sessionId', 'unknown');
        $phoneNumber = (string) $request->input('phoneNumber', '');
        $text        = (string) $request->input('text', '');

        try {
            // 1. Session (create-or-touch, atomic)
            $session = $this->sessionManager->findOrCreate($sessionId, $phoneNumber);

            // 2. User lookup (preserved from prior behavior)
            $normalizedPhone = substr(preg_replace('/[^0-9]/', '', $phoneNumber), -9);
            $user = User::where('phone', 'like', "%{$normalizedPhone}")->first();

            // Link user to session on first authenticated request (audit helper)
            if ($user && !$session->user_id) {
                $session->user_id = $user->id;
                $session->saveQuietly();
            }

            // SessionStarted — first activity in a fresh session (no flow, no prior result)
            if (!$session->flow && !$session->result && $session->last_activity_at
                && $session->last_activity_at->gt(now()->subSeconds(2))) {
                event(new SessionStarted($sessionId, $phoneNumber, $user?->id));
            }

            // 3. Build context + retry-cache check
            $ctx = UssdContext::build($session, $user, $text);
            $response = $ctx->cachedResponseFor($text);

            // 4. Cache miss → enter the DB-locked flow dispatch
            if (!$response) {
                $response = $this->sessionManager->withLock(
                    $sessionId,
                    function ($lockedSession) use ($text, $user) {
                        $ctx = UssdContext::build($lockedSession, $user, $text);

                        if ($lockedSession->flow) {
                            $flow     = $this->resolveFlow($lockedSession->flow);
                            $response = $flow->input($ctx, $ctx->currentSegment);
                        } else {
                            $response = $this->dispatchRoot($ctx, $text);
                        }

                        $ctx->recordInputAndResponse($text, $response);
                        $this->sessionManager->save($ctx, $response);

                        return $response;
                    }
                );

                if ($response->isEnd()) {
                    event(new SessionEnded(
                        $sessionId,
                        $phoneNumber,
                        $user?->id,
                        'completed',
                        (int) round((microtime(true) - $startedAt) * 1000),
                    ));
                }
            }

            // 5. Audit log (every interaction, cache hit or miss)
            $this->logInteraction($sessionId, $phoneNumber, $text, $response, $startedAt);

            return $response->toHttpResponse();
        } catch (\RuntimeException $e) {
            // Session-level error (hijack, expired, unknown flow)
            Log::warning('USSD session error', [
                'session_id' => $sessionId,
                'error'      => $e->getMessage(),
            ]);
            return UssdResponse::end('Your session is busy. Please dial again.')->toHttpResponse();
        } catch (\Throwable $e) {
            Log::error('USSD unhandled error', [
                'session_id' => $sessionId,
                'error'      => $e->getMessage(),
            ]);
            return UssdResponse::end('Service temporarily unavailable. Please try again.')
                ->toHttpResponse();
        }
    }

    // ════════════════════════════════════════════════════════════
    //  EVENTS WEBHOOK (unchanged behavior, kept for compat)
    // ════════════════════════════════════════════════════════════
    public function handleEvent(Request $request)
    {
        try {
            $payload = $request->all();

            if (!empty($payload['sessionId'])) {
                UssdLog::where('session_id', $payload['sessionId'])
                    ->latest()
                    ->limit(1)
                    ->update([
                        'action' => sprintf(
                            'ENDED:%s|dur=%sms|cost=%s',
                            $payload['status'] ?? 'unknown',
                            $payload['durationInMillis'] ?? '0',
                            $payload['amount'] ?? '0'
                        ),
                    ]);
            }

            Log::info('USSD session event', $payload);
        } catch (\Throwable $e) {
            Log::error('USSD event handler failed', ['error' => $e->getMessage()]);
        }

        return response('OK', 200)->header('Content-Type', 'text/plain');
    }

    // ════════════════════════════════════════════════════════════
    //  HEALTH (GET /api/health/ussd)
    // ════════════════════════════════════════════════════════════
    public function health()
    {
        $checks = [];

        try {
            DB::select('SELECT 1');
            $checks['db'] = 'ok';
        } catch (\Throwable $e) {
            $checks['db'] = 'fail';
        }

        $cacheDriver = config('cache.default');
        $checks['cache_driver']       = $cacheDriver;
        $checks['cache_lock_capable'] = in_array($cacheDriver, ['redis', 'database', 'memcached'], true);

        $checks['at_username_set'] = !empty(config('services.africastalking.username'));
        $checks['at_api_key_set']  = !empty(config('services.africastalking.api_key'));

        $checks['ussd_sessions_table']      = Schema::hasTable('ussd_sessions');
        $checks['ussd_operations_table']    = Schema::hasTable('ussd_operations');
        $checks['ussd_pin_failures_table']  = Schema::hasTable('ussd_pin_failures');
        $checks['ussd_logs_has_new_columns'] =
            Schema::hasColumn('ussd_logs', 'flow')
            && Schema::hasColumn('ussd_logs', 'duration_ms')
            && Schema::hasColumn('ussd_logs', 'result');

        $healthy = $checks['db'] === 'ok'
            && $checks['ussd_sessions_table']
            && $checks['ussd_operations_table']
            && $checks['ussd_pin_failures_table'];

        return response()->json([
            'healthy'   => $healthy,
            'checks'    => $checks,
            'timestamp' => now()->toIso8601String(),
        ], $healthy ? 200 : 503);
    }

    // ════════════════════════════════════════════════════════════
    //  ROOT DISPATCH (no active flow)
    // ════════════════════════════════════════════════════════════
    private function dispatchRoot(UssdContext $ctx, string $text): UssdResponse
    {
        // First dial
        if ($text === '') {
            return UssdResponse::con(
                "Welcome to Racksephnox.\n"
                . "1. Proceed to Racksephnox\n"
                . '2. Exit'
            );
        }

        $segments = explode('*', $text);

        if ($segments[0] === '2') {
            return UssdResponse::end('Thank you for choosing Racksephnox. Goodbye!');
        }

        if ($segments[0] !== '1') {
            return UssdResponse::end('Invalid selection.');
        }

        $afterProceed = array_slice($segments, 1);
        $level        = count($afterProceed);

        // text = "1" — after the initial Proceed, show menu or register prompt
        if ($level === 0) {
            if (!$ctx->user) {
                return UssdResponse::con("You are not registered.\n1. Register\n2. Exit");
            }
            return $this->showMainMenu($ctx->user);
        }

        $choice = $afterProceed[0];

        if ($ctx->user) {
            return $this->dispatchAuthMenu($ctx, $choice);
        }
        return $this->dispatchGuestMenu($ctx, $choice);
    }

    private function showMainMenu(User $user): UssdResponse
    {
        $firstName = explode(' ', trim($user->name))[0] ?: 'User';
        return UssdResponse::con(
            "Welcome {$firstName}.\n"
            . "1. Check Balance\n"
            . "2. Deposit\n"
            . "3. Withdraw\n"
            . "4. Invest RX\n"
            . '5. Exit'
        );
    }

    private function dispatchGuestMenu(UssdContext $ctx, string $choice): UssdResponse
    {
        if ($choice === '2') {
            return UssdResponse::end('Thank you for your time.');
        }
        if ($choice !== '1') {
            return UssdResponse::end('Invalid selection.');
        }
        return $this->registerFlow->enter($ctx);
    }

    private function dispatchAuthMenu(UssdContext $ctx, string $choice): UssdResponse
    {
        return match ($choice) {
            '1' => $this->balanceFlow->enter($ctx),
            '2' => $this->depositFlow->enter($ctx),
            '3' => $this->withdrawFlow->enter($ctx),
            '4' => $this->investFlow->enter($ctx),
            '5' => UssdResponse::end('Thank you for choosing Racksephnox.'),
            default => UssdResponse::end('Invalid selection.'),
        };
    }

    private function resolveFlow(string $name): AbstractFlow
    {
        return match ($name) {
            'register' => $this->registerFlow,
            'balance'  => $this->balanceFlow,
            'deposit'  => $this->depositFlow,
            'withdraw' => $this->withdrawFlow,
            'invest'   => $this->investFlow,
            default    => throw new \RuntimeException("Unknown USSD flow: {$name}"),
        };
    }

    // ════════════════════════════════════════════════════════════
    //  AUDIT LOG
    // ════════════════════════════════════════════════════════════
    private function logInteraction(
        string $sessionId,
        string $phoneNumber,
        string $text,
        UssdResponse $response,
        float $startedAt
    ): void {
        try {
            UssdLog::create([
                'session_id'   => $sessionId,
                'phone_number' => $phoneNumber,
                'text_input'   => $text,
                'response'     => $response->body(),
                'duration_ms'  => (int) round((microtime(true) - $startedAt) * 1000),
                'result'       => $response->isEnd() ? 'ended' : 'continued',
            ]);
        } catch (\Throwable $e) {
            Log::error('USSD audit log failed', ['error' => $e->getMessage()]);
        }
    }
}

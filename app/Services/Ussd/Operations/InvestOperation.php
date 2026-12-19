<?php

namespace App\Services\Ussd\Operations;

use App\Models\UssdOperation;
use App\Services\MachineService;
use App\Services\Ussd\OperationResult;
use App\Services\Ussd\UssdContext;
use App\Services\Ussd\UssdPinVerifier;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Execute a machine investment from USSD.
 *
 * Delegates the heavy lifting to MachineService::invest() (already
 * transactional with lockForUpdate from Phase 1). This operation
 * adds the USSD-specific concerns on top:
 *   - PIN gate (rate-limited)
 *   - Idempotency (session+type+params → same operation)
 *   - Structured OperationResult for the flow layer
 *
 * Nested DB::transaction: Laravel uses savepoints here, so if the outer
 * transaction rolls back, the inner (MachineService) work rolls back too.
 */
class InvestOperation
{
    public function __construct(
        private UssdPinVerifier $pinVerifier,
        private MachineService $machineService,
    ) {}

    public function run(
        UssdContext $ctx,
        string $machineCode,
        int $vipLevel,
        float $amount,
        string $pin
    ): OperationResult {
        $user = $ctx->user;
        if (!$user) {
            return OperationResult::failure('You are not registered.', 'not_registered');
        }

        $pinResult = $this->pinVerifier->verify($user, $pin);
        if (!$pinResult->isOk()) {
            return OperationResult::failure($pinResult->userMessage, $pinResult->errorCode);
        }

        $key = UssdOperation::makeKey($ctx->sessionId, 'invest', [
            'machine' => $machineCode,
            'vip'     => $vipLevel,
            'amount'  => $amount,
        ]);

        try {
            return DB::transaction(function () use ($ctx, $user, $machineCode, $vipLevel, $amount, $key) {
                $existing = UssdOperation::completed($key);
                if ($existing) {
                    $payload = $existing->result_payload ?? [];
                    return OperationResult::success(
                        $payload['user_message'] ?? 'Investment already confirmed.',
                        $payload
                    );
                }

                $machine = $this->machineService->getMachineByCode($machineCode);
                $investment = $this->machineService->invest($user, $machine, $vipLevel, $amount);

                $daily = (float) $investment->daily_profit;

                $msg = "Success!\n" .
                       'Invested KES ' . number_format($amount, 2) . " in {$machineCode} VIP{$vipLevel}.\n" .
                       'Daily profit: KES ' . number_format($daily, 2);

                $payload = [
                    'investment_id' => $investment->id,
                    'machine_code'  => $machineCode,
                    'vip_level'     => $vipLevel,
                    'daily_profit'  => $daily,
                    'user_message'  => $msg,
                ];

                UssdOperation::create([
                    'idempotency_key' => $key,
                    'session_id'      => $ctx->sessionId,
                    'operation_type'  => 'invest',
                    'user_id'         => $user->id,
                    'amount'          => $amount,
                    'result_payload'  => $payload,
                    'status'          => 'completed',
                ]);

                return OperationResult::success($msg, $payload);
            });
        } catch (RuntimeException $e) {
            // MachineService throws RuntimeException for business errors:
            // not active, min/max violation, insufficient balance, missing wallet.
            // These are user-facing, not internal failures — pass through.
            return OperationResult::failure($e->getMessage(), 'invest_business_error');
        } catch (\Throwable $e) {
            Log::error('USSD invest operation failed', [
                'error'      => $e->getMessage(),
                'session_id' => $ctx->sessionId,
                'machine'    => $machineCode,
                'vip'        => $vipLevel,
                'amount'     => $amount,
            ]);
            return OperationResult::failure('Investment failed. Please try again later.', 'invest_error');
        }
    }
}

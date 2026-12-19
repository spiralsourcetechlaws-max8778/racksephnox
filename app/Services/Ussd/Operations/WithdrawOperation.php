<?php

namespace App\Services\Ussd\Operations;

use App\Models\User;
use App\Models\UssdOperation;
use App\Models\WithdrawalRequest;
use App\Services\Ussd\OperationResult;
use App\Services\Ussd\UssdContext;
use App\Services\Ussd\UssdPinVerifier;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Create a withdrawal request from USSD.
 *
 * Idempotent + PIN-gated + balance re-checked under lock.
 * NOTE: Withdrawal requests are pending — the wallet is NOT debited here.
 * That matches the existing web flow; admin approval debits later.
 * We preserve that behavior — the balance check is a sanity gate, not a
 * reservation. Multiple concurrent pending requests are a business issue
 * that the admin-approval workflow handles.
 */
class WithdrawOperation
{
    public function __construct(private UssdPinVerifier $pinVerifier) {}

    public function run(UssdContext $ctx, float $amount, string $pin): OperationResult
    {
        $user = $ctx->user;
        if (!$user) {
            return OperationResult::failure('You are not registered.', 'not_registered');
        }

        // PIN verification happens OUTSIDE the transaction so failure records
        // persist even if the operation later rolls back.
        $pinResult = $this->pinVerifier->verify($user, $pin);
        if (!$pinResult->isOk()) {
            return OperationResult::failure($pinResult->userMessage, $pinResult->errorCode);
        }

        $key = UssdOperation::makeKey($ctx->sessionId, 'withdraw', ['amount' => $amount]);

        try {
            return DB::transaction(function () use ($ctx, $user, $amount, $key) {
                $existing = UssdOperation::completed($key);
                if ($existing) {
                    $payload = $existing->result_payload ?? [];
                    return OperationResult::success(
                        $payload['user_message'] ?? 'Withdrawal already processed.',
                        $payload
                    );
                }

                $lockedUser = User::whereKey($user->id)->lockForUpdate()->firstOrFail();

                // Re-check balance under the lock — authoritative, not cached.
                $balance = (float) ($lockedUser->wallet?->balance ?? 0);
                if ($amount > $balance) {
                    return OperationResult::failure(
                        'Insufficient funds. Your balance: KES ' . number_format($balance, 2),
                        'insufficient_funds'
                    );
                }

                $withdrawal = WithdrawalRequest::create([
                    'user_id'     => $lockedUser->id,
                    'amount'      => $amount,
                    'phone'       => $ctx->phoneNumber,
                    'status'      => 'pending',
                    'admin_notes' => 'Requested via USSD (method: mpesa)',
                ]);

                $msg = 'Withdrawal of KES ' . number_format($amount, 2) . ' is being processed.';

                $payload = [
                    'withdrawal_id' => $withdrawal->id,
                    'user_message'  => $msg,
                ];

                UssdOperation::create([
                    'idempotency_key' => $key,
                    'session_id'      => $ctx->sessionId,
                    'operation_type'  => 'withdraw',
                    'user_id'         => $lockedUser->id,
                    'amount'          => $amount,
                    'result_payload'  => $payload,
                    'status'          => 'completed',
                ]);

                return OperationResult::success($msg, $payload);
            });
        } catch (\Throwable $e) {
            Log::error('USSD withdraw operation failed', [
                'error'      => $e->getMessage(),
                'session_id' => $ctx->sessionId,
                'amount'     => $amount,
            ]);
            return OperationResult::failure('Withdrawal failed. Please try again later.', 'withdraw_error');
        }
    }
}

<?php

namespace App\Services\Ussd\Operations;

use App\Models\DepositRequest;
use App\Models\User;
use App\Models\UssdOperation;
use App\Services\Ussd\OperationResult;
use App\Services\Ussd\UssdContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Create a deposit request from USSD.
 *
 * Idempotent: same session + same amount → same operation, only one
 * DepositRequest is ever created. Retries return the cached message.
 * Deposit requests are NOT debits — no balance check, no balance change.
 * Admin approves the request later.
 */
class DepositOperation
{
    public function run(UssdContext $ctx, float $amount): OperationResult
    {
        $user = $ctx->user;
        if (!$user) {
            return OperationResult::failure('You are not registered.', 'not_registered');
        }

        $key = UssdOperation::makeKey($ctx->sessionId, 'deposit', ['amount' => $amount]);

        try {
            return DB::transaction(function () use ($ctx, $user, $amount, $key) {
                // 1. Idempotency replay — if this exact op already completed,
                //    return its stored message without creating a second row.
                $existing = UssdOperation::completed($key);
                if ($existing) {
                    $payload = $existing->result_payload ?? [];
                    return OperationResult::success(
                        $payload['user_message'] ?? 'Deposit already received.',
                        $payload
                    );
                }

                // 2. Serialize concurrent retries on the user row.
                $lockedUser = User::whereKey($user->id)->lockForUpdate()->firstOrFail();

                // 3. Deterministic reference from session id — stable across
                //    retries so row-level duplicate check catches fast-path races
                //    even before the idempotency table has the record.
                $reference = 'USSD-' . substr(hash('sha256', $ctx->sessionId), 0, 12);

                $rowDupe = DepositRequest::where('transaction_reference', $reference)->first();
                if ($rowDupe) {
                    // Operation table missed (previous crash before UssdOperation
                    // was written), but the DepositRequest exists. Treat as done.
                    $payload = ['deposit_id' => $rowDupe->id];
                    $msg     = 'Deposit request of KES ' . number_format($amount, 2) . " received.\n" .
                               'You will receive an M-Pesa prompt shortly.';
                    $payload['user_message'] = $msg;

                    UssdOperation::create([
                        'idempotency_key' => $key,
                        'session_id'      => $ctx->sessionId,
                        'operation_type'  => 'deposit',
                        'user_id'         => $lockedUser->id,
                        'amount'          => $amount,
                        'result_payload'  => $payload,
                        'status'          => 'completed',
                    ]);

                    return OperationResult::success($msg, $payload);
                }

                // 4. Create the deposit request.
                $deposit = DepositRequest::create([
                    'user_id'               => $lockedUser->id,
                    'amount'                => $amount,
                    'phone_number'          => $ctx->phoneNumber,
                    'transaction_reference' => $reference,
                    'status'                => 'pending',
                    'admin_notes'           => 'Initiated via USSD (method: mpesa)',
                ]);

                $msg = 'Deposit request of KES ' . number_format($amount, 2) . " received.\n" .
                       'You will receive an M-Pesa prompt shortly.';

                $payload = [
                    'deposit_id'   => $deposit->id,
                    'user_message' => $msg,
                ];

                UssdOperation::create([
                    'idempotency_key' => $key,
                    'session_id'      => $ctx->sessionId,
                    'operation_type'  => 'deposit',
                    'user_id'         => $lockedUser->id,
                    'amount'          => $amount,
                    'result_payload'  => $payload,
                    'status'          => 'completed',
                ]);

                return OperationResult::success($msg, $payload);
            });
        } catch (\Throwable $e) {
            Log::error('USSD deposit operation failed', [
                'error'      => $e->getMessage(),
                'session_id' => $ctx->sessionId,
                'amount'     => $amount,
            ]);
            return OperationResult::failure('Deposit failed. Please try again later.', 'deposit_error');
        }
    }
}

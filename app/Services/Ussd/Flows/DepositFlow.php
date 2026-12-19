<?php
namespace App\Services\Ussd\Flows;
use App\Events\Ussd\OperationCompleted;
use App\Events\Ussd\OperationFailed;
use App\Services\Ussd\Operations\DepositOperation;
use App\Services\Ussd\UssdContext;
use App\Services\Ussd\UssdResponse;

class DepositFlow extends AbstractFlow
{
    public function __construct(private DepositOperation $operation) {}

    public function name(): string { return 'deposit'; }

    public function enter(UssdContext $ctx): UssdResponse
    {
        $ctx->setFlow($this->name());
        $ctx->setState('amount');
        return UssdResponse::con('Enter amount to deposit (Min KES 10):');
    }

    public function input(UssdContext $ctx, string $segment): UssdResponse
    {
        if ($ctx->state() !== 'amount') {
            return $this->finish($ctx, 'Invalid input.');
        }

        $amount = (float) $segment;
        if ($amount < 10) {
            return $this->finish($ctx, 'Minimum deposit is KES 10.');
        }
        if ($amount > 150000) {
            return $this->finish($ctx, 'Maximum deposit is KES 150,000.');
        }

        $result = $this->operation->run($ctx, $amount);

        if ($result->success) {
            event(new OperationCompleted(
                $ctx->sessionId, $ctx->user?->id, 'deposit', $amount, $result->data
            ));
        } else {
            event(new OperationFailed(
                $ctx->sessionId, $ctx->user?->id, 'deposit',
                $result->errorCode ?? 'unknown', $result->userMessage, $amount
            ));
        }

        return $this->finish($ctx, $result->userMessage);
    }
}

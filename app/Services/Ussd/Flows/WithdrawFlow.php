<?php
namespace App\Services\Ussd\Flows;
use App\Events\Ussd\OperationCompleted;
use App\Events\Ussd\OperationFailed;
use App\Services\Ussd\Operations\WithdrawOperation;
use App\Services\Ussd\UssdContext;
use App\Services\Ussd\UssdResponse;

class WithdrawFlow extends AbstractFlow
{
    public function __construct(private WithdrawOperation $operation) {}

    public function name(): string { return 'withdraw'; }

    public function enter(UssdContext $ctx): UssdResponse
    {
        $ctx->setFlow($this->name());
        $ctx->setState('amount');
        return UssdResponse::con('Enter amount to withdraw (Min KES 100):');
    }

    public function input(UssdContext $ctx, string $segment): UssdResponse
    {
        return match ($ctx->state()) {
            'amount' => $this->onAmount($ctx, $segment),
            'pin'    => $this->onPin($ctx, $segment),
            default  => $this->finish($ctx, 'Invalid input.'),
        };
    }

    private function onAmount(UssdContext $ctx, string $segment): UssdResponse
    {
        $amount = (float) $segment;
        if ($amount < 100) {
            return $this->finish($ctx, 'Minimum withdrawal is KES 100.');
        }
        $ctx->put('amount', $amount);
        $ctx->setState('pin');
        return UssdResponse::con('Enter your 4-digit PIN:');
    }

    private function onPin(UssdContext $ctx, string $pin): UssdResponse
    {
        $amount = (float) $ctx->get('amount', 0);
        $result = $this->operation->run($ctx, $amount, $pin);

        if ($result->success) {
            event(new OperationCompleted(
                $ctx->sessionId, $ctx->user?->id, 'withdraw', $amount, $result->data
            ));
        } else {
            event(new OperationFailed(
                $ctx->sessionId, $ctx->user?->id, 'withdraw',
                $result->errorCode ?? 'unknown', $result->userMessage, $amount
            ));
        }

        return $this->finish($ctx, $result->userMessage);
    }
}

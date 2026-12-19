<?php
namespace App\Services\Ussd\Flows;
use App\Events\Ussd\OperationCompleted;
use App\Events\Ussd\OperationFailed;
use App\Services\MachineService;
use App\Services\Ussd\Operations\InvestOperation;
use App\Services\Ussd\UssdContext;
use App\Services\Ussd\UssdResponse;

class InvestFlow extends AbstractFlow
{
    public function __construct(
        private MachineService $machineService,
        private InvestOperation $operation,
    ) {}

    public function name(): string { return 'invest'; }

    public function enter(UssdContext $ctx): UssdResponse
    {
        $machines = $this->machineService->getActiveMachines()->take(4);

        if ($machines->isEmpty()) {
            return $this->finish($ctx, 'No machines available for investment right now.');
        }

        // Store the machine codes in context so subsequent inputs can resolve
        // by index even if the machine list changes between requests.
        $ctx->put('machine_codes', $machines->pluck('code')->values()->all());
        $ctx->setFlow($this->name());
        $ctx->setState('machine');

        $menu = "Select RX Machine:\n";
        foreach ($machines as $idx => $m) {
            $min  = number_format((float) ($m->vip1_start_amount ?? 0), 0);
            $menu .= ($idx + 1) . ". {$m->code} (from KES {$min})\n";
        }

        return UssdResponse::con($menu);
    }

    public function input(UssdContext $ctx, string $segment): UssdResponse
    {
        return match ($ctx->state()) {
            'machine' => $this->onMachine($ctx, $segment),
            'vip'     => $this->onVip($ctx, $segment),
            'amount'  => $this->onAmount($ctx, $segment),
            'pin'     => $this->onPin($ctx, $segment),
            default   => $this->finish($ctx, 'Invalid input flow.'),
        };
    }

    private function onMachine(UssdContext $ctx, string $segment): UssdResponse
    {
        $index = ((int) $segment) - 1;
        $codes = $ctx->get('machine_codes', []);
        $code  = $codes[$index] ?? null;

        if (!$code) {
            return $this->finish($ctx, 'Invalid machine selection.');
        }

        $machine = $this->machineService->getMachineByCode($code);
        $ctx->put('machine_code', $code);
        $ctx->setState('vip');

        $menu = "{$code} VIP Tiers:\n";
        foreach ([1, 2, 3] as $vip) {
            $min  = number_format((float) $machine->getStartAmountForVip($vip), 0);
            $menu .= "{$vip}. VIP{$vip} (from KES {$min})\n";
        }

        return UssdResponse::con($menu);
    }

    private function onVip(UssdContext $ctx, string $segment): UssdResponse
    {
        $vip = (int) $segment;
        if (!in_array($vip, [1, 2, 3], true)) {
            return $this->finish($ctx, 'Invalid VIP tier.');
        }

        $ctx->put('vip_level', $vip);
        $ctx->setState('amount');

        $machine = $this->machineService->getMachineByCode($ctx->get('machine_code'));
        $min     = number_format((float) $machine->getStartAmountForVip($vip), 0);

        return UssdResponse::con("Enter amount to invest (Min KES {$min}):");
    }

    private function onAmount(UssdContext $ctx, string $segment): UssdResponse
    {
        $amount = (float) $segment;
        if ($amount <= 0) {
            return $this->finish($ctx, 'Invalid amount.');
        }
        $ctx->put('amount', $amount);
        $ctx->setState('pin');
        return UssdResponse::con('Enter your 4-digit PIN to confirm:');
    }

    private function onPin(UssdContext $ctx, string $pin): UssdResponse
    {
        $amount  = (float) $ctx->get('amount', 0);
        $machine = (string) $ctx->get('machine_code', '');
        $vip     = (int) $ctx->get('vip_level', 0);

        $result = $this->operation->run($ctx, $machine, $vip, $amount, $pin);

        if ($result->success) {
            event(new OperationCompleted(
                $ctx->sessionId, $ctx->user?->id, 'invest', $amount, $result->data
            ));
        } else {
            event(new OperationFailed(
                $ctx->sessionId, $ctx->user?->id, 'invest',
                $result->errorCode ?? 'unknown', $result->userMessage, $amount
            ));
        }

        return $this->finish($ctx, $result->userMessage);
    }
}

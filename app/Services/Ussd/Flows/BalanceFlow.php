<?php
namespace App\Services\Ussd\Flows;
use App\Services\Ussd\UssdContext;
use App\Services\Ussd\UssdResponse;

class BalanceFlow extends AbstractFlow
{
    public function name(): string { return 'balance'; }

    public function enter(UssdContext $ctx): UssdResponse
    {
        $user = $ctx->user;
        if (!$user) return UssdResponse::end('You are not registered.');

        $kes = number_format((float) ($user->wallet?->balance ?? 0), 2);
        $btc = number_format((float) ($user->tradingAccount?->btc_balance ?? 0), 8);
        return UssdResponse::end("Balances:\nKES Wallet: {$kes}\nBTC: {$btc}");
    }

    public function input(UssdContext $ctx, string $segment): UssdResponse
    {
        // Terminal flow — never entered as a persistent state.
        return $this->finish($ctx, 'Invalid input.');
    }
}

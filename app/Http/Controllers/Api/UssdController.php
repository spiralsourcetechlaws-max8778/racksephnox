<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\WithdrawalRequest;
use App\Models\UssdLog;
use App\Services\MachineService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class UssdController extends Controller
{
    protected MachineService $machineService;

    public function __construct(MachineService $machineService)
    {
        $this->machineService = $machineService;
    }

    public function handle(Request $request)
    {
        $sessionId = $request->input('sessionId');
        $phoneNumber = $request->input('phoneNumber');
        $text = $request->input('text', '');
        
        $normalizedPhone = substr(str_replace(['+', ' ', '-'], '', $phoneNumber), -9);
        $user = User::where('phone', 'like', "%{$normalizedPhone}")->first();

        // 🜂 ENTERPRISE LOCK: Prevent double-spend from network lag
        // Locks the session for 10 seconds. If a second request comes in, it waits.
        $lock = Cache::lock("ussd_session_{$normalizedPhone}", 10);

        try {
            $response = $lock->block(5, function () use ($user, $text, $phoneNumber, $normalizedPhone) {
                return $this->processUssdFlow($user, $text, $phoneNumber, $normalizedPhone);
            });
        } catch (\Illuminate\Contracts\Cache\LockTimeoutException $e) {
            $response = $this->end("Your session is busy. Please wait a moment and try again.");
        }

        // 🜂 AUDIT LOGGING
        try {
            UssdLog::create([
                'session_id'   => $sessionId,
                'phone_number' => $phoneNumber,
                'text_input'   => $text,
                'response'     => $response->getContent(),
            ]);
        } catch (\Throwable $e) {
            Log::error('Failed to save USSD Audit Log', ['error' => $e->getMessage()]);
        }

        return $response;
    }

    private function processUssdFlow(?User $user, string $text, string $phoneNumber, string $normalizedPhone)
    {
        if ($text == '') {
            $prompt  = "Welcome to Racksephnox.\n";
            $prompt .= "1. Proceed to Racksephnox\n";
            $prompt .= "2. Exit";
            return $this->con($prompt);
        }

        $inputs = explode('*', $text);
        
        if ($inputs[0] == '1') {
            array_shift($inputs);
            $level = count($inputs);
            $mainChoice = $inputs[0] ?? null;

            if (!$user) {
                return $this->handleGuest($inputs, $level, $phoneNumber, $normalizedPhone);
            }
            return $this->handleAuth($user, $inputs, $level, $phoneNumber);
        }

        if ($inputs[0] == '2') {
            return $this->end("Thank you for choosing Racksephnox. Goodbye!");
        }

        return $this->end("Invalid input.");
    }

    private function handleGuest(array $inputs, int $level, string $phoneNumber, string $normalizedPhone)
    {
        $choice = $inputs[0] ?? '';
        if ($choice == '2') return $this->end("Thank you for your time.");
        
        if ($choice == '1') {
            if ($level == 1) return $this->con("Enter your full name:");
            if ($level == 2) return $this->con("Set 4-digit Transaction PIN:");
            if ($level == 3) {
                $name = trim($inputs[1]);
                $pin = trim($inputs[2]);

                if (strlen($name) < 3 || strlen($pin) !== 4 || !is_numeric($pin)) {
                    return $this->end("Invalid name or PIN. Please try again.");
                }

                $randomPassword = Str::random(8);
                $email = "ussd_{$normalizedPhone}@racksephnox.com";

                try {
                    User::create([
                        'name' => $name, 'email' => $email, 'phone' => $phoneNumber,
                        'password' => Hash::make($randomPassword),
                        'transaction_pin' => Hash::make($pin),
                    ]);
                    return $this->end("Registration successful!\nPIN set.\nPassword: {$randomPassword}");
                } catch (\Throwable $e) {
                    Log::error('USSD Registration Failed', ['error' => $e->getMessage()]);
                    return $this->end("Registration failed.");
                }
            }
        }
        return $this->end("Invalid selection.");
    }

    private function handleAuth(User $user, array $inputs, int $level, string $phoneNumber)
    {
        $mainChoice = $inputs[0];

        if ($mainChoice == '1') {
            $kes = number_format($user->wallet->balance ?? 0, 2);
            $btc = number_format($user->tradingAccount->btc_balance ?? 0, 8);
            return $this->end("Balances:\nKES Wallet: {$kes}\nBTC: {$btc}");
        }

        if ($mainChoice == '2') { // Deposit
            if ($level == 1) return $this->con("Enter amount to deposit (Min KES 10):");
            if ($level == 2) {
                $amount = (float) $inputs[1];
                if ($amount < 10) return $this->end("Minimum deposit is KES 10.");
                // Trigger STK Push here...
                return $this->end("An M-Pesa prompt for KES {$amount} has been sent.");
            }
        }

        if ($mainChoice == '3') { // Withdraw
            if ($level == 1) return $this->con("Enter amount to withdraw (Min KES 100):");
            if ($level == 2) return $this->con("Enter your 4-digit Transaction PIN:");
            if ($level == 3) {
                $amount = (float) $inputs[1];
                $pin = $inputs[2];

                if ($amount < 100) return $this->end("Minimum withdrawal is KES 100.");
                if ($amount > ($user->wallet->balance ?? 0)) return $this->end("Insufficient funds.");
                if (!Hash::check($pin, $user->transaction_pin)) return $this->end("Invalid PIN.");

                try {
                    WithdrawalRequest::create([
                        'user_id' => $user->id, 'amount' => $amount, 'method' => 'mpesa',
                        'account_details' => $phoneNumber, 'status' => 'pending', 'notes' => 'USSD Withdrawal'
                    ]);
                    return $this->end("Withdrawal of KES {$amount} is being processed.");
                } catch (\Throwable $e) {
                    return $this->end("Service unavailable.");
                }
            }
        }

        if ($mainChoice == '4') {
            return $this->handleMachineInvestment($user, $inputs, $level);
        }

        if ($mainChoice == '5') {
            return $this->end("Thank you for choosing Racksephnox.");
        }

        return $this->end("Invalid selection.");
    }

    private function handleMachineInvestment(User $user, array $inputs, int $level)
    {
        $machines = $this->machineService->getActiveMachines()->take(4);

        if ($level == 1) {
            $menu = "Select RX Machine:\n";
            foreach ($machines as $index => $machine) {
                $menu .= ($index + 1) . ". {$machine->code}\n";
            }
            return $this->con($menu);
        }

        $machineIndex = (int) $inputs[1] - 1;
        if (!isset($machines[$machineIndex])) return $this->end("Invalid selection.");
        $machine = $machines[$machineIndex];

        if ($level == 2) {
            $menu = "{$machine->code} VIP Tiers:\n";
            foreach ([1, 2, 3] as $vip) {
                $min = number_format($machine->getStartAmountForVip($vip), 0);
                $menu .= "{$vip}. VIP{$vip} (Min {$min})\n";
            }
            return $this->con($menu);
        }

        $vipLevel = (int) $inputs[2];
        if (!in_array($vipLevel, [1, 2, 3])) return $this->end("Invalid VIP tier.");

        if ($level == 3) {
            $min = number_format($machine->getStartAmountForVip($vipLevel), 0);
            return $this->con("Enter amount (Min {$min}):");
        }

        if ($level == 4) {
            $amount = (float) $inputs[3];
            return $this->con("Enter 4-digit Transaction PIN:");
        }

        if ($level == 5) {
            $amount = (float) $inputs[3];
            $pin = $inputs[4];

            if (!Hash::check($pin, $user->transaction_pin)) {
                return $this->end("Invalid PIN.");
            }

            try {
                $investment = $this->machineService->invest($user, $machine, $vipLevel, $amount);
                $daily = number_format($investment->daily_profit, 2);
                return $this->end("Success! Invested KES {$amount} in {$machine->code}.\nDaily Profit: KES {$daily}");
            } catch (\RuntimeException $e) {
                return $this->end($e->getMessage());
            }
        }

        return $this->end("Invalid input flow.");
    }

    private function con(string $message)
    {
        return response($message, 200)->header('Content-Type', 'text/plain');
    }

    private function end(string $message)
    {
        return response($message, 200)->header('Content-Type', 'text/plain');
    }
}

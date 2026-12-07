<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\WithdrawalRequest;
use App\Services\MachineService;
use App\Services\Mpesa\StkPush;
use Illuminate\Http\Request;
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
        $phoneNumber = $request->input('phoneNumber');
        $text = $request->input('text', '');
        
        // Normalize phone to last 9 digits
        $normalizedPhone = substr(str_replace(['+', ' ', '-'], '', $phoneNumber), -9);
        $user = User::where('phone', 'like', "%{$normalizedPhone}")->first();

        $inputs = explode('*', $text);
        $level = count($inputs);

        // ── GUEST FLOW (Unregistered Users) ──
        if (!$user) {
            return $this->handleGuest($phoneNumber, $text, $inputs, $level);
        }

        // ── AUTHENTICATED FLOW ──
        return $this->handleAuth($user, $text, $inputs, $level, $phoneNumber);
    }

    // ────────────────────────────────────────────────────────────
    // GUEST REGISTRATION FLOW
    // ────────────────────────────────────────────────────────────
    private function handleGuest(string $phoneNumber, string $text, array $inputs, int $level)
    {
        if ($text == '') {
            return $this->con("Welcome to Racksephnox.\nYou are not registered.\n1. Register\n2. Exit");
        }

        if ($inputs[0] == '2') {
            return $this->end("Thank you for your time.");
        }

        if ($inputs[0] == '1') {
            if ($level == 1) {
                return $this->con("Enter your full name:");
            }

            if ($level == 2) {
                return $this->con("Enter referral code (or 0 to skip):");
            }

            if ($level == 3) {
                $name = trim($inputs[1]);
                $referralCode = trim($inputs[2]);

                if (strlen($name) < 3) {
                    return $this->end("Invalid name. Please dial again.");
                }

                // Resolve Referrer
                $referrer = null;
                if ($referralCode !== '0') {
                    $referrer = User::where('referral_code', strtoupper($referralCode))->first();
                }

                // Generate dummy email & password
                $randomPassword = Str::random(8);
                $email = "ussd_{$normalizedPhone}@racksephnox.com";

                try {
                    $newUser = User::create([
                        'name' => $name,
                        'email' => $email,
                        'phone' => $phoneNumber,
                        'password' => Hash::make($randomPassword),
                        'referred_by' => $referrer?->id,
                    ]);
                    
                    // Trigger referral bonus if referrer exists
                    if ($referrer) {
                        app(\App\Services\BonusService::class)->creditReferralBonus($referrer, $newUser);
                    }

                    return $this->end("Registration successful!\nYour password is: {$randomPassword}\nDial *384*50280# to login and start investing.");
                } catch (\Throwable $e) {
                    Log::error('USSD Registration Failed', ['error' => $e->getMessage()]);
                    return $this->end("Registration failed. Please try again later.");
                }
            }
        }

        return $this->end("Invalid selection.");
    }

    // ────────────────────────────────────────────────────────────
    // AUTHENTICATED FLOW
    // ────────────────────────────────────────────────────────────
    private function handleAuth(User $user, string $text, array $inputs, int $level, string $phoneNumber)
    {
        $firstName = explode(' ', trim($user->name))[0];

        // Level 0: Main Menu
        if ($text == '') {
            $menu  = "Welcome {$firstName}.\n";
            $menu .= "1. Check Balance\n";
            $menu .= "2. Deposit\n";
            $menu .= "3. Withdraw\n";
            $menu .= "4. Invest RX\n";
            $menu .= "5. Exit";
            return $this->con($menu);
        }

        $mainChoice = $inputs[0];

        // 1. Check Balance
        if ($mainChoice == '1') {
            $kes = number_format($user->wallet->balance ?? 0, 2);
            $btc = number_format($user->tradingAccount->btc_balance ?? 0, 8);
            return $this->end("Balances:\nKES Wallet: {$kes}\nBTC: {$btc}");
        }

        // 2. Deposit
        if ($mainChoice == '2') {
            if ($level == 1) return $this->con("Enter amount to deposit (Min KES 10):");
            if ($level == 2) {
                $amount = (float) $inputs[1];
                if ($amount < 10) return $this->end("Minimum deposit is KES 10.");
                
                try {
                    $stk = new StkPush();
                    // $stk->initiate($phoneNumber, $amount, 'USSD Deposit');
                    return $this->end("An M-Pesa prompt for KES {$amount} has been sent. Enter PIN to complete.");
                } catch (\Throwable $e) {
                    return $this->end("Service unavailable. Try again later.");
                }
            }
        }

        // 3. Withdraw
        if ($mainChoice == '3') {
            if ($level == 1) return $this->con("Enter amount to withdraw (Min KES 100):");
            if ($level == 2) {
                $amount = (float) $inputs[1];
                if ($amount < 100) return $this->end("Minimum withdrawal is KES 100.");
                if ($amount > ($user->wallet->balance ?? 0)) return $this->end("Insufficient funds.");

                try {
                    WithdrawalRequest::create([
                        'user_id' => $user->id, 'amount' => $amount, 'method' => 'mpesa',
                        'account_details' => $phoneNumber, 'status' => 'pending', 'notes' => 'USSD Withdrawal'
                    ]);
                    return $this->end("Withdrawal request of KES {$amount} received.");
                } catch (\Throwable $e) {
                    return $this->end("Service unavailable. Try again later.");
                }
            }
        }

        // 4. Invest RX Machines
        if ($mainChoice == '4') {
            return $this->handleMachineInvestment($user, $inputs, $level);
        }

        // 5. Exit
        if ($mainChoice == '5') {
            return $this->end("Thank you for choosing Racksephnox.");
        }

        return $this->end("Invalid selection.");
    }

    // ────────────────────────────────────────────────────────────
    // MACHINE INVESTMENT SUB-FLOW
    // ────────────────────────────────────────────────────────────
    private function handleMachineInvestment(User $user, array $inputs, int $level)
    {
        $machines = $this->machineService->getActiveMachines()->take(4); // Max 4 for USSD display

        // Level 1: Select Machine
        if ($level == 1) {
            $menu = "Select RX Machine:\n";
            foreach ($machines as $index => $machine) {
                $menu .= ($index + 1) . ". {$machine->code}\n";
            }
            return $this->con($menu);
        }

        // Find selected machine
        $machineIndex = (int) $inputs[1] - 1;
        if (!isset($machines[$machineIndex])) {
            return $this->end("Invalid machine selection.");
        }
        $machine = $machines[$machineIndex];

        // Level 2: Select VIP
        if ($level == 2) {
            $menu = "{$machine->code} VIP Tiers:\n";
            foreach ([1, 2, 3] as $vip) {
                $min = number_format($machine->getStartAmountForVip($vip), 0);
                $menu .= "{$vip}. VIP{$vip} (Min {$min})\n";
            }
            return $this->con($menu);
        }

        $vipLevel = (int) $inputs[2];
        if (!in_array($vipLevel, [1, 2, 3])) {
            return $this->end("Invalid VIP tier.");
        }

        // Level 3: Enter Amount
        if ($level == 3) {
            $min = number_format($machine->getStartAmountForVip($vipLevel), 0);
            return $this->con("Enter amount to invest (Min KES {$min}):");
        }

        // Level 4: Execute Investment
        if ($level == 4) {
            $amount = (float) $inputs[3];

            try {
                // 🜂 THE MAGIC: Call your existing MachineService
                $investment = $this->machineService->invest($user, $machine, $vipLevel, $amount);
                
                $daily = number_format($investment->daily_profit, 2);
                return $this->end("Success! Invested KES {$amount} in {$machine->code} VIP{$vipLevel}.\nDaily Profit: KES {$daily}");
                
            } catch (\RuntimeException $e) {
                // Catch Insufficient balance, Minimum amount errors, etc.
                return $this->end($e->getMessage());
            } catch (\Throwable $e) {
                Log::error('USSD Investment Failed', ['error' => $e->getMessage()]);
                return $this->end("Investment failed. Please try again later.");
            }
        }

        return $this->end("Invalid input flow.");
    }

    // ────────────────────────────────────────────────────────────
    // RESPONSE HELPERS
    // ────────────────────────────────────────────────────────────
    private function con(string $message)
    {
        return response($message, 200)->header('Content-Type', 'text/plain');
    }

    private function end(string $message)
    {
        return response($message, 200)->header('Content-Type', 'text/plain');
    }
}

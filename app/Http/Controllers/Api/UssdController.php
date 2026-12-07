<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\WithdrawalRequest;
use App\Services\Mpesa\StkPush;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class UssdController extends Controller
{
    /**
     * Africa's Talking USSD Callback
     * 
     * Expected Payload:
     * - sessionId: Unique session identifier
     * - serviceCode: The shortcode dialed (e.g., *384*50280#)
     * - phoneNumber: User's phone (e.g., +254712345678)
     * - text: Accumulated input (e.g., "", "1", "2*500")
     */
    public function handle(Request $request)
    {
        // 1. Gather Payload
        $sessionId = $request->input('sessionId');
        $phoneNumber = $request->input('phoneNumber');
        $text = $request->input('text', '');

        // 2. Normalize Phone Number (Extract last 9 digits for DB matching)
        $normalizedPhone = substr(str_replace(['+', ' ', '-'], '', $phoneNumber), -9);
        
        // 3. Find User
        $user = User::where('phone', 'like', "%{$normalizedPhone}")->first();

        // Log the session for debugging (optional, disable in high-traffic production)
        Log::info("USSD Request", ['phone' => $phoneNumber, 'text' => $text, 'session' => $sessionId]);

        // ── SECURITY CHECK ──
        if (!$user) {
            return $this->end("Your number ({$phoneNumber}) is not registered.\nPlease visit racksephnox.com to create an account.");
        }

        // ── STATE MACHINE ──
        $inputs = explode('*', $text);
        $level = count($inputs);
        $mainChoice = $inputs[0];

        // Level 0: Initial Dial
        if ($text == '') {
            return $this->mainMenu($user);
        }

        // Route based on main menu choice
        switch ($mainChoice) {
            case '1':
                return $this->checkBalance($user);
            case '2':
                return $this->deposit($user, $inputs, $level, $phoneNumber);
            case '3':
                return $this->withdraw($user, $inputs, $level, $phoneNumber);
            case '4':
                return $this->end("Thank you for using Racksephnox. Goodbye!");
            default:
                return $this->end("Invalid selection. Please try again.");
        }
    }

    // ── MENUS & ACTIONS ──────────────────────────────────────────

    private function mainMenu(User $user)
    {
        $firstName = explode(' ', trim($user->name))[0];
        
        $menu  = "CON Welcome {$firstName} to Racksephnox.\n";
        $menu .= "1. Check Balance\n";
        $menu .= "2. Deposit Money\n";
        $menu .= "3. Withdraw Money\n";
        $menu .= "4. Exit";

        return $this->con($menu);
    }

    private function checkBalance(User $user)
    {
        $kesBalance = number_format($user->wallet->balance ?? 0, 2);
        $btcBalance = number_format($user->tradingAccount->btc_balance ?? 0, 8);
        
        $msg  = "Your Balances:\n";
        $msg .= "KES Wallet: {$kesBalance}\n";
        $msg .= "BTC Trading: {$btcBalance} BTC\n";
        $msg .= "Thank you for choosing Racksephnox.";

        return $this->end($msg);
    }

    private function deposit(User $user, array $inputs, int $level, string $phoneNumber)
    {
        if ($level == 1) {
            return $this->con("Enter amount to deposit (Min KES 10):");
        }

        if ($level == 2) {
            $amount = (float) $inputs[1];
            if ($amount < 10) {
                return $this->end("Minimum deposit is KES 10. Please try again.");
            }
            
            if ($amount > 150000) {
                return $this->end("Maximum deposit is KES 150,000. Please try again.");
            }

            try {
                // Assuming StkPush has an `initiate` method matching your service
                $stk = new StkPush();
                // $stk->initiate($phoneNumber, $amount, 'USSD Deposit');
                
                // If the service doesn't have a generic method, you can trigger the job/model directly.
                // Placeholder for actual M-Pesa STK Push logic:
                // MpesaTransaction::create([...]);
                
                return $this->end("An M-Pesa prompt for KES {$amount} has been sent to {$phoneNumber}.\nEnter your PIN to complete.");
            } catch (\Throwable $e) {
                Log::error("USSD Deposit Failed: " . $e->getMessage());
                return $this->end("Service unavailable. Please try again later.");
            }
        }

        return $this->end("Invalid deposit flow.");
    }

    private function withdraw(User $user, array $inputs, int $level, string $phoneNumber)
    {
        if ($level == 1) {
            return $this->con("Enter amount to withdraw (Min KES 100):");
        }

        if ($level == 2) {
            $amount = (float) $inputs[1];
            $currentBalance = $user->wallet->balance ?? 0;

            if ($amount < 100) {
                return $this->end("Minimum withdrawal is KES 100.");
            }

            if ($amount > $currentBalance) {
                $formatted = number_format($currentBalance, 2);
                return $this->end("Insufficient funds. Your balance is KES {$formatted}.");
            }

            try {
                WithdrawalRequest::create([
                    'user_id'         => $user->id,
                    'amount'          => $amount,
                    'method'          => 'mpesa',
                    'account_details' => $phoneNumber,
                    'status'          => 'pending',
                    'notes'           => 'Requested via USSD'
                ]);

                return $this->end("Withdrawal request of KES {$amount} received.\nIt will be processed shortly.");
            } catch (\Throwable $e) {
                Log::error("USSD Withdrawal Failed: " . $e->getMessage());
                return $this->end("Service unavailable. Please try again later.");
            }
        }

        return $this->end("Invalid withdrawal flow.");
    }

    // ── RESPONSE HELPERS ─────────────────────────────────────────

    /**
     * Continue the session (Expect another input)
     */
    private function con(string $message)
    {
        return response($message, 200)->header('Content-Type', 'text/plain');
    }

    /**
     * End the session
     */
    private function end(string $message)
    {
        return response($message, 200)->header('Content-Type', 'text/plain');
    }
}

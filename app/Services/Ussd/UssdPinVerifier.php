<?php

namespace App\Services\Ussd;

use App\Models\User;
use App\Models\UssdPinFailure;
use Illuminate\Support\Facades\Hash;

/**
 * Rate-limited PIN verifier for USSD flows.
 *
 * Failures are recorded OUTSIDE the caller's transaction on purpose:
 * a wrong PIN must persist its failure record even if the operation
 * later rolls back. That's why callers invoke this BEFORE opening
 * their DB::transaction() block.
 */
class UssdPinVerifier
{
    public const MAX_FAILURES   = 5;
    public const WINDOW_MINUTES = 60;

    public function verify(User $user, string $pin): PinVerificationResult
    {
        $phone = $user->phone;

        // 1. Throttle check first — cheaper than hashing, and a
        //    throttled user shouldn't spend CPU on password_verify.
        $failures = UssdPinFailure::countRecent($phone, self::WINDOW_MINUTES);
        if ($failures >= self::MAX_FAILURES) {
            return PinVerificationResult::throttled($failures);
        }

        // 2. No PIN on file — the user never set one (or Phase 1 bug 1
        //    silently dropped it in a past registration).
        if (!$user->transaction_pin) {
            return PinVerificationResult::noPinSet();
        }

        // 3. Verify
        if (!Hash::check($pin, $user->transaction_pin)) {
            UssdPinFailure::create([
                'phone_number' => $phone,
                'attempted_at' => now(),
            ]);
            return PinVerificationResult::wrongPin($failures + 1);
        }

        return PinVerificationResult::ok();
    }
}

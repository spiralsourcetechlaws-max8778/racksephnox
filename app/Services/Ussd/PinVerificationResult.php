<?php

namespace App\Services\Ussd;

/**
 * Result of a PIN verification attempt.
 * Carries the user-facing message so flows don't need to
 * re-derive "X attempts remaining" text.
 */
class PinVerificationResult
{
    private function __construct(
        public readonly bool $ok,
        public readonly string $errorCode,
        public readonly string $userMessage,
    ) {}

    public static function ok(): self
    {
        return new self(true, '', '');
    }

    public static function wrongPin(int $attemptCount): self
    {
        $remaining = max(0, UssdPinVerifier::MAX_FAILURES - $attemptCount);
        $plural    = $remaining === 1 ? '' : 's';
        return new self(
            false,
            'wrong_pin',
            "Invalid PIN. {$remaining} attempt{$plural} remaining."
        );
    }

    public static function throttled(int $failCount): self
    {
        return new self(
            false,
            'pin_throttled',
            "Too many wrong PIN attempts. Please try again later or contact support."
        );
    }

    public static function noPinSet(): self
    {
        return new self(false, 'no_pin_set', "No PIN set. Please contact support.");
    }

    public function isOk(): bool
    {
        return $this->ok;
    }
}

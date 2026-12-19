<?php
namespace App\Events\Ussd;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class PinAttemptFailed
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public readonly string $phoneNumber,
        public readonly ?int $userId,
        public readonly int $attemptCount,
    ) {}
}

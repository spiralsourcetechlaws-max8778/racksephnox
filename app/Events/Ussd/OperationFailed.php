<?php
namespace App\Events\Ussd;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class OperationFailed
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public readonly string $sessionId,
        public readonly ?int $userId,
        public readonly string $operationType,
        public readonly string $errorCode,
        public readonly string $userMessage,
        public readonly float $amount = 0,
    ) {}
}

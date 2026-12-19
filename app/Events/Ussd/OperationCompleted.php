<?php
namespace App\Events\Ussd;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class OperationCompleted
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public readonly string $sessionId,
        public readonly ?int $userId,
        public readonly string $operationType,  // deposit|withdraw|invest
        public readonly float $amount,
        public readonly array $result = [],
    ) {}
}

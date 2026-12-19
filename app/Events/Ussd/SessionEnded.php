<?php
namespace App\Events\Ussd;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class SessionEnded
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public readonly string $sessionId,
        public readonly string $phoneNumber,
        public readonly ?int $userId = null,
        public readonly string $result = 'completed',
        public readonly int $durationMs = 0,
    ) {}
}

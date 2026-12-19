<?php

namespace App\Services\Ussd;

/**
 * Value object returned by every Ussd Operation.
 * Flows convert this into a UssdResponse (CON or END).
 */
class OperationResult
{
    public function __construct(
        public readonly bool $success,
        public readonly string $userMessage,
        public readonly array $data = [],
        public readonly ?string $errorCode = null,
    ) {}

    public static function success(string $userMessage, array $data = []): self
    {
        return new self(true, $userMessage, $data, null);
    }

    public static function failure(string $userMessage, string $errorCode): self
    {
        return new self(false, $userMessage, [], $errorCode);
    }
}

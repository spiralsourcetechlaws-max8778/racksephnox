<?php

namespace App\Services\Ussd;

use Illuminate\Http\Response;

/**
 * Typed Africa's Talking USSD response.
 *
 * AT spec: response body MUST start with "CON " (continue) or "END " (terminate).
 * Exactly one space after the prefix. No leading newline before the prefix.
 * This class is the single source of truth for that rule.
 */
class UssdResponse
{
    public const TYPE_CON = 'con';
    public const TYPE_END = 'end';

    public function __construct(
        public readonly string $type,
        public readonly string $message,
    ) {
        if (!in_array($type, [self::TYPE_CON, self::TYPE_END], true)) {
            throw new \InvalidArgumentException("Invalid USSD response type: {$type}");
        }
    }

    public static function con(string $message): self
    {
        return new self(self::TYPE_CON, $message);
    }

    public static function end(string $message): self
    {
        return new self(self::TYPE_END, $message);
    }

    public function isContinue(): bool
    {
        return $this->type === self::TYPE_CON;
    }

    public function isEnd(): bool
    {
        return $this->type === self::TYPE_END;
    }

    /**
     * The wire body Africa's Talking expects.
     */
    public function body(): string
    {
        $prefix = $this->type === self::TYPE_CON ? 'CON ' : 'END ';
        return $prefix . $this->message;
    }

    /**
     * Render to an HTTP response with the correct content type.
     */
    public function toHttpResponse(int $status = 200): Response
    {
        return response($this->body(), $status)
            ->header('Content-Type', 'text/plain; charset=utf-8');
    }
}

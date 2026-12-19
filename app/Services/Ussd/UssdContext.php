<?php

namespace App\Services\Ussd;

use App\Models\User;
use App\Models\UssdSession;

/**
 * Per-request USSD context.
 *
 * Wraps the persisted UssdSession plus the current AT input.
 * Flows read state and write context through this object —
 * they never touch the session model directly.
 *
 * Retry cache: stores the last processed (input -> response) pair
 * in `context.last_input` / `context.last_response`. If AT retries the
 * exact same text for the exact same session (network timeout case),
 * the cached response is returned without re-running the flow.
 */
class UssdContext
{
    public function __construct(
        public readonly UssdSession $session,
        public readonly string $sessionId,
        public readonly string $phoneNumber,
        public readonly string $normalizedPhone,
        public readonly ?User $user,
        public readonly string $rawText,
        public readonly array $segments,
        public readonly string $currentSegment,
    ) {}

    public static function build(UssdSession $session, ?User $user, string $rawText): self
    {
        $segments = $rawText === '' ? [] : explode('*', $rawText);
        $current  = $segments === [] ? '' : $segments[count($segments) - 1];

        return new self(
            session:         $session,
            sessionId:       $session->session_id,
            phoneNumber:     $session->phone_number,
            normalizedPhone: substr(preg_replace('/[^0-9]/', '', $session->phone_number), -9),
            user:            $user,
            rawText:         $rawText,
            segments:        $segments,
            currentSegment:  $current,
        );
    }

    // ── Flow identity ──────────────────────────────────────
    public function flow(): ?string  { return $this->session->flow; }
    public function state(): ?string { return $this->session->state; }

    public function setFlow(string $flow): void    { $this->session->flow  = $flow; }
    public function setState(?string $state): void { $this->session->state = $state; }

    // ── Context data (the JSON `context.data` bag) ────────
    public function get(string $key, mixed $default = null): mixed
    {
        $ctx = $this->session->context ?? [];
        return data_get($ctx, "data.{$key}", $default);
    }

    public function put(string $key, mixed $value): void
    {
        $ctx = $this->session->context ?? [];
        $ctx['data'][$key] = $value;
        $this->session->context = $ctx;
    }

    public function forget(string $key): void
    {
        $ctx = $this->session->context ?? [];
        if (isset($ctx['data']) && is_array($ctx['data'])) {
            unset($ctx['data'][$key]);
            $this->session->context = $ctx;
        }
    }

    public function data(): array
    {
        return $this->session->context['data'] ?? [];
    }

    // ── Retry cache ────────────────────────────────────────
    public function cachedResponseFor(string $text): ?UssdResponse
    {
        $ctx = $this->session->context ?? [];
        if (($ctx['last_input'] ?? null) !== $text) {
            return null;
        }
        $resp = $ctx['last_response'] ?? null;
        if (!is_array($resp) || !isset($resp['type'], $resp['message'])) {
            return null;
        }
        return $resp['type'] === UssdResponse::TYPE_CON
            ? UssdResponse::con($resp['message'])
            : UssdResponse::end($resp['message']);
    }

    public function recordInputAndResponse(string $text, UssdResponse $response): void
    {
        $ctx = $this->session->context ?? [];
        $ctx['last_input']    = $text;
        $ctx['last_response'] = ['type' => $response->type, 'message' => $response->message];
        $this->session->context = $ctx;
    }
}

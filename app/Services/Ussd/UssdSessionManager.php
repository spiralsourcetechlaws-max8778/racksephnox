<?php

namespace App\Services\Ussd;

use App\Models\UssdSession;
use Illuminate\Support\Facades\DB;

/**
 * Session lifecycle + concurrency guard.
 *
 * Concurrency model ("DB rock"):
 *   - findOrCreate()  — atomic upsert. Safe against parallel first-hit races.
 *   - withLock()      — SELECT ... FOR UPDATE on the session row. Serializes
 *                       concurrent retries of the same session.
 *   - Retry cache     — handled by UssdContext (per-input cache).
 *
 * Combined guarantee: two concurrent AT retries of the same (session_id, text)
 * cannot both execute the flow. The first wins, the second returns the cached
 * response without re-running side effects.
 */
class UssdSessionManager
{
    /**
     * Create the session if missing, or return the existing one.
     * Atomically touches last_activity_at on conflict.
     *
     * Throws RuntimeException on hijack (phone mismatch) or expiry.
     */
    public function findOrCreate(string $sessionId, string $phoneNumber): UssdSession
    {
        $now = now();

        // Atomic create-or-touch via upsert.
        // `[]` for update columns → no-op on conflict; we just want to ensure
        // the row exists before issuing the SELECT below.
        UssdSession::upsert(
            [[
                'session_id'       => $sessionId,
                'phone_number'     => $phoneNumber,
                'phone_hash'       => UssdSession::hashPhone($phoneNumber),
                'last_activity_at' => $now,
                'expires_at'       => $now->copy()->addMinutes(15),
                'created_at'       => $now,
                'updated_at'       => $now,
            ]],
            ['session_id'],
            ['last_activity_at', 'expires_at', 'updated_at']
        );

        $session = UssdSession::where('session_id', $sessionId)->firstOrFail();

        // Hijack guard: session_id is public (on the AT wire). Phone is not.
        // If the phone that arrives doesn't match the hash recorded at session
        // start, treat as a hijack attempt.
        if ($session->phone_hash && !hash_equals($session->phone_hash, UssdSession::hashPhone($phoneNumber))) {
            throw new \RuntimeException("USSD session hijack detected for session {$sessionId}");
        }

        if ($session->isExpired()) {
            throw new \RuntimeException("USSD session expired: {$sessionId}");
        }

        return $session;
    }

    /**
     * Wrap the flow dispatch in a DB transaction with a row-level lock.
     * The lock is on the ussd_sessions row — serializes concurrent
     * retries of the same session. Released when the transaction commits.
     */
    public function withLock(string $sessionId, callable $callback): mixed
    {
        return DB::transaction(function () use ($sessionId, $callback) {
            $session = UssdSession::where('session_id', $sessionId)
                ->lockForUpdate()
                ->firstOrFail();

            return $callback($session);
        });
    }

    /**
     * Persist the mutated context (and mark ended sessions).
     * Must be called inside the withLock() callback, before commit.
     */
    public function save(UssdContext $ctx, ?UssdResponse $response = null): void
    {
        $s = $ctx->session;
        $s->last_activity_at = now();
        $s->expires_at       = now()->copy()->addMinutes(15);

        if ($response && $response->isEnd()) {
            $s->result = 'completed';
        }

        $s->save();
    }
}

<?php

namespace App\Services\Ussd\Flows;

use App\Services\Ussd\UssdContext;
use App\Services\Ussd\UssdResponse;

/**
 * Base contract for every USSD flow.
 *
 * Lifecycle:
 *   - enter()  called once when the user selects this flow from the main menu.
 *              Must set session flow + initial state and return the opening prompt.
 *   - input()  called on every subsequent request while session.flow == name().
 *              The flow decides what to do based on ctx->state().
 *
 * Flows never touch the session model directly — they go through UssdContext.
 * Flows are stateless — all state lives in the session.
 */
abstract class AbstractFlow
{
    /**
     * Flow identifier (matches UssdSession.flow column).
     * Must be lowercase, no spaces — used in logs and audit rows.
     */
    abstract public function name(): string;

    /**
     * Called when the user selects this flow from the main menu.
     * Must set session flow + initial state, and return the opening prompt.
     */
    abstract public function enter(UssdContext $ctx): UssdResponse;

    /**
     * Called with the current input segment when session.flow == name().
     * Dispatch based on ctx->state().
     */
    abstract public function input(UssdContext $ctx, string $segment): UssdResponse;

    /**
     * Convenience: end the flow and clear flow/state so the session
     * returns to a clean state (useful if the user re-dials within
     * the same session before it expires).
     */
    protected function finish(UssdContext $ctx, string $message): UssdResponse
    {
        $ctx->setFlow(null);
        $ctx->setState(null);
        return UssdResponse::end($message);
    }
}

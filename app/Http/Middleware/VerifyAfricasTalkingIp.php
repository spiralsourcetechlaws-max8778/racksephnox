<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class VerifyAfricasTalkingIp
{
    public function handle(Request $request, Closure $next): Response
    {
        // Local dev bypass
        if (app()->environment('local')) {
            return $next($request);
        }

        // Optional bypass for sandbox testing (default OFF — see config/services.php)
        if (config('services.africastalking.bypass_ip_check', false)) {
            \Log::notice('AT IP check bypassed via AT_BYPASS_IP_CHECK — do not leave enabled in production', [
                'route' => $request->route()?->getName(),
                'path'  => $request->path(),
            ]);
            return $next($request);
        }

        // Optional shared-secret token — if configured, request must carry ?token=<value>
        $expectedToken = (string) config('services.africastalking.webhook_token', '');
        if ($expectedToken !== '') {
            $provided = (string) $request->query('token', '');
            if ($provided === '' || !hash_equals($expectedToken, $provided)) {
                \Log::warning('USSD request rejected: invalid or missing token', [
                    'route' => $request->route()?->getName(),
                    'path'  => $request->path(),
                    'ip'    => $request->ip(),
                ]);
                return response('Unauthorized', 403);
            }
        }

        // IP allowlist — env-configurable, falls back to AT production IPs
        $allowedIps = (array) config('services.africastalking.allowed_ips', []);
        $clientIp   = $this->resolveClientIp($request);

        if (!in_array($clientIp, $allowedIps, true)) {
            \Log::warning('Blocked unauthorized USSD IP', [
                'route'     => $request->route()?->getName(),
                'path'      => $request->path(),
                'client_ip' => $clientIp,
                'remote'    => $request->ip(),
                'xff'       => (string) $request->header('X-Forwarded-For', ''),
            ]);
            return response('Unauthorized', 403);
        }

        return $next($request);
    }

    /**
     * Resolve the trustworthy client IP.
     *
     * X-Forwarded-For is caller-supplied. Render's edge proxy APPENDS the real
     * client IP at the rightmost position. Any entry to the left may be spoofed.
     *
     * - Single entry: take it as-is (no spoofing context available).
     * - Multiple entries: take the RIGHTMOST (what Render appended).
     * - No X-Forwarded-For: fall back to $request->ip() (REMOTE_ADDR).
     */
    private function resolveClientIp(Request $request): string
    {
        $forwarded = (string) $request->header('X-Forwarded-For', '');
        if ($forwarded === '') {
            return (string) $request->ip();
        }

        $parts = array_map('trim', explode(',', $forwarded));
        $parts = array_values(array_filter(
            $parts,
            fn ($ip) => filter_var($ip, FILTER_VALIDATE_IP) !== false
        ));

        if ($parts === []) {
            return (string) $request->ip();
        }

        return (string) end($parts); // rightmost — trustworthy
    }
}

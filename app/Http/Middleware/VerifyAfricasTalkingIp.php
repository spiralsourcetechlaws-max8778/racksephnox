<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class VerifyAfricasTalkingIp
{
    public function handle(Request $request, Closure $next): Response
    {
        // Africa's Talking Production IPs (Update this list from their docs)
        $allowedIps = [
            '196.201.214.200',
            '196.201.214.206',
            '196.201.213.114',
            '196.201.214.207',
            '196.201.214.208',
            '196.201.213.44',
            '196.201.212.127',
            '196.201.212.138',
            '196.201.212.129',
            '196.201.212.136',
            '196.201.212.74',
            '196.201.212.69',
            // Add your local IP for testing here if needed
        ];

        // Bypass for local environment so you can test
        if (app()->environment('local')) {
            return $next($request);
        }

        // Behind Render's proxy, $request->ip() returns the proxy's IP unless
        // TrustProxies is configured. Read X-Forwarded-For's leftmost entry —
        // that's the original client IP (Africa's Talking) as Render receives it.
        //
        // CAVEAT: IP-based auth is spoofable via X-Forwarded-For. AT does not
        // sign requests. Phase 2 adds rate limiting + monitoring as compensating
        // controls. Do not rely on this middleware alone for security.
        $forwarded = $request->header('X-Forwarded-For');
        $clientIp = $forwarded
            ? trim(explode(',', $forwarded)[0])
            : $request->ip();

        if (!in_array($clientIp, $allowedIps)) {
            \Log::warning('Blocked unauthorized USSD IP', [
                'client_ip' => $clientIp,
                'remote'    => $request->ip(),
                'xff'       => $forwarded,
            ]);
            return response('Unauthorized', 403);
        }

        return $next($request);
    }
}

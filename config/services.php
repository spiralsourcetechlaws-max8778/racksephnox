<?php

return [
    'mailgun' => [
        'domain' => env('MAILGUN_DOMAIN'),
        'secret' => env('MAILGUN_SECRET'),
        'endpoint' => env('MAILGUN_ENDPOINT', 'api.mailgun.net'),
        'scheme' => 'https',
    ],
    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],
    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'africastalking' => [
        'username' => env('AT_USERNAME', 'sandbox'),
        'api_key'  => env('AT_API_KEY'),

        // ─── Webhook security (USSD + Events callbacks) ──────────────
        // Comma-separated list of allowed source IPs. If AT_ALLOWED_IPS is
        // empty → fall back to AT production egress IPs from their docs.
        'allowed_ips' => array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env('AT_ALLOWED_IPS', ''))
        ))) ?: [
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
        ],

        // Optional shared-secret. When set, requests MUST carry ?token=<this value>
        // in the URL. AT preserves query strings on callback URLs.
        // Strongest defense — X-Forwarded-For is spoofable, a token is not.
        'webhook_token' => (string) env('AT_WEBHOOK_TOKEN', ''),

        // Optional bypass for sandbox simulator testing when AT's simulator
        // IP is not in the allowlist. Default false. Do not leave on in prod.
        'bypass_ip_check' => filter_var(env('AT_BYPASS_IP_CHECK', false), FILTER_VALIDATE_BOOLEAN),
    ],

];

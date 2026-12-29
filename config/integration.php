<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Demo mode
    |--------------------------------------------------------------------------
    | Simulation endpoints are only available while demo mode is enabled.
    */
    'demo_mode' => (bool) env('APP_DEMO_MODE', true),

    /*
    |--------------------------------------------------------------------------
    | Integration transport
    |--------------------------------------------------------------------------
    | "local" calls the receiving service inside this application and still
    | logs the signed HTTP contract. "http" performs a real loopback request.
    */
    'driver' => env('INTEGRATION_DRIVER', 'local'),
    'payment_base_url' => env('PAYMENT_API_URL', env('APP_URL').'/api/v1'),
    'reservation_base_url' => env('RESERVATION_API_URL', env('APP_URL').'/api/v1'),
    'http_timeout' => (int) env('INTEGRATION_TIMEOUT', 10),

    /*
    |--------------------------------------------------------------------------
    | Business clocks
    |--------------------------------------------------------------------------
    */
    'invoice_due_hours' => (int) env('INVOICE_DUE_HOURS', 24),
    'reservation_hold_hours' => (int) env('RESERVATION_HOLD_HOURS', 24),
    'payment_timeout_minutes' => (int) env('PAYMENT_TIMEOUT_MINUTES', 20),
    'signature_ttl_seconds' => (int) env('SIGNATURE_TTL_SECONDS', 300),

    /*
    |--------------------------------------------------------------------------
    | System clients (demo credentials)
    |--------------------------------------------------------------------------
    | Keys are stored hashed in the database. Signing secrets are encrypted at
    | rest. The plain values below are only used by the demo seeder and the
    | integration simulator. Rotate them through the admin UI or database.
    */
    'clients' => [
        'reservation' => [
            'name' => 'Sistem Reservasi Hotel',
            'client_id' => 'reservation-system',
            'key' => env('RESERVATION_SYSTEM_KEY'),
            'secret' => null,
            'scopes' => ['invoices:write', 'invoices:read'],
            'allowed_ips' => null,
        ],
        'gateway' => [
            'name' => 'Payment Gateway Simulator',
            'client_id' => 'payment-gateway',
            'key' => env('PAYMENT_GATEWAY_KEY'),
            'secret' => env('PAYMENT_GATEWAY_SECRET'),
            'scopes' => ['payments:callback', 'payments:read'],
            'allowed_ips' => null,
        ],
        'payment_inbound' => [
            'name' => 'Notifier Sistem Pembayaran',
            'client_id' => 'payment-inbound',
            'key' => env('PAYMENT_INBOUND_KEY'),
            'secret' => env('PAYMENT_INBOUND_SECRET'),
            'scopes' => ['reservations:write'],
            'allowed_ips' => null,
        ],
    ],
];

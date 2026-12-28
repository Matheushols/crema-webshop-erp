<?php

declare(strict_types=1);

return [
    'shop' => [
        'shipping' => '4.95',
        'reservation_minutes' => 15,
        // Password of the fictional Control Desk users created by the seeder.
        'control_desk_password' => env('CONTROL_DESK_PASSWORD', ''),
    ],

    'payments' => [
        'webhook_secret' => env('PAYMENT_WEBHOOK_SECRET', ''),
        // Where the simulated provider delivers its events.
        'webhook_url' => env('PAYMENT_WEBHOOK_URL', 'http://shop:8080/webhooks/payments'),
        'tolerance_seconds' => 300,
    ],

    'erp' => [
        'base_url' => env('ERP_BASE_URL', 'http://erp:8080/sap/opu/odata/sap'),
        'user' => env('ERP_API_USER', ''),
        'password' => env('ERP_API_PASSWORD', ''),
        'timeout_seconds' => (int) env('ERP_TIMEOUT_SECONDS', 5),
        'sold_to_party' => '10100001',
        'plant' => 'RO01',
        'rejection_reason' => '61',
        // Show a warning in the Control Desk after this long without the ERP.
        'warn_after_minutes' => 30,
    ],

    'reconciliation' => [
        'missing_after_minutes' => 30,
        'skip_touched_within_minutes' => 5,
        'look_back_days' => 30,
    ],

    'ai' => [
        'provider' => env('AI_PROVIDER', 'recorded'),
        'model' => env('AI_MODEL') ?: null,
        'anthropic_key' => env('ANTHROPIC_API_KEY') ?: null,
        'ollama_url' => env('OLLAMA_URL', 'http://ollama:11434'),
        'timeout_seconds' => 120,
        'max_output_tokens' => 16000,
        // Real spend only: replaying a recording costs nothing.
        'monthly_budget' => env('AI_MONTHLY_BUDGET', '20.00'),
        // Dollars per million tokens. Both models and prices change: check them before a paid run.
        'prices' => [
            'recorded-example' => ['input' => '3.00', 'output' => '15.00'],
            'claude-opus-5-6' => ['input' => '4.00', 'output' => '20.00'],
            ...(env('AI_MODEL') && (string) env('AI_PRICE_INPUT') !== '' && (string) env('AI_PRICE_OUTPUT') !== ''
                ? [env('AI_MODEL') => ['input' => (string) env('AI_PRICE_INPUT'), 'output' => (string) env('AI_PRICE_OUTPUT')]]
                : []),
        ],
    ],
];

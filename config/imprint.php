<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Imprint API Key
    |--------------------------------------------------------------------------
    |
    | Your Imprint API key for authentication. Get this from your Imprint
    | project settings at https://app.imprint.cloud
    |
    */
    'api_key' => env('IMPRINT_API_KEY', ''),

    /*
    |--------------------------------------------------------------------------
    | Service Name
    |--------------------------------------------------------------------------
    |
    | The name that identifies your service in Imprint. This appears as the
    | namespace for all spans from this application.
    |
    */
    'service_name' => env('IMPRINT_SERVICE_NAME', env('APP_NAME', 'laravel-app')),

    /*
    |--------------------------------------------------------------------------
    | Enabled
    |--------------------------------------------------------------------------
    |
    | Enable or disable Imprint tracing. Useful for disabling in certain
    | environments or during debugging.
    |
    */
    'enabled' => env('IMPRINT_ENABLED', true),

    /*
    |--------------------------------------------------------------------------
    | Ingest URL
    |--------------------------------------------------------------------------
    |
    | The URL where spans are sent. Defaults to the Imprint cloud ingest.
    | Change this if you're running Imprint self-hosted.
    |
    */
    'ingest_url' => env('IMPRINT_INGEST_URL', 'https://api.imprint.cloud/v1/spans'),

    /*
    |--------------------------------------------------------------------------
    | Debug Mode
    |--------------------------------------------------------------------------
    |
    | When enabled, Imprint will log debug information about spans being
    | sent. Useful for troubleshooting integration issues.
    |
    */
    'debug' => env('IMPRINT_DEBUG', false),

    /*
    |--------------------------------------------------------------------------
    | Batch Size
    |--------------------------------------------------------------------------
    |
    | Number of spans to batch before sending to the ingest service.
    | Larger batches are more efficient but may delay visibility.
    |
    */
    'batch_size' => env('IMPRINT_BATCH_SIZE', 100),

    /*
    |--------------------------------------------------------------------------
    | Buffer Size
    |--------------------------------------------------------------------------
    |
    | Maximum number of spans to buffer in memory. Spans are dropped if
    | this limit is exceeded to prevent memory issues.
    |
    */
    'buffer_size' => env('IMPRINT_BUFFER_SIZE', 1000),

    /*
    |--------------------------------------------------------------------------
    | Sampling Rate
    |--------------------------------------------------------------------------
    |
    | Percentage of requests to trace (0.0 to 1.0). Use lower values in
    | high-traffic environments to reduce overhead.
    |
    */
    'sampling_rate' => env('IMPRINT_SAMPLING_RATE', 1.0),

    /*
    |--------------------------------------------------------------------------
    | Ignored Paths
    |--------------------------------------------------------------------------
    |
    | Paths that should not be traced. Useful for health checks, static
    | assets, and other high-frequency endpoints that add noise.
    |
    */
    'ignore_paths' => [
        '/health',
        '/ping',
        '/ready',
        '/metrics',
        '/_debugbar/*',
        '/telescope/*',
        '/horizon/*',
    ],

    /*
    |--------------------------------------------------------------------------
    | Ignored Extensions
    |--------------------------------------------------------------------------
    |
    | File extensions that should not be traced. These are typically
    | static assets that don't need observability.
    |
    */
    'ignore_extensions' => [
        'css', 'js', 'map', 'ico', 'png', 'jpg', 'jpeg',
        'gif', 'svg', 'woff', 'woff2', 'ttf', 'eot',
    ],

    /*
    |--------------------------------------------------------------------------
    | Instrumentation
    |--------------------------------------------------------------------------
    |
    | Configure which automatic instrumentations are enabled.
    |
    */
    'instrumentation' => [
        // HTTP request/response tracing via middleware
        'http' => env('IMPRINT_INSTRUMENT_HTTP', true),

        // Database query tracing
        'database' => env('IMPRINT_INSTRUMENT_DATABASE', true),

        // Queue job tracing
        'queue' => env('IMPRINT_INSTRUMENT_QUEUE', true),

        // Cache operation tracing
        'cache' => env('IMPRINT_INSTRUMENT_CACHE', false),

        // Redis command tracing
        'redis' => env('IMPRINT_INSTRUMENT_REDIS', false),
    ],

    /*
    |--------------------------------------------------------------------------
    | Database Query Threshold
    |--------------------------------------------------------------------------
    |
    | Only trace database queries that take longer than this threshold
    | (in milliseconds). Set to 0 to trace all queries.
    |
    */
    'database_threshold_ms' => env('IMPRINT_DB_THRESHOLD_MS', 0),

    /*
    |--------------------------------------------------------------------------
    | Sensitive Parameters
    |--------------------------------------------------------------------------
    |
    | Request parameters that should be redacted from traces for security.
    | Values will be replaced with [FILTERED].
    |
    */
    'sensitive_params' => [
        'password',
        'password_confirmation',
        'secret',
        'token',
        'api_key',
        'credit_card',
        'card_number',
        'cvv',
        'ssn',
    ],
];

# Imprint Laravel

Laravel integration for [Imprint](https://imprint.cloud) observability platform. Zero-config automatic tracing for HTTP requests, database queries, and queue jobs.

## Installation

```bash
composer require imprint/imprint-laravel
```

The package auto-discovers and registers itself. No manual configuration required.

## Quick Start

1. Add your API key to `.env`:

```env
IMPRINT_API_KEY=imp_live_xxxxx
IMPRINT_SERVICE_NAME=my-laravel-app
```

2. That's it! Your application is now sending traces to Imprint.

## What Gets Traced Automatically

### HTTP Requests

Every incoming HTTP request creates a root span with:

- HTTP method, URL, status code
- Route name and controller action
- Request parameters (sensitive values filtered)
- Response timing and size

### Database Queries

All SQL queries are traced as child spans with:

- Query statement (values sanitized)
- Database name and connection
- Query duration
- Slow query flagging (>100ms)

### Queue Jobs

Background jobs are traced with full context propagation:

- Job class name
- Queue name and connection
- Attempt count
- Failure tracking

## Configuration

Publish the config file:

```bash
php artisan vendor:publish --tag=imprint-config
```

### Environment Variables

```env
# Required
IMPRINT_API_KEY=imp_live_xxxxx

# Optional
IMPRINT_SERVICE_NAME=my-app           # Default: APP_NAME
IMPRINT_ENABLED=true                  # Enable/disable tracing
IMPRINT_DEBUG=false                   # Debug logging
IMPRINT_SAMPLING_RATE=1.0             # Sample rate (0.0-1.0)
IMPRINT_INGEST_URL=https://ingest.imprint.cloud/v1/spans

# Instrumentation toggles
IMPRINT_INSTRUMENT_HTTP=true
IMPRINT_INSTRUMENT_DATABASE=true
IMPRINT_INSTRUMENT_QUEUE=true

# Performance tuning
IMPRINT_BATCH_SIZE=100
IMPRINT_BUFFER_SIZE=1000
IMPRINT_DB_THRESHOLD_MS=0             # Only trace queries above this threshold
```

### Config File

```php
// config/imprint.php
return [
    'api_key' => env('IMPRINT_API_KEY'),
    'service_name' => env('IMPRINT_SERVICE_NAME', env('APP_NAME')),
    'enabled' => env('IMPRINT_ENABLED', true),

    'ignore_paths' => [
        '/health',
        '/ping',
        '/_debugbar/*',
        '/telescope/*',
    ],

    'ignore_extensions' => [
        'css', 'js', 'png', 'jpg', 'svg', 'woff2',
    ],

    'sensitive_params' => [
        'password',
        'password_confirmation',
        'secret',
        'token',
        'api_key',
        'credit_card',
    ],

    'instrumentation' => [
        'http' => true,
        'database' => true,
        'queue' => true,
    ],
];
```

## Manual Tracing

For custom operations, use the Imprint facade:

```php
use Imprint\Imprint;

// Trace a block of code
$result = Imprint::trace('calculate-shipping', function ($span) use ($order) {
    $span->setAttribute('order.id', $order->id);
    return $shippingService->calculate($order);
});

// Or manage spans manually
$span = Imprint::startSpan('send-notification');
try {
    $notificationService->send($user, $message);
} finally {
    $span->end();
}
```

## Queue Job Context Propagation

To propagate trace context from HTTP requests to queue jobs, add the `TracedJob` trait:

```php
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Imprint\Laravel\Queue\TracedJob;

class ProcessPayment implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;
    use TracedJob;

    public function __construct(public Order $order)
    {
        $this->captureTraceContext(); // Capture trace from dispatching request
    }

    public function handle(): void
    {
        // This job will appear as a child of the HTTP request that dispatched it
    }
}
```

## RUM Integration

Add trace context meta tags to your Blade layouts for Real User Monitoring:

```blade
<head>
    @imprintMeta
    <!-- Outputs:
    <meta name="imprint:service" content="my-app">
    <meta name="imprint:trace-id" content="abc123...">
    <meta name="imprint:span-id" content="def456...">
    <meta name="imprint:traceparent" content="00-abc123...-def456...-01">
    -->
</head>
```

The Imprint browser agent can read these tags to connect frontend traces with backend spans.

## Logging

Logs are automatically correlated with the current trace:

```php
use Imprint\Imprint;

// These logs will include trace_id and span_id
Imprint::info('Order processed', ['order_id' => $orderId]);
Imprint::error('Payment failed', ['error' => $e->getMessage()]);
```

## Error Tracking

Errors are automatically recorded on spans. For manual error reporting:

```php
use Imprint\Imprint;

try {
    $riskyOperation();
} catch (Throwable $e) {
    Imprint::sendError($e, [
        'user_id' => auth()->id(),
        'context' => 'checkout',
    ]);
    throw $e;
}
```

## Custom Attributes

Add attributes to the current span:

```php
use Imprint\Imprint;

// In a controller
Imprint::tag([
    'user.plan' => $user->plan,
    'feature.enabled' => $featureFlag,
]);

// Set the action name (useful for grouping)
Imprint::setAction('OrderController@store');

// Set namespace
Imprint::setNamespace('checkout');
```

## W3C Trace Context

The middleware automatically extracts incoming `traceparent` headers for distributed tracing:

```
traceparent: 00-{trace_id}-{span_id}-01
```

To propagate context to downstream services:

```php
use Imprint\Context\Context;
use Illuminate\Support\Facades\Http;

$response = Http::withHeaders([
    'traceparent' => Context::generateTraceparent(),
])->get('https://api.example.com/resource');
```

## Testing

Disable Imprint in tests:

```php
// phpunit.xml
<env name="IMPRINT_ENABLED" value="false"/>
```

Or reset between tests:

```php
use Imprint\Imprint;

protected function tearDown(): void
{
    Imprint::reset();
    parent::tearDown();
}
```

## Compatibility

- PHP 8.1+
- Laravel 10.x or 11.x

## Semantic Attributes

The SDK uses OpenTelemetry-compatible semantic conventions:

| Category | Attributes |
|----------|-----------|
| HTTP | `http.method`, `http.url`, `http.status_code`, `http.route` |
| Database | `db.system`, `db.name`, `db.statement`, `db.operation` |
| Job | `job.name`, `job.queue`, `job.attempts`, `job.failed` |
| Error | `error.class`, `error.message`, `error.backtrace` |

## License

MIT

## Async Export Rule

Imprint SDKs **must not perform HTTP on the caller (request) thread**. Recording
a span/log/metric is a non-blocking enqueue; reaching `batch_size` signals the
background worker, which owns all export I/O. Buffer overflow drops (backpressure).
Synchronous flush is only allowed at shutdown.

**This SDK:** ❌ must fix — inherits imprint-php; flush via terminable middleware or a queued job after the response.

Full rule + runtime-specific guidance: `imprint-internal/docs/sdk-async-export-rule.md`.

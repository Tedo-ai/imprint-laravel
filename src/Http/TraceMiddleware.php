<?php

declare(strict_types=1);

namespace Imprint\Laravel\Http;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Imprint\Configuration;
use Imprint\Context\Context;
use Imprint\Imprint;
use Imprint\Span;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * Middleware for automatic HTTP request tracing.
 */
class TraceMiddleware
{
    public function __construct(
        private readonly Configuration $config,
    ) {}

    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next): SymfonyResponse
    {
        // Check if this path should be ignored
        if ($this->config->shouldIgnore($request->getPathInfo())) {
            return $next($request);
        }

        // Apply sampling
        if (!$this->shouldSample()) {
            return $next($request);
        }

        // Extract parent context from incoming traceparent header
        $parentContext = $this->extractParentContext($request);

        // Start the root span
        $span = $this->startSpan($request, $parentContext);

        try {
            // Execute the request
            $response = $next($request);

            // Record response details
            $this->recordResponse($span, $request, $response);

            return $response;
        } catch (\Throwable $e) {
            // Record the error
            $span->recordError($e);
            $span->setStatus(500);
            throw $e;
        } finally {
            // End the span
            $span->end();

            // Clear the context for the next request
            Context::clear();
        }
    }

    /**
     * Determine if this request should be sampled.
     */
    private function shouldSample(): bool
    {
        if ($this->config->samplingRate >= 1.0) {
            return true;
        }

        if ($this->config->samplingRate <= 0.0) {
            return false;
        }

        return mt_rand() / mt_getrandmax() < $this->config->samplingRate;
    }

    /**
     * Extract parent trace context from the request.
     *
     * @return array{trace_id: string, span_id: string}|null
     */
    private function extractParentContext(Request $request): ?array
    {
        $traceparent = $request->header('traceparent');

        if (!$traceparent) {
            return null;
        }

        return Context::parseTraceparent($traceparent);
    }

    /**
     * Start the root span for this request.
     */
    private function startSpan(Request $request, ?array $parentContext): Span
    {
        $method = $request->getMethod();
        $path = $request->getPathInfo();
        $name = "{$method} {$path}";

        $span = Imprint::startSpan($name, Span::KIND_SERVER);

        // If we have parent context, we need to set it on the span
        // This requires a bit of internal manipulation since the span was already created
        if ($parentContext) {
            // The span was created with a new trace ID, but we want to use the parent's
            // This is a limitation of the current design - we'd need to refactor to support this better
            // For now, we'll add the parent trace as an attribute
            $span->setAttribute('parent.trace_id', $parentContext['trace_id']);
            $span->setAttribute('parent.span_id', $parentContext['span_id']);
        }

        // Set HTTP semantic attributes
        $span->setAttributes([
            'http.method' => $method,
            'http.url' => $request->fullUrl(),
            'http.target' => $request->getRequestUri(),
            'http.host' => $request->getHost(),
            'http.scheme' => $request->getScheme(),
            'http.user_agent' => $request->userAgent() ?? '',
            'http.request_content_length' => (string) $request->header('Content-Length', '0'),
            'net.peer.ip' => $request->ip() ?? '',
        ]);

        // Add route information if available
        $route = $request->route();
        if ($route) {
            $routeName = $route->getName();
            $controllerAction = $route->getActionName();

            if ($routeName) {
                $span->setAttribute('http.route', $routeName);
            }

            if ($controllerAction && $controllerAction !== 'Closure') {
                $span->setAttribute('code.function', $controllerAction);
                // Use controller action as the span name for better grouping
                $span->setName("{$method} {$controllerAction}");
            }
        }

        // Add sanitized request parameters as attributes
        $this->addRequestParams($span, $request);

        return $span;
    }

    /**
     * Record response details on the span.
     */
    private function recordResponse(Span $span, Request $request, SymfonyResponse $response): void
    {
        $statusCode = $response->getStatusCode();

        $span->setStatus($statusCode);
        $span->setAttribute('http.status_code', (string) $statusCode);

        if ($response instanceof Response) {
            $span->setAttribute('http.response_content_length', (string) strlen($response->getContent()));
        }

        // Add response headers we care about
        if ($contentType = $response->headers->get('Content-Type')) {
            $span->setAttribute('http.response_content_type', $contentType);
        }

        // Record errors for 4xx and 5xx responses
        if ($statusCode >= 400) {
            $span->recordError("HTTP {$statusCode}");
        }
    }

    /**
     * Add sanitized request parameters as attributes.
     */
    private function addRequestParams(Span $span, Request $request): void
    {
        $sensitiveParams = config('imprint.sensitive_params', []);
        $params = $request->all();

        $sanitized = $this->sanitizeParams($params, $sensitiveParams);

        if (!empty($sanitized)) {
            // Only add a subset of parameters to avoid bloating spans
            $limited = array_slice($sanitized, 0, 10, true);
            foreach ($limited as $key => $value) {
                if (is_string($value) || is_numeric($value)) {
                    $span->setAttribute("http.request.param.{$key}", (string) $value);
                }
            }
        }
    }

    /**
     * Sanitize parameters by redacting sensitive values.
     */
    private function sanitizeParams(array $params, array $sensitiveKeys): array
    {
        $result = [];

        foreach ($params as $key => $value) {
            $lowerKey = strtolower((string) $key);

            if (in_array($lowerKey, array_map('strtolower', $sensitiveKeys), true)) {
                $result[$key] = '[FILTERED]';
            } elseif (is_array($value)) {
                $result[$key] = $this->sanitizeParams($value, $sensitiveKeys);
            } else {
                $result[$key] = $value;
            }
        }

        return $result;
    }
}

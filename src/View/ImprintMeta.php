<?php

declare(strict_types=1);

namespace Imprint\Laravel\View;

use Imprint\Context\Context;
use Imprint\Imprint;

/**
 * Helper class for rendering Imprint meta tags in Blade views.
 *
 * These meta tags allow the browser agent to connect RUM data
 * with backend traces for full-stack observability.
 */
class ImprintMeta
{
    /**
     * Render the Imprint meta tags.
     */
    public static function render(): string
    {
        $config = Imprint::configuration();

        if (!$config->enabled) {
            return '';
        }

        $traceId = Context::getCurrentTraceId();
        $spanId = Context::getCurrentSpanId();
        $serviceName = $config->serviceName;

        $tags = [];

        // Service name for identifying the backend
        $tags[] = sprintf(
            '<meta name="imprint:service" content="%s">',
            htmlspecialchars($serviceName, ENT_QUOTES, 'UTF-8')
        );

        // Trace context for connecting RUM to backend
        if ($traceId && $spanId) {
            $tags[] = sprintf(
                '<meta name="imprint:trace-id" content="%s">',
                htmlspecialchars($traceId, ENT_QUOTES, 'UTF-8')
            );
            $tags[] = sprintf(
                '<meta name="imprint:span-id" content="%s">',
                htmlspecialchars($spanId, ENT_QUOTES, 'UTF-8')
            );

            // Full traceparent header for convenience
            $traceparent = sprintf('00-%s-%s-01', $traceId, $spanId);
            $tags[] = sprintf(
                '<meta name="imprint:traceparent" content="%s">',
                htmlspecialchars($traceparent, ENT_QUOTES, 'UTF-8')
            );
        }

        return implode("\n", $tags);
    }
}

<?php

declare(strict_types=1);

namespace Imprint\Laravel\Queue;

use Illuminate\Contracts\Queue\Job;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Imprint\Client;
use Imprint\Context\Context;
use Imprint\Span;
use WeakMap;

/**
 * Listener for queue job events.
 *
 * Creates spans for job processing and propagates trace context.
 */
class JobListener
{
    /**
     * Map of jobs to their spans.
     * Using WeakMap to prevent memory leaks.
     */
    private WeakMap $jobSpans;

    public function __construct(
        private readonly Client $client,
    ) {
        $this->jobSpans = new WeakMap();
    }

    /**
     * Handle job processing start.
     */
    public function onJobProcessing(JobProcessing $event): void
    {
        $job = $event->job;
        $payload = $job->payload();

        // Extract trace context from job payload if present
        $parentContext = $this->extractTraceContext($payload);

        // Create the job span
        $span = $this->createJobSpan($job, $parentContext);

        // Store span for later
        $this->jobSpans[$job] = $span;

        // Set as current span so child spans (like DB queries) are linked
        Context::setCurrentSpan($span);
    }

    /**
     * Handle job processed successfully.
     */
    public function onJobProcessed(JobProcessed $event): void
    {
        $job = $event->job;

        if (!isset($this->jobSpans[$job])) {
            return;
        }

        $span = $this->jobSpans[$job];
        $span->setStatus(200);
        $span->end();

        // Clear from map
        unset($this->jobSpans[$job]);

        // Clear context
        Context::setCurrentSpan(null);
    }

    /**
     * Handle job failure.
     */
    public function onJobFailed(JobFailed $event): void
    {
        $job = $event->job;

        if (!isset($this->jobSpans[$job])) {
            return;
        }

        $span = $this->jobSpans[$job];

        // Record the error
        if ($event->exception) {
            $span->recordError($event->exception);
        } else {
            $span->recordError('Job failed');
        }

        $span->setStatus(500);
        $span->setAttribute('job.failed', 'true');
        $span->setAttribute('job.attempts', (string) $job->attempts());

        $span->end();

        // Clear from map
        unset($this->jobSpans[$job]);

        // Clear context
        Context::setCurrentSpan(null);
    }

    /**
     * Create a span for a job.
     */
    private function createJobSpan(Job $job, ?array $parentContext): Span
    {
        $payload = $job->payload();
        $jobName = $this->extractJobName($job, $payload);

        // If we have parent context, use that trace ID
        $traceId = $parentContext['trace_id'] ?? Span::generateTraceId();
        $parentId = $parentContext['span_id'] ?? null;

        $span = new Span(
            traceId: $traceId,
            spanId: Span::generateSpanId(),
            parentId: $parentId,
            namespace: $this->client->getConfiguration()->serviceName,
            name: "JOB {$jobName}",
            kind: Span::KIND_CONSUMER,
            client: $this->client,
        );

        // Set job attributes
        $span->setAttributes([
            'job.name' => $jobName,
            'job.queue' => $job->getQueue() ?? 'default',
            'job.connection' => $job->getConnectionName(),
            'job.id' => $job->getJobId() ?? $payload['uuid'] ?? '',
            'job.attempts' => (string) $job->attempts(),
            'job.max_tries' => (string) ($payload['maxTries'] ?? 0),
        ]);

        // Add job timeout if set
        if (isset($payload['timeout'])) {
            $span->setAttribute('job.timeout', (string) $payload['timeout']);
        }

        // Add retry delay if set
        if (isset($payload['retryAfter'])) {
            $span->setAttribute('job.retry_after', (string) $payload['retryAfter']);
        }

        return $span;
    }

    /**
     * Extract the job class name from the payload.
     */
    private function extractJobName(Job $job, array $payload): string
    {
        // Try to get the actual job class name
        if (isset($payload['displayName'])) {
            return $this->shortenClassName($payload['displayName']);
        }

        if (isset($payload['data']['commandName'])) {
            return $this->shortenClassName($payload['data']['commandName']);
        }

        // Fall back to the queue job name
        return $job->getName();
    }

    /**
     * Shorten a fully qualified class name.
     */
    private function shortenClassName(string $className): string
    {
        // Remove namespace, keep just the class name
        $parts = explode('\\', $className);
        return end($parts);
    }

    /**
     * Extract trace context from job payload.
     *
     * Jobs dispatched from traced requests will have this context injected.
     *
     * @return array{trace_id: string, span_id: string}|null
     */
    private function extractTraceContext(array $payload): ?array
    {
        // Check for our custom trace context in the payload
        if (isset($payload['imprint_trace_id']) && isset($payload['imprint_span_id'])) {
            return [
                'trace_id' => $payload['imprint_trace_id'],
                'span_id' => $payload['imprint_span_id'],
            ];
        }

        // Also check in the job data (for queued commands)
        if (isset($payload['data']['imprint_trace_id']) && isset($payload['data']['imprint_span_id'])) {
            return [
                'trace_id' => $payload['data']['imprint_trace_id'],
                'span_id' => $payload['data']['imprint_span_id'],
            ];
        }

        return null;
    }
}

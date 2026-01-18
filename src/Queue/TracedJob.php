<?php

declare(strict_types=1);

namespace Imprint\Laravel\Queue;

use Imprint\Context\Context;

/**
 * Trait for jobs that should propagate trace context.
 *
 * Add this trait to your job classes to automatically propagate
 * the trace context from the dispatching request to the job worker.
 *
 * Usage:
 *     use Imprint\Laravel\Queue\TracedJob;
 *
 *     class ProcessPayment implements ShouldQueue
 *     {
 *         use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;
 *         use TracedJob;
 *
 *         // ...
 *     }
 */
trait TracedJob
{
    /**
     * The trace ID from the request that dispatched this job.
     */
    public ?string $imprintTraceId = null;

    /**
     * The span ID from the request that dispatched this job.
     */
    public ?string $imprintSpanId = null;

    /**
     * Initialize trace context when the job is created.
     *
     * Call this from your job constructor or use the initializeTracedJob method.
     */
    protected function captureTraceContext(): void
    {
        $this->imprintTraceId = Context::getCurrentTraceId();
        $this->imprintSpanId = Context::getCurrentSpanId();
    }

    /**
     * Boot the TracedJob trait.
     *
     * This is called automatically by Laravel when the trait is used.
     */
    public static function bootTracedJob(): void
    {
        // Called on every job instance creation
    }

    /**
     * Initialize the trait.
     *
     * This is called automatically by Laravel's SerializesModels trait pattern.
     */
    public function initializeTracedJob(): void
    {
        $this->captureTraceContext();
    }

    /**
     * Get the trace context for this job.
     *
     * @return array{trace_id: string, span_id: string}|null
     */
    public function getTraceContext(): ?array
    {
        if ($this->imprintTraceId && $this->imprintSpanId) {
            return [
                'trace_id' => $this->imprintTraceId,
                'span_id' => $this->imprintSpanId,
            ];
        }

        return null;
    }
}

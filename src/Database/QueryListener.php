<?php

declare(strict_types=1);

namespace Imprint\Laravel\Database;

use Illuminate\Database\Events\QueryExecuted;
use Imprint\Client;
use Imprint\Context\Context;
use Imprint\Span;

/**
 * Listener for database query events.
 *
 * Creates child spans for each SQL query executed during a request.
 */
class QueryListener
{
    public function __construct(
        private readonly Client $client,
        private readonly float $thresholdMs = 0.0,
    ) {}

    /**
     * Handle a query executed event.
     */
    public function handle(QueryExecuted $event): void
    {
        // Skip if no active span context
        $parentSpan = Context::getCurrentSpan();
        if (!$parentSpan) {
            return;
        }

        // Skip if below threshold
        if ($this->thresholdMs > 0 && $event->time < $this->thresholdMs) {
            return;
        }

        // Create a span for this query (already ended, retrospective)
        $durationNs = (int) ($event->time * 1_000_000); // ms to ns

        $span = new Span(
            traceId: $parentSpan->getTraceId(),
            spanId: Span::generateSpanId(),
            parentId: $parentSpan->getSpanId(),
            namespace: $this->client->getConfiguration()->serviceName,
            name: $this->formatQueryName($event->sql),
            kind: Span::KIND_CLIENT,
        );

        // Set database semantic attributes
        $span->setAttributes([
            'db.system' => $this->getDatabaseSystem($event->connectionName),
            'db.name' => $event->connection->getDatabaseName(),
            'db.statement' => $this->sanitizeSql($event->sql),
            'db.operation' => $this->extractOperation($event->sql),
        ]);

        // Add connection name if not default
        if ($event->connectionName !== 'default' && $event->connectionName !== config('database.default')) {
            $span->setAttribute('db.connection', $event->connectionName);
        }

        // Mark slow queries
        if ($event->time > 100) { // > 100ms
            $span->setAttribute('db.slow_query', 'true');
        }

        // Set duration and queue
        $span->setDurationNs($durationNs);
        $this->client->queueSpan($span);
    }

    /**
     * Format the query name for display.
     */
    private function formatQueryName(string $sql): string
    {
        $operation = $this->extractOperation($sql);
        $table = $this->extractTable($sql);

        if ($table) {
            return strtoupper($operation) . " {$table}";
        }

        return strtoupper($operation);
    }

    /**
     * Extract the SQL operation (SELECT, INSERT, UPDATE, DELETE, etc.).
     */
    private function extractOperation(string $sql): string
    {
        $sql = ltrim($sql);

        if (preg_match('/^(\w+)/i', $sql, $matches)) {
            return strtolower($matches[1]);
        }

        return 'query';
    }

    /**
     * Extract the table name from the SQL query.
     */
    private function extractTable(string $sql): ?string
    {
        $patterns = [
            '/\bFROM\s+[`"\[]?(\w+)[`"\]]?/i',      // SELECT ... FROM table
            '/\bINTO\s+[`"\[]?(\w+)[`"\]]?/i',       // INSERT INTO table
            '/\bUPDATE\s+[`"\[]?(\w+)[`"\]]?/i',     // UPDATE table
            '/\bDELETE\s+FROM\s+[`"\[]?(\w+)[`"\]]?/i', // DELETE FROM table
            '/\bTRUNCATE\s+(?:TABLE\s+)?[`"\[]?(\w+)[`"\]]?/i', // TRUNCATE TABLE
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $sql, $matches)) {
                return $matches[1];
            }
        }

        return null;
    }

    /**
     * Get the database system type from the connection name.
     */
    private function getDatabaseSystem(string $connectionName): string
    {
        $driver = config("database.connections.{$connectionName}.driver", 'unknown');

        return match ($driver) {
            'mysql', 'mariadb' => 'mysql',
            'pgsql' => 'postgresql',
            'sqlite' => 'sqlite',
            'sqlsrv' => 'mssql',
            default => $driver,
        };
    }

    /**
     * Sanitize SQL by removing potentially sensitive data from values.
     *
     * We keep the query structure but replace literal values.
     */
    private function sanitizeSql(string $sql): string
    {
        // Replace string literals with ?
        $sql = preg_replace("/'[^']*'/", '?', $sql);
        $sql = preg_replace('/"[^"]*"/', '?', $sql);

        // Replace numeric values (but not in table/column names)
        // This is a simple heuristic that may not catch all cases
        $sql = preg_replace('/\b\d+\b(?![a-z_])/i', '?', $sql);

        return $sql;
    }
}

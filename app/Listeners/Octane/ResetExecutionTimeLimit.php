<?php

namespace App\Listeners\Octane;

class ResetExecutionTimeLimit
{
    /**
     * Restore the configured Octane execution time limit after each operation
     * so no finite set_time_limit() call inside a request or third-party package
     * can leave a cumulative execution timer armed on a long-lived worker.
     */
    public function handle(mixed $event): void
    {
        $configuredLimit = max(0, (int) config('octane.max_execution_time', 0));
        $currentLimit = (int) ini_get('max_execution_time');

        if ($currentLimit !== $configuredLimit) {
            @set_time_limit($configuredLimit);
            @ini_set('max_execution_time', (string) $configuredLimit);
        }
    }
}

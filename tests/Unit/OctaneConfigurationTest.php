<?php

namespace Tests\Unit;

use App\Listeners\Octane\ResetExecutionTimeLimit;
use Laravel\Octane\Contracts\OperationTerminated;
use Tests\TestCase;

class OctaneConfigurationTest extends TestCase
{
    /**
     * Test that Octane max_execution_time is disabled (0) by default
     * to prevent fatal execution timeouts (30s) under FrankenPHP workers.
     */
    public function test_octane_max_execution_time_is_zero_by_default(): void
    {
        $this->assertSame(
            0,
            config('octane.max_execution_time'),
            'Octane max_execution_time should be 0 to avoid cumulative worker timeout fatal errors'
        );
    }

    /**
     * Test that Octane default server is configured to frankenphp.
     */
    public function test_octane_server_is_frankenphp(): void
    {
        $this->assertSame(
            'frankenphp',
            config('octane.server')
        );
    }

    /**
     * Test that ResetExecutionTimeLimit is registered on OperationTerminated
     * so no request or third-party library can leave a finite timer on a FrankenPHP worker.
     */
    public function test_octane_operation_terminated_resets_execution_time_limit(): void
    {
        $listeners = config('octane.listeners.' . OperationTerminated::class, []);

        $this->assertContains(
            ResetExecutionTimeLimit::class,
            $listeners,
            'ResetExecutionTimeLimit listener must be registered under OperationTerminated'
        );

        $previousLimit = (int) ini_get('max_execution_time');

        try {
            @set_time_limit(120);
            @ini_set('max_execution_time', '120');
            $this->assertSame(120, (int) ini_get('max_execution_time'));

            (new ResetExecutionTimeLimit())->handle(new \stdClass());

            $this->assertSame(
                0,
                (int) ini_get('max_execution_time'),
                'ResetExecutionTimeLimit must restore max_execution_time back to configured 0'
            );
        } finally {
            @set_time_limit($previousLimit);
            @ini_set('max_execution_time', (string) $previousLimit);
        }
    }
}

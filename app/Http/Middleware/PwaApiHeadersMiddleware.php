<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Adds December 2026 Offline-First PWA transport headers (X-Request-Id, X-Server-Time)
 * and non-breaking RFC 9457 / outbox retryability metadata on 4xx/5xx JSON errors.
 */
class PwaApiHeadersMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        $requestId = trim((string) ($request->header('X-Request-Id') ?? ''));
        if ($requestId === '') {
            $requestId = (string) Str::uuid();
        }

        /** @var Response $response */
        $response = $next($request);

        $response->headers->set('X-Request-Id', $requestId);
        $response->headers->set('X-Server-Time', now()->toIso8601String());

        $status = $response->getStatusCode();
        if ($status >= 400 && $response instanceof JsonResponse) {
            $data = $response->getData(true);
            if (is_array($data)) {
                $data['request_id'] = $data['request_id'] ?? $requestId;
                $data['problem_type'] = $data['problem_type'] ?? $this->resolveProblemType($status);
                $data['retryable'] = $data['retryable'] ?? ($status === 429 || $status >= 500 || $status === 408);
                $response->setData($data);
            }
        }

        return $response;
    }

    protected function resolveProblemType(int $status): string
    {
        return match ($status) {
            401 => 'urn:sipedas:error:unauthorized',
            403 => 'urn:sipedas:error:forbidden',
            404 => 'urn:sipedas:error:not-found',
            409 => 'urn:sipedas:error:conflict',
            412 => 'urn:sipedas:error:precondition-failed',
            422 => 'urn:sipedas:error:validation-failed',
            429 => 'urn:sipedas:error:rate-limited',
            default => $status >= 500 ? 'urn:sipedas:error:server-error' : 'urn:sipedas:error:bad-request',
        };
    }
}

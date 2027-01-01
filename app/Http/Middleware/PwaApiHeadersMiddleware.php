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

        $serverTime = now()->toIso8601String();
        $response->headers->set('X-Request-Id', $requestId);
        $response->headers->set('X-Server-Time', $serverTime);

        $status = $response->getStatusCode();
        if (in_array($request->method(), ['GET', 'HEAD'], true) && $status === 200 && $response instanceof JsonResponse) {
            $cacheControl = (string) $response->headers->get('Cache-Control', '');
            if ($cacheControl === '' || str_contains($cacheControl, 'no-cache')) {
                $response->headers->set('Cache-Control', 'private, no-cache');
            }

            $existingVary = array_values(array_filter(array_map('trim', explode(',', (string) $response->headers->get('Vary', '')))));
            if (! in_array('Authorization', $existingVary, true)) {
                $existingVary[] = 'Authorization';
            }
            $response->headers->set('Vary', implode(', ', $existingVary));

            $etag = trim((string) $response->headers->get('ETag', ''));
            if ($etag === '') {
                $etag = '"'.sha1((string) $response->getContent()).'"';
                $response->headers->set('ETag', $etag);
            }

            $ifNoneMatch = trim((string) ($request->header('If-None-Match') ?? ''));
            if ($ifNoneMatch !== '' && $this->matchesIfNoneMatch($ifNoneMatch, $etag)) {
                $notModified = response()->make('', 304);
                $notModified->headers->set('ETag', $etag);
                $notModified->headers->set('X-Request-Id', $requestId);
                $notModified->headers->set('X-Server-Time', $serverTime);
                $notModified->headers->set('Cache-Control', (string) $response->headers->get('Cache-Control', 'private, no-cache'));
                $notModified->headers->set('Vary', (string) $response->headers->get('Vary', 'Authorization'));

                return $notModified;
            }
        }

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

    /**
     * Periksa kecocokan header If-None-Match (daftar dipisah koma, prefix W/, wildcard *).
     */
    protected function matchesIfNoneMatch(string $headerValue, string $etag): bool
    {
        $normalizedEtag = trim(preg_replace('/^W\//i', '', trim($etag)) ?? $etag, '"');

        foreach (explode(',', $headerValue) as $candidate) {
            $trimmed = trim($candidate);
            if ($trimmed === '*') {
                return true;
            }
            $normalizedCandidate = trim(preg_replace('/^W\//i', '', $trimmed) ?? $trimmed, '"');
            if ($normalizedCandidate !== '' && hash_equals($normalizedEtag, $normalizedCandidate)) {
                return true;
            }
        }

        return false;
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

<?php

namespace App\Services\Concerns;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Throwable;

trait HandlesTransientFailures
{
    /**
     * Retry requests that failed because of a connection error,
     * a server error or rate limiting. The final response is returned
     * as-is, so callers decide whether a failed response should throw.
     *
     * Background jobs can wait for rate limits to reset. APIs usually
     * count requests over a window of a minute (Discogs uses a moving
     * 60 second window), so a short backoff wouldn't help there.
     */
    protected function retryTransientFailures(PendingRequest $request, bool $waitForRateLimit = false): PendingRequest
    {
        return $request->retry(
            3,
            fn (int $attempt, Throwable $e) => $waitForRateLimit
                && $e instanceof RequestException && $e->response->tooManyRequests()
                    ? 60_000
                    : 1000,
            fn (Throwable $e) => $e instanceof ConnectionException
                || ($e instanceof RequestException && $this->isTransientFailure($e->response)),
            throw: false,
        );
    }

    protected function isTransientFailure(Response $response): bool
    {
        return $response->serverError() || $response->tooManyRequests();
    }
}

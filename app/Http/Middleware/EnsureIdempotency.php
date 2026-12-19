<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class EnsureIdempotency
{
    private const RETENTION_HOURS = 24;

    private const LOCK_SECONDS = 45;

    private const LOCK_WAIT_SECONDS = 5;

    /**
     * Maximum response size stored for replay (256 KB).
     */
    private const MAX_RESPONSE_BYTES = 262144;

    private const METHODS = [
        'POST',
        'PUT',
        'PATCH',
        'DELETE',
    ];

    /**
     * Never include credentials or secrets in request fingerprints.
     */
    private const SENSITIVE_FIELDS = [
        'pin',
        'transaction_pin',
        'password',
        'password_confirmation',
    ];

    /**
     * @throws Throwable
     * @throws \JsonException
     */
    public function handle(
        Request $request,
        Closure $next,
        string $required = 'false'
    ): Response {
        if (!in_array($request->method(), self::METHODS, true)) {
            return $next($request);
        }

        // Retrieve the idempotency key (Symfony headers are case-insensitive)
        $key = trim((string) $request->header('Idempotency-Key', ''));
        $isRequired = filter_var($required, FILTER_VALIDATE_BOOLEAN);

        if ($key === '') {
            if ($isRequired) {
                return $this->error('The Idempotency-Key header is required.', 400);
            }

            return $next($request);
        }

        if (strlen($key) < 8 || strlen($key) > 255) {
            return $this->error('The Idempotency-Key must contain between 8 and 255 characters.', 422);
        }

        $user = $request->user();

        if (!$user) {
            return $this->error('Authentication is required for this operation.', 401);
        }

        // Attach raw key to request attributes for downstream use
        $request->attributes->set('idempotency_key', $key);

        /*
         * Use the actual request path to distinguish different
         * resources that share the same route template.
         */
        $scopeHash = hash('sha256', implode('|', [
            (string) $user->getAuthIdentifier(),
            $request->method(),
            $request->path(),
        ]));

        $keyHash = hash('sha256', $key);
        $requestHash = $this->requestFingerprint($request);

        $cacheKey = 'idempotency:lock:' . $scopeHash . ':' . $keyHash;
        $request->attributes->set('idempotency_key_hash', $keyHash);

        $lock = Cache::lock($cacheKey, self::LOCK_SECONDS);
        $lockAcquired = false;

        try {
            $lock->block(self::LOCK_WAIT_SECONDS);
            $lockAcquired = true;

            $record = DB::table('idempotency_records')
                ->where('scope_hash', $scopeHash)
                ->where('key_hash', $keyHash)
                ->first();

            if ($record) {
                /*
                 * Only expired completed records may be replaced.
                 * Processing and uncertain records must never expire automatically.
                 */
                if (
                    $record->status === 'completed'
                    && $record->expires_at <= now()->toDateTimeString()
                ) {
                    DB::table('idempotency_records')
                        ->where('id', $record->id)
                        ->where('status', 'completed')
                        ->where('expires_at', '<=', now())
                        ->delete();

                    $record = DB::table('idempotency_records')
                        ->where('scope_hash', $scopeHash)
                        ->where('key_hash', $keyHash)
                        ->first();
                }
            }

            if ($record) {
                if (!hash_equals($record->request_hash, $requestHash)) {
                    return $this->error(
                        'This Idempotency-Key has already been used with a different request payload.',
                        409
                    );
                }

                if ($record->status === 'completed') {
                    return $this->replay($record);
                }

                if ($record->status === 'uncertain') {
                    return $this->error(
                        'Your previous attempt encountered an unexpected interruption',
                        409
                    );
                }

                return $this->error(
                    'This request is currently being processed. Please wait a moment and check your transaction status before retrying.',
                    409
                );
            }

            $recordId = DB::table('idempotency_records')->insertGetId([
                'scope_hash' => $scopeHash,
                'key_hash' => $keyHash,
                'request_hash' => $requestHash,
                'status' => 'processing',
                'expires_at' => now()->addHours(self::RETENTION_HOURS),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            try {
                $response = $next($request);
                $statusCode = $response->getStatusCode();

                // Server/upstream failure -> state is genuinely unknown; lock key for reconciliation
                if ($statusCode >= 500) {
                    $this->markUncertain($recordId);
                    return $response;
                }

                // Client/validation errors (400-499) -> no side-effect executed; release key so user can fix & retry
                if ($statusCode >= 400) {
                    $this->releaseRecord($recordId);
                    return $response;
                }

                if (!$this->isReplayable($response)) {
                    $this->markUncertain($recordId);
                    return $response;
                }

                $responseData = json_decode($response->getContent(), true);
                $isSuccessful = (isset($responseData['status']) && $responseData['status'] === true)
                    || (isset($responseData['success']) && $responseData['success'] === true);

                if ($isSuccessful) {
                    $this->completeRecord($recordId, $response);
                } else {
                    // 200 OK business rejection (e.g., invalid PIN / insufficient funds before execution) -> free key for retry
                    $this->releaseRecord($recordId);
                }

                return $response;

            } catch (Throwable $exception) {
                try {
                    $this->markUncertain($recordId);
                } catch (Throwable $markException) {
                    Log::critical('Unable to mark idempotency record uncertain.', [
                        'record_id' => $recordId,
                        'exception' => $markException->getMessage(),
                    ]);
                }

                throw $exception;
            }

        } catch (LockTimeoutException $exception) {
            Log::warning('Idempotency lock acquisition timed out.', [
                'scope_hash' => $scopeHash,
                'key_hash' => $keyHash,
            ]);

            return $this->error(
                'This request is currently being processed. Please wait a moment before retrying.',
                409
            );

        } finally {
            if ($lockAcquired) {
                try {
                    $lock->release();
                } catch (Throwable $exception) {
                    Log::warning('Unable to release idempotency lock.', [
                        'scope_hash' => $scopeHash,
                        'key_hash' => $keyHash,
                        'exception' => $exception->getMessage(),
                    ]);
                }
            }
        }
    }

    /**
     * Generate a fingerprint without including sensitive credentials.
     *
     * @throws \JsonException
     */
    private function requestFingerprint(Request $request): string
    {
        $payload = $request->input();

        if (!is_array($payload)) {
            $payload = [];
        }

        $payload = $this->removeSensitiveFields($payload);
        $payload = $this->sortRecursively($payload);

        return hash('sha256', json_encode([
            'method' => $request->method(),
            'path' => $request->path(),
            'query' => $this->sortRecursively(
                $this->removeSensitiveFields($request->query())
            ),
            'payload' => $payload,
        ], JSON_UNESCAPED_SLASHES
            | JSON_UNESCAPED_UNICODE
            | JSON_THROW_ON_ERROR));
    }

    /**
     * Remove sensitive fields recursively, including nested payloads.
     */
    private function removeSensitiveFields(array $data): array
    {
        foreach ($data as $key => $value) {
            if (
                is_string($key)
                && in_array(strtolower($key), self::SENSITIVE_FIELDS, true)
            ) {
                unset($data[$key]);
                continue;
            }

            if (is_array($value)) {
                $data[$key] = $this->removeSensitiveFields($value);
            }
        }

        return $data;
    }

    /**
     * Sort associative arrays while preserving list order.
     */
    private function sortRecursively(array $data): array
    {
        foreach ($data as &$value) {
            if (is_array($value)) {
                $value = $this->sortRecursively($value);
            }
        }

        unset($value);

        if (!array_is_list($data)) {
            ksort($data);
        }

        return $data;
    }

    /**
     * Determine whether the response is safe to persist and replay.
     */
    private function isReplayable(Response $response): bool
    {
        if (
            $response instanceof StreamedResponse
            || $response instanceof BinaryFileResponse
        ) {
            return false;
        }

        $content = $response->getContent();

        if (!is_string($content)) {
            return false;
        }

        return strlen($content) <= self::MAX_RESPONSE_BYTES;
    }

    /**
     * Persist a completed, replayable response.
     *
     * @throws \JsonException
     */
    private function completeRecord(
        int $recordId,
        Response $response
    ): void {
        $content = $response->getContent();

        if (!is_string($content)) {
            throw new \RuntimeException(
                'Unable to persist idempotency response content.'
            );
        }

        $headers = [
            'Content-Type' => $response->headers->get(
                'Content-Type',
                'application/json'
            ),
        ];

        DB::table('idempotency_records')
            ->where('id', $recordId)
            ->where('status', 'processing')
            ->update([
                'status' => 'completed',
                'response_body' => $content,
                'response_status' => $response->getStatusCode(),
                'response_headers' => json_encode(
                    $headers,
                    JSON_THROW_ON_ERROR
                ),
                'updated_at' => now(),
            ]);
    }

    /**
     * Delete a processing record when a deterministic client/validation rejection occurs
     * before any financial side effect is executed, freeing the key for a clean retry.
     */
    private function releaseRecord(int $recordId): void
    {
        DB::table('idempotency_records')
            ->where('id', $recordId)
            ->where('status', 'processing')
            ->delete();
    }

    /**
     * Mark an operation as requiring reconciliation.
     */
    private function markUncertain(int $recordId): void
    {
        DB::table('idempotency_records')
            ->where('id', $recordId)
            ->whereIn('status', ['processing', 'uncertain'])
            ->update([
                'status' => 'uncertain',
                'updated_at' => now(),
            ]);
    }

    /**
     * Replay a previously completed response.
     */
    private function replay(object $record): Response
    {
        $headers = json_decode($record->response_headers, true) ?: [
            'Content-Type' => 'application/json',
        ];

        $headers['X-Idempotent-Replayed'] = 'true';

        return response(
            $record->response_body,
            (int) $record->response_status,
            $headers
        );
    }

    /**
     * Return a consistent legacy API error response format.
     */
    private function error(string|array $message, int $status = 422): Response
    {
        return response()->json([
            'status' => false,
            'message' => $message,
        ], $status);
    }
}

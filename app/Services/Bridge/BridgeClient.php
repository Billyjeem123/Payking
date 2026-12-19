<?php

namespace App\Services\Bridge;

use App\Exceptions\BridgeException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class BridgeClient
{
    public function request(string $method, string $path, array $data = [], ?string $key = null): array
    {
        $environment = config('bridge.environment');
        if (!in_array($environment, ['sandbox', 'production'], true) || !config('bridge.api_key')) {
            throw new BridgeException('BRIDGE_NOT_CONFIGURED', 'Bridge is not configured.', 503, true);
        }
        $base = $environment === 'production' ? 'https://api.bridge.xyz/v0' : 'https://api.sandbox.bridge.xyz/v0';
        $request = Http::acceptJson()->asJson()->withHeaders(['Api-Key' => config('bridge.api_key')])
            ->connectTimeout(5)->timeout(config('bridge.timeout', 20))->withoutRedirecting();
        if ($method === 'POST') {
            if (!$key) {
                throw new \LogicException('Bridge POST requires a persisted idempotency key.');
            }
            $request = $request->withHeaders(['Idempotency-Key' => $key]);
        }
        try {
            $options = $method === 'GET' ? ['query' => $data] : ($data === [] ? [] : ['json' => $data]);
            $response = $request->send($method, $base.$path, $options);
        } catch (ConnectionException $exception) {
            throw new BridgeException('BRIDGE_UNAVAILABLE', 'Bridge response is uncertain; the operation will be reconciled.', 503, true);
        }
        if (!$response->successful()) {
            $retryable = $response->serverError() || in_array($response->status(), [408, 409, 425, 429], true);
            $providerBody = $response->json();
            if (!is_array($providerBody)) {
                $providerBody = $response->body();
            }
            $diagnostics = $this->errorDiagnostics($providerBody, $response->status(), $method, $path);
            throw new BridgeException('BRIDGE_HTTP_'.$response->status(), $diagnostics['message'], 502, $retryable, diagnostics: $diagnostics);
        }
        $body = $response->json();
        if (!is_array($body)) {
            throw new BridgeException('BRIDGE_INVALID_RESPONSE', 'Bridge returned an invalid response.', 502, true);
        }

        return $body;
    }

    public function segment(string $id): string
    {
        return rawurlencode($id);
    }

    private function errorDiagnostics(mixed $body, int $status, string $method, string $path): array
    {
        $error = is_array($body) ? ($body['error'] ?? $body) : [];
        if (!is_array($error)) {
            $error = [];
        }
        $providerMessage = $error['message'] ?? $error['detail'] ?? $error['error_description'] ?? (is_array($body) && is_string($body['error'] ?? null) ? $body['error'] : null);
        if (!is_string($providerMessage) && is_string($body)) {
            $providerMessage = $body;
        }
        $providerMessage = is_string($providerMessage) ? $this->sanitizeProviderText($providerMessage) : null;
        $providerCode = $error['code'] ?? $error['error_code'] ?? $error['type'] ?? null;
        $providerCode = is_string($providerCode) ? $this->sanitizeProviderText($providerCode, 100) : null;
        $safePath = parse_url($path, PHP_URL_PATH) ?: '/';
        $message = $providerMessage ?: "Bridge returned HTTP {$status} for {$method} {$safePath}.";
        // Bridge names the offending parameters in source.key, e.g. {"source.currency": "is invalid"}.
        $fields = [];
        $keys = data_get($error, 'source.key');
        if (is_array($keys)) {
            foreach (array_slice($keys, 0, 20, true) as $field => $reason) {
                if (is_int($field)) { // a plain list of parameter names
                    [$field, $reason] = [$reason, null];
                }
                if (is_string($field) && $field !== '') {
                    $fields[$this->sanitizeProviderText($field, 100)] = is_string($reason) ? $this->sanitizeProviderText($reason, 200) : null;
                }
            }
        } elseif (is_string($keys)) {
            $fields[$this->sanitizeProviderText($keys, 100)] = null;
        }
        if ($fields) {
            $message .= ' ('.implode('; ', array_map(fn ($field, $reason) => $reason ? "{$field}: {$reason}" : $field,
                array_keys($fields), $fields)).')';
        }

        return [
            'provider' => 'Bridge',
            'provider_status' => $status,
            'method' => strtoupper($method),
            'path' => $safePath,
            'provider_code' => $providerCode,
            'message' => $message,
            'provider_fields' => $fields ?: null,
        ];
    }

    private function sanitizeProviderText(string $value, int $limit = 400): string
    {
        $value = strip_tags($value);
        $value = preg_replace('/[\\x00-\\x1F\\x7F]+/u', ' ', $value) ?? '';
        $value = preg_replace('/[A-Z0-9._%+-]+@[A-Z0-9.-]+\\.[A-Z]{2,}/i', '[redacted email]', $value) ?? $value;
        $value = preg_replace('/\\b\\d{7,}\\b/', '[redacted number]', $value) ?? $value;
        $value = preg_replace('/\\b(?:Bearer|Api-Key)\\s+\\S+/i', '[redacted credential]', $value) ?? $value;
        return mb_substr(trim($value), 0, $limit);
    }
}

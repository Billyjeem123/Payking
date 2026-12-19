<?php

namespace App\Exceptions;

use RuntimeException;

class BridgeException extends RuntimeException
{
    public function __construct(public string $errorCode, string $message, public int $httpStatus = 422, public bool $retryable = false, public ?array $data = null, public ?array $diagnostics = null)
    {
        parent::__construct($message);
    }

    public function render($request)
    {
        $body = ['status' => false, 'message' => $this->getMessage(), 'error_code' => $this->errorCode];
        if ($this->data !== null) {
            $body['data'] = $this->data;
        }
        if ($this->diagnostics !== null) {
            $body['error_detail'] = $this->diagnostics;
        }
        return response()->json($body, $this->httpStatus);
    }

    public function report(): bool
    {
        // Do not log provider request bodies, bank details, or hosted KYC URLs.
        return true;
    }
}

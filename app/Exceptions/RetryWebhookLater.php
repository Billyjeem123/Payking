<?php

namespace App\Exceptions;

/**
 * Thrown inside a webhook transaction when the event cannot be processed YET
 * (e.g. our pending record is not committed). Rolls back the idempotency row
 * and makes the controller answer 503 so the provider retries.
 */
class RetryWebhookLater extends \RuntimeException
{
}

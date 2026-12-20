<?php

namespace App\Services\Zernio;

use RuntimeException;

class ZernioApiException extends RuntimeException
{
    /** @param  array<string, mixed>  $details */
    public function __construct(
        string $message,
        private readonly bool $reconnect = false,
        public readonly string $errorCode = '',
        public readonly array $details = [],
    ) {
        parent::__construct($message);
    }

    public function requiresReconnect(): bool
    {
        return $this->reconnect;
    }
}

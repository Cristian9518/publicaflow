<?php

namespace App\Services\Threads;

use RuntimeException;

class ThreadsApiException extends RuntimeException
{
    public function __construct(string $message, public readonly int $apiCode = 0)
    {
        parent::__construct($message);
    }

    public function requiresReconnect(): bool
    {
        return $this->apiCode === 190;
    }
}

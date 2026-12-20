<?php

namespace App\Services\YouTube;

use RuntimeException;

class YouTubeApiException extends RuntimeException
{
    public function __construct(string $message, private readonly bool $reconnect = false)
    {
        parent::__construct($message);
    }

    public function requiresReconnect(): bool
    {
        return $this->reconnect;
    }
}

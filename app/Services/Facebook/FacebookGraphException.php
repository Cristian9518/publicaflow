<?php

namespace App\Services\Facebook;

use RuntimeException;

class FacebookGraphException extends RuntimeException
{
    public function __construct(string $message, public readonly int $graphCode = 0)
    {
        parent::__construct($message);
    }

    public function requiresReconnect(): bool
    {
        return $this->graphCode === 190;
    }
}

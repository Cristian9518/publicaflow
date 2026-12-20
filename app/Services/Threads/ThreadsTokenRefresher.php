<?php

namespace App\Services\Threads;

use App\Models\SocialConnection;
use Carbon\CarbonImmutable;

/** El token de Threads dura 60 días y solo se renueva si aún no venció. */
class ThreadsTokenRefresher
{
    public const RENEW_WITHIN_DAYS = 15;

    public function __construct(private ThreadsApi $api) {}

    public function refreshIfDue(): bool
    {
        $connection = SocialConnection::active('threads');

        if (! $connection || ! $connection->expires_at || $connection->expires_at->gt(now()->addDays(self::RENEW_WITHIN_DAYS))) {
            return false;
        }

        try {
            $fresh = $this->api->refresh($connection->access_token);
        } catch (ThreadsApiException $exception) {
            $connection->update(['status' => 'needs_reconnect', 'last_error' => $exception->getMessage()]);

            return false;
        }

        $connection->update([
            'access_token' => $fresh['access_token'],
            'expires_at' => $fresh['expires_in'] > 0 ? CarbonImmutable::now()->addSeconds($fresh['expires_in']) : $connection->expires_at,
            'last_error' => null,
        ]);

        return true;
    }
}

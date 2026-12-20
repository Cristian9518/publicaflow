<?php

namespace App\Services\Zernio;

use App\Models\SocialConnection;

/** Guarda en el administrador la cuenta de TikTok conectada en Zernio. */
class ZernioTikTokConnection
{
    public function __construct(private ZernioApi $api) {}

    public function sync(?int $userId = null): ?SocialConnection
    {
        $account = $this->api->tiktokAccount();

        if (! $account) {
            return null;
        }

        $username = ltrim((string) ($account['username'] ?? ''), '@');
        $name = $username !== '' ? '@'.$username : (string) ($account['displayName'] ?? 'TikTok');
        $healthy = ZernioApi::isHealthy($account);
        $existing = SocialConnection::query()->where('provider', 'tiktok')->first();

        return SocialConnection::query()->updateOrCreate(['provider' => 'tiktok'], [
            'external_id' => (string) $account['id'],
            'name' => $name,
            'access_token' => 'managed-by-zernio',
            'scopes' => ['posting'],
            'expires_at' => null,
            'status' => $healthy ? 'active' : 'needs_reconnect',
            'last_error' => $healthy ? null : 'Zernio indica que la cuenta de TikTok necesita reconexión.',
            'connected_by' => $userId ?? $existing?->connected_by,
        ]);
    }
}

<?php

namespace App\Services\Zernio;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/** Zernio API v2: cuentas conectadas y publicación de videos en TikTok. */
class ZernioApi
{
    public function isConfigured(): bool
    {
        return filled(config('services.zernio.api_key')) && filled(config('services.zernio.profile_id'));
    }

    public function profileId(): string
    {
        return (string) config('services.zernio.profile_id');
    }

    /** @return list<array<string, mixed>> */
    public function tiktokAccounts(): array
    {
        $data = $this->check($this->client()->get('accounts', [
            'profileId' => $this->profileId(),
            'platform' => 'tiktok',
            'limit' => 100,
        ]));

        return array_values(array_filter(
            $data['data'] ?? [],
            fn (mixed $account): bool => is_array($account) && ($account['platform'] ?? null) === 'tiktok',
        ));
    }

    /** @return array<string, mixed>|null */
    public function tiktokAccount(): ?array
    {
        $accounts = $this->tiktokAccounts();

        foreach ($accounts as $account) {
            if (self::isHealthy($account)) {
                return $account;
            }
        }

        return $accounts[0] ?? null;
    }

    /** @param  array<string, mixed>  $account */
    public static function isHealthy(array $account): bool
    {
        return ($account['status'] ?? null) === 'connected'
            && (bool) ($account['isActive'] ?? false)
            && ! (bool) ($account['needsReconnection'] ?? false)
            && ($account['isEnabled'] ?? true) !== false;
    }

    public function startTikTokConnection(string $redirectUrl, ?string $reconnectAccountId = null): string
    {
        $data = $this->check($this->client()
            ->withHeaders(['Idempotency-Key' => (string) Str::uuid()])
            ->post('connections', array_filter([
                'platform' => 'tiktok',
                'profileId' => $this->profileId(),
                'redirectUrl' => $redirectUrl,
                'reconnectAccountId' => $reconnectAccountId,
            ], fn (mixed $value): bool => filled($value))));

        $url = (string) ($data['authUrl'] ?? '');

        if ($url === '') {
            throw new ZernioApiException('Zernio no devolvió el enlace para conectar TikTok.');
        }

        return $url;
    }

    /**
     * Crea y publica el video de inmediato. Zernio puede dejarlo procesando y devuelve el post para consultarlo.
     *
     * @return array<string, mixed>
     */
    public function createTikTokVideo(string $accountId, string $caption, string $videoUrl, string $idempotencyKey, ?string $coverUrl = null): array
    {
        $data = $this->check($this->client(100)
            ->withHeaders(['Idempotency-Key' => $idempotencyKey])
            ->post('posts', [
                'content' => $caption,
                'mediaItems' => [['type' => 'video', 'url' => $videoUrl]],
                'platforms' => [[
                    'platform' => 'tiktok',
                    'accountId' => $accountId,
                    'platformOptions' => [
                        'privacyLevel' => 'PUBLIC_TO_EVERYONE',
                        'allowComment' => true,
                        'allowDuet' => true,
                        'allowStitch' => true,
                        'contentPreviewConfirmed' => true,
                        'expressConsentGiven' => true,
                        ...array_filter(['thumbnailUrl' => $coverUrl]),
                    ],
                ]],
                'publishNow' => true,
            ]));

        return is_array($data['post'] ?? null) ? $data['post'] : $data;
    }

    /** @return array<string, mixed> */
    public function getPost(string $postId): array
    {
        $data = $this->check($this->client()->get('posts/'.rawurlencode($postId)));

        return is_array($data['post'] ?? null) ? $data['post'] : $data;
    }

    private function client(int $timeout = 30): PendingRequest
    {
        return Http::acceptJson()
            ->timeout($timeout)
            ->baseUrl(rtrim((string) config('services.zernio.base_url', 'https://api.zernio.com/v2'), '/').'/')
            ->withToken((string) config('services.zernio.api_key'));
    }

    /** @return array<string, mixed> */
    private function check(Response $response): array
    {
        if ($response->successful()) {
            return $response->json() ?? [];
        }

        $error = $response->json('error');
        $code = is_array($error) ? (string) ($error['code'] ?? '') : '';
        $details = is_array($error) && is_array($error['details'] ?? null) ? $error['details'] : [];
        $message = is_array($error)
            ? ($error['message'] ?? 'error '.$response->status())
            : (is_string($error) ? $error : 'error '.$response->status());
        $reconnect = in_array($code, ['reconnect_required', 'account_reconnect_required'], true);

        throw new ZernioApiException(
            'Zernio respondió: '.mb_substr(strip_tags((string) $message), 0, 300),
            $reconnect,
            $code,
            $details,
        );
    }
}

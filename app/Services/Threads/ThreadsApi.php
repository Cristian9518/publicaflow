<?php

namespace App\Services\Threads;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

class ThreadsApi
{
    public const SCOPES = ['threads_basic', 'threads_content_publish'];

    public function isConfigured(): bool
    {
        return filled(config('services.threads.app_id')) && filled(config('services.threads.app_secret'));
    }

    public function redirectUri(): string
    {
        return route('integrations.threads.callback');
    }

    public function authorizationUrl(string $state): string
    {
        return 'https://threads.net/oauth/authorize?'.http_build_query([
            'client_id' => config('services.threads.app_id'),
            'redirect_uri' => $this->redirectUri(),
            'scope' => implode(',', self::SCOPES),
            'response_type' => 'code',
            'state' => $state,
        ], '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * Intercambia el código por un token de larga duración (60 días).
     *
     * @return array{access_token: string, user_id: string, expires_in: int}
     */
    public function connect(string $code): array
    {
        $short = $this->check($this->client()->asForm()->post('oauth/access_token', [
            'client_id' => config('services.threads.app_id'),
            'client_secret' => config('services.threads.app_secret'),
            'grant_type' => 'authorization_code',
            'redirect_uri' => $this->redirectUri(),
            'code' => $code,
        ]));

        $long = $this->check($this->client()->get('access_token', [
            'grant_type' => 'th_exchange_token',
            'client_secret' => config('services.threads.app_secret'),
            'access_token' => $short['access_token'] ?? '',
        ]));

        return [
            'access_token' => (string) ($long['access_token'] ?? $short['access_token'] ?? ''),
            'user_id' => (string) ($short['user_id'] ?? ''),
            'expires_in' => (int) ($long['expires_in'] ?? 0),
        ];
    }

    /** @return array{access_token: string, expires_in: int} */
    public function refresh(string $token): array
    {
        $data = $this->check($this->client()->get('refresh_access_token', [
            'grant_type' => 'th_refresh_token',
            'access_token' => $token,
        ]));

        return ['access_token' => (string) ($data['access_token'] ?? ''), 'expires_in' => (int) ($data['expires_in'] ?? 0)];
    }

    /** @return array{id: string, username: string} */
    public function profile(string $token): array
    {
        $data = $this->check($this->client()->get('v1.0/me', ['fields' => 'id,username', 'access_token' => $token]));

        return ['id' => (string) ($data['id'] ?? ''), 'username' => (string) ($data['username'] ?? '')];
    }

    /**
     * Crea el contenedor de un hilo de texto; se publica después con publishContainer().
     */
    public function createText(string $userId, string $token, string $text, ?string $link = null): string
    {
        $container = $this->check($this->client()->asForm()->post('v1.0/'.$userId.'/threads', array_filter([
            'media_type' => 'TEXT',
            'text' => $text,
            'link_attachment' => $link,
            'access_token' => $token,
        ])));

        if (blank($container['id'] ?? null)) {
            throw new ThreadsApiException('Threads no devolvió el contenedor de la publicación.');
        }

        return (string) $container['id'];
    }

    /**
     * Crea el contenedor de un video nativo de Threads; Threads descarga el MP4 desde la URL pública.
     */
    public function createVideo(string $userId, string $token, string $videoUrl, ?string $text = null, ?string $altText = null): string
    {
        $fields = [
            'media_type' => 'VIDEO',
            'video_url' => $videoUrl,
            'access_token' => $token,
        ];

        if (filled($text)) {
            $fields['text'] = $text;
        }

        if (filled($altText)) {
            $fields['alt_text'] = mb_substr(trim($altText), 0, 1000);
        }

        $container = $this->check($this->client()->asForm()->post('v1.0/'.$userId.'/threads', $fields));

        if (blank($container['id'] ?? null)) {
            throw new ThreadsApiException('Threads no devolvió el contenedor del video.');
        }

        return (string) $container['id'];
    }

    /**
     * Consulta si un contenedor ya puede publicarse. Estados: IN_PROGRESS, FINISHED, PUBLISHED, ERROR o EXPIRED.
     *
     * @return array{status: string, error_message: string}
     */
    public function containerStatus(string $containerId, string $token): array
    {
        $data = $this->check($this->client()->get('v1.0/'.$containerId, [
            'fields' => 'status,error_message',
            'access_token' => $token,
        ]));

        return [
            'status' => strtoupper((string) ($data['status'] ?? 'IN_PROGRESS')),
            'error_message' => (string) ($data['error_message'] ?? ''),
        ];
    }

    /**
     * Publica un contenedor ya creado (texto, imagen, video o carrusel).
     * Si el contenedor ya está PUBLISHED, Threads devuelve el id existente sin duplicar la publicación.
     *
     * @return array{id: string, permalink: string}
     */
    public function publishContainer(string $userId, string $token, string $containerId): array
    {
        $media = $this->check($this->client()->asForm()->post('v1.0/'.$userId.'/threads_publish', [
            'creation_id' => $containerId,
            'access_token' => $token,
        ]));

        if (blank($media['id'] ?? null)) {
            throw new ThreadsApiException('Threads no devolvió el identificador de la publicación.');
        }

        try {
            $permalink = (string) ($this->check($this->client()->get('v1.0/'.$media['id'], [
                'fields' => 'permalink',
                'access_token' => $token,
            ]))['permalink'] ?? '');
        } catch (ThreadsApiException) {
            $permalink = '';
        }

        return ['id' => (string) $media['id'], 'permalink' => $permalink];
    }

    /** Elemento de un carrusel de Threads (una imagen con URL pública). */
    public function createCarouselItem(string $userId, string $token, string $imageUrl): string
    {
        $item = $this->check($this->client()->asForm()->post('v1.0/'.$userId.'/threads', [
            'media_type' => 'IMAGE',
            'image_url' => $imageUrl,
            'is_carousel_item' => 'true',
            'access_token' => $token,
        ]));

        return (string) ($item['id'] ?? throw new ThreadsApiException('Threads no devolvió el contenedor de una imagen del carrusel.'));
    }

    /** @param  list<string>  $children */
    public function createCarousel(string $userId, string $token, array $children, string $text): string
    {
        $container = $this->check($this->client()->asForm()->post('v1.0/'.$userId.'/threads', [
            'media_type' => 'CAROUSEL',
            'children' => implode(',', $children),
            'text' => $text,
            'access_token' => $token,
        ]));

        return (string) ($container['id'] ?? throw new ThreadsApiException('Threads no devolvió el contenedor del carrusel.'));
    }

    private function client(): PendingRequest
    {
        return Http::acceptJson()->timeout(20)->baseUrl('https://graph.threads.net/');
    }

    /** @return array<string, mixed> */
    private function check(Response $response): array
    {
        if ($response->successful()) {
            return $response->json() ?? [];
        }

        $error = $response->json('error') ?? [];

        throw new ThreadsApiException(
            'Threads respondió: '.mb_substr((string) ($error['message'] ?? 'error '.$response->status()), 0, 300)
                .(filled($error['error_user_msg'] ?? null) ? ' ('.mb_substr((string) $error['error_user_msg'], 0, 200).')' : ''),
            (int) ($error['code'] ?? 0),
        );
    }
}

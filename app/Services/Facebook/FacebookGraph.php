<?php

namespace App\Services\Facebook;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

class FacebookGraph
{
    public const SCOPES = [
        'pages_show_list', 'pages_manage_posts', 'pages_read_engagement',
        'instagram_basic', 'instagram_content_publish',
    ];

    public function isConfigured(): bool
    {
        return filled(config('services.facebook.app_id')) && filled(config('services.facebook.app_secret'));
    }

    public function redirectUri(): string
    {
        return route('integrations.facebook.callback');
    }

    public function authorizationUrl(string $state): string
    {
        $query = [
            'client_id' => config('services.facebook.app_id'),
            'redirect_uri' => $this->redirectUri(),
            'state' => $state,
            'response_type' => 'code',
        ];

        if (filled(config('services.facebook.login_config_id'))) {
            $query['config_id'] = config('services.facebook.login_config_id');
            $query['override_default_response_type'] = 'true';
        } else {
            $query['scope'] = implode(',', self::SCOPES);
        }

        return 'https://www.facebook.com/'.config('services.facebook.graph_version').'/dialog/oauth?'
            .http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    }

    /** Intercambia el código por un token de usuario de larga duración. */
    public function userToken(string $code): string
    {
        $short = $this->check($this->client()->get('oauth/access_token', [
            'client_id' => config('services.facebook.app_id'),
            'client_secret' => config('services.facebook.app_secret'),
            'redirect_uri' => $this->redirectUri(),
            'code' => $code,
        ]));

        $long = $this->check($this->client()->get('oauth/access_token', [
            'grant_type' => 'fb_exchange_token',
            'client_id' => config('services.facebook.app_id'),
            'client_secret' => config('services.facebook.app_secret'),
            'fb_exchange_token' => $short['access_token'] ?? '',
        ]));

        return (string) ($long['access_token'] ?? $short['access_token'] ?? '');
    }

    /** Resume qué concedió Meta, para explicar por qué no aparece ninguna página. */
    public function diagnose(string $userToken): string
    {
        try {
            $data = $this->check($this->client()->get('debug_token', [
                'input_token' => $userToken,
                'access_token' => config('services.facebook.app_id').'|'.config('services.facebook.app_secret'),
            ]))['data'] ?? [];
        } catch (FacebookGraphException $exception) {
            return 'No se pudo consultar a Meta: '.$exception->getMessage();
        }

        $scopes = array_values($data['scopes'] ?? []);
        $granular = collect($data['granular_scopes'] ?? [])->firstWhere('scope', 'pages_show_list');
        $pages = count($granular['target_ids'] ?? []);

        return 'Meta concedió estos permisos: '.($scopes === [] ? 'ninguno' : implode(', ', $scopes)).'. Páginas autorizadas en el diálogo: '.$pages.'.';
    }

    /**
     * Alternativa para Login for Business: lee las páginas autorizadas en el diálogo
     * (target_ids del token) y pide el token de cada una.
     *
     * @return list<array{id: string, name: string, access_token: string}>
     */
    public function authorizedPages(string $userToken): array
    {
        $data = $this->check($this->client()->get('debug_token', [
            'input_token' => $userToken,
            'access_token' => config('services.facebook.app_id').'|'.config('services.facebook.app_secret'),
        ]))['data'] ?? [];

        $ids = collect($data['granular_scopes'] ?? [])
            ->whereIn('scope', ['pages_show_list', 'pages_manage_posts'])
            ->flatMap(fn (array $scope): array => $scope['target_ids'] ?? [])
            ->unique()
            ->take(20);

        $pages = [];

        foreach ($ids as $id) {
            try {
                $page = $this->check($this->client()->get((string) $id, ['fields' => 'id,name,access_token', 'access_token' => $userToken]));
            } catch (FacebookGraphException) {
                continue;
            }

            if (filled($page['access_token'] ?? null)) {
                $pages[] = ['id' => (string) $page['id'], 'name' => (string) $page['name'], 'access_token' => (string) $page['access_token']];
            }
        }

        return $pages;
    }

    /** @return list<array{id: string, name: string, access_token: string}> */
    public function pages(string $userToken): array
    {
        $data = $this->check($this->client()->get('me/accounts', [
            'fields' => 'id,name,access_token,tasks',
            'limit' => 50,
            'access_token' => $userToken,
        ]));

        return collect($data['data'] ?? [])
            ->filter(fn (array $page): bool => filled($page['access_token'] ?? null))
            ->map(fn (array $page): array => ['id' => (string) $page['id'], 'name' => (string) $page['name'], 'access_token' => (string) $page['access_token']])
            ->values()
            ->all();
    }

    /** @return array{expires_at: ?int, scopes: list<string>} */
    public function tokenInfo(string $token): array
    {
        $data = $this->check($this->client()->get('debug_token', [
            'input_token' => $token,
            'access_token' => config('services.facebook.app_id').'|'.config('services.facebook.app_secret'),
        ]))['data'] ?? [];

        $expires = (int) ($data['expires_at'] ?? 0);

        return ['expires_at' => $expires > 0 ? $expires : null, 'scopes' => array_values($data['scopes'] ?? [])];
    }

    /** @return array{id: string} */
    public function publishLink(string $pageId, string $pageToken, string $message, string $link): array
    {
        $data = $this->check($this->client()->asForm()->post($pageId.'/feed', [
            'message' => $message,
            'link' => $link,
            'access_token' => $pageToken,
        ]));

        if (blank($data['id'] ?? null)) {
            throw new FacebookGraphException('Facebook no devolvió el identificador de la publicación.');
        }

        return ['id' => (string) $data['id']];
    }

    /**
     * Cuenta profesional de Instagram vinculada a la página, si existe.
     *
     * @return array{id: string, username: string}|null
     */
    public function instagramAccount(string $pageId, string $pageToken): ?array
    {
        $data = $this->check($this->client()->get($pageId, [
            'fields' => 'instagram_business_account{id,username}',
            'access_token' => $pageToken,
        ]));

        $account = $data['instagram_business_account'] ?? null;

        if (! is_array($account) || blank($account['id'] ?? null)) {
            return null;
        }

        return ['id' => (string) $account['id'], 'username' => (string) ($account['username'] ?? '')];
    }

    /**
     * Publica una imagen JPEG (URL pública) en Instagram en dos pasos: contenedor y publicación.
     *
     * @return array{id: string, permalink: string}
     */
    public function publishInstagramImage(string $accountId, string $token, string $imageUrl, string $caption): array
    {
        $container = $this->check($this->client()->asForm()->post($accountId.'/media', [
            'image_url' => $imageUrl,
            'caption' => $caption,
            'access_token' => $token,
        ]));

        if (blank($container['id'] ?? null)) {
            throw new FacebookGraphException('Instagram no devolvió el contenedor de la publicación.');
        }

        return $this->publishInstagramContainer($accountId, $token, (string) $container['id']);
    }

    /**
     * Publica un contenedor de Instagram ya procesado (imagen o Reel).
     *
     * @return array{id: string, permalink: string}
     */
    public function publishInstagramContainer(string $accountId, string $token, string $containerId): array
    {
        $media = $this->check($this->client()->asForm()->post($accountId.'/media_publish', [
            'creation_id' => $containerId,
            'access_token' => $token,
        ]));

        if (blank($media['id'] ?? null)) {
            throw new FacebookGraphException('Instagram no devolvió el identificador de la publicación.');
        }

        try {
            $permalink = (string) ($this->check($this->client()->get((string) $media['id'], [
                'fields' => 'permalink',
                'access_token' => $token,
            ]))['permalink'] ?? '');
        } catch (FacebookGraphException) {
            $permalink = '';
        }

        return ['id' => (string) $media['id'], 'permalink' => $permalink];
    }

    /** Crea el contenedor de un Reel de Instagram; Meta descarga el video y la portada de URLs públicas. */
    public function createInstagramReel(string $accountId, string $token, string $videoUrl, string $caption, ?string $coverUrl = null): string
    {
        $fields = [
            'media_type' => 'REELS',
            'video_url' => $videoUrl,
            'caption' => $caption,
            'share_to_feed' => 'true',
            'access_token' => $token,
        ];

        if (filled($coverUrl)) {
            $fields['cover_url'] = $coverUrl;
        }

        $container = $this->check($this->client()->asForm()->post($accountId.'/media', $fields));

        if (blank($container['id'] ?? null)) {
            throw new FacebookGraphException('Instagram no devolvió el contenedor del Reel.');
        }

        return (string) $container['id'];
    }

    /** Contenedor hijo de un carrusel de Instagram (una imagen JPEG con URL pública). */
    public function createInstagramCarouselItem(string $accountId, string $token, string $imageUrl): string
    {
        $item = $this->check($this->client()->asForm()->post($accountId.'/media', [
            'image_url' => $imageUrl,
            'is_carousel_item' => 'true',
            'access_token' => $token,
        ]));

        return (string) ($item['id'] ?? throw new FacebookGraphException('Instagram no devolvió el contenedor de una imagen del carrusel.'));
    }

    /** @param  list<string>  $children */
    public function createInstagramCarousel(string $accountId, string $token, array $children, string $caption): string
    {
        $container = $this->check($this->client()->asForm()->post($accountId.'/media', [
            'media_type' => 'CAROUSEL',
            'children' => implode(',', $children),
            'caption' => $caption,
            'access_token' => $token,
        ]));

        return (string) ($container['id'] ?? throw new FacebookGraphException('Instagram no devolvió el contenedor del carrusel.'));
    }

    /** Sube una foto a la Página sin publicarla; Facebook la descarga de la URL. */
    public function uploadUnpublishedPhoto(string $pageId, string $token, string $url): string
    {
        $photo = $this->check($this->client()->asForm()->post($pageId.'/photos', [
            'url' => $url,
            'published' => 'false',
            'access_token' => $token,
        ]));

        return (string) ($photo['id'] ?? throw new FacebookGraphException('Facebook no devolvió el identificador de una foto del carrusel.'));
    }

    /**
     * Publica un post con varias fotos ya subidas.
     *
     * @param  list<string>  $photoIds
     */
    public function publishPagePhotos(string $pageId, string $token, string $message, array $photoIds): string
    {
        $fields = ['message' => $message, 'access_token' => $token];

        foreach (array_values($photoIds) as $index => $id) {
            $fields['attached_media['.$index.']'] = json_encode(['media_fbid' => $id]);
        }

        $post = $this->check($this->client()->asForm()->post($pageId.'/feed', $fields));

        return (string) ($post['id'] ?? throw new FacebookGraphException('Facebook no devolvió el identificador de la publicación.'));
    }

    /** IN_PROGRESS, FINISHED, ERROR, EXPIRED o PUBLISHED. */
    public function instagramContainerStatus(string $containerId, string $token): string
    {
        $data = $this->check($this->client()->get($containerId, ['fields' => 'status_code,status', 'access_token' => $token]));

        return (string) ($data['status_code'] ?? 'IN_PROGRESS');
    }

    /** @return array{video_id: string, upload_url: string} */
    public function startPageReel(string $pageId, string $token): array
    {
        $data = $this->check($this->client()->asJson()->post($pageId.'/video_reels', ['upload_phase' => 'start', 'access_token' => $token]));

        if (blank($data['video_id'] ?? null) || blank($data['upload_url'] ?? null)) {
            throw new FacebookGraphException('Facebook no devolvió la sesión de subida del Reel.');
        }

        return ['video_id' => (string) $data['video_id'], 'upload_url' => (string) $data['upload_url']];
    }

    /** Sube el MP4 desde el servidor: el robots.txt del admin impide que Meta lo descargue por URL. */
    public function uploadPageReelFromFile(string $uploadUrl, string $token, string $path, int $fileSize): void
    {
        $contents = file_get_contents($path);

        if ($contents === false) {
            throw new FacebookGraphException('No se pudo leer el video del Reel en el servidor.');
        }

        $response = Http::timeout(90)
            ->withHeaders([
                'Authorization' => 'OAuth '.$token,
                'offset' => '0',
                'file_size' => (string) $fileSize,
            ])
            ->withBody($contents, 'application/octet-stream')
            ->post($uploadUrl);

        if (! $response->successful() || $response->json('success') !== true) {
            throw new FacebookGraphException('Facebook rechazó la subida del video: '.mb_substr((string) ($response->json('debug_info.message') ?? $response->json('error.message') ?? 'error '.$response->status()), 0, 250));
        }
    }

    /** @return array<string, mixed> */
    public function pageReelStatus(string $videoId, string $token): array
    {
        return $this->check($this->client()->get($videoId, ['fields' => 'status', 'access_token' => $token]))['status'] ?? [];
    }

    /** Sube una portada JPEG propia para un Reel de Página y la marca como preferida. */
    public function uploadPageReelThumbnail(string $videoId, string $token, string $path): void
    {
        $contents = file_get_contents($path);

        if ($contents === false) {
            throw new FacebookGraphException('No se pudo leer la imagen de portada del Reel.');
        }

        $response = Http::timeout(30)
            ->attach('source', $contents, basename($path), ['Content-Type' => 'image/jpeg'])
            ->post('https://graph.facebook.com/'.config('services.facebook.graph_version').'/'.$videoId.'/thumbnails', [
                'is_preferred' => 'true',
                'access_token' => $token,
            ]);

        if (! $response->successful() || $response->json('success') !== true) {
            throw new FacebookGraphException('Facebook rechazó la portada del Reel: '.mb_substr((string) ($response->json('error.message') ?? 'error '.$response->status()), 0, 250));
        }
    }

    public function finishPageReel(string $pageId, string $token, string $videoId, string $description): void
    {
        $this->check($this->client()->asJson()->post($pageId.'/video_reels', [
            'upload_phase' => 'finish',
            'video_id' => $videoId,
            'video_state' => 'PUBLISHED',
            'description' => $description,
            'access_token' => $token,
        ]));
    }

    public function pageReelUrl(string $videoId, string $token): string
    {
        try {
            $path = (string) ($this->check($this->client()->get($videoId, ['fields' => 'permalink_url', 'access_token' => $token]))['permalink_url'] ?? '');
        } catch (FacebookGraphException) {
            $path = '';
        }

        return match (true) {
            str_starts_with($path, 'http') => $path,
            str_starts_with($path, '/') => 'https://www.facebook.com'.$path,
            default => 'https://www.facebook.com/reel/'.$videoId,
        };
    }

    private function client(): PendingRequest
    {
        return Http::acceptJson()->timeout(20)->baseUrl('https://graph.facebook.com/'.config('services.facebook.graph_version').'/');
    }

    /** @return array<string, mixed> */
    private function check(Response $response): array
    {
        if ($response->successful()) {
            return $response->json() ?? [];
        }

        $error = $response->json('error') ?? [];

        throw new FacebookGraphException(
            'Facebook respondió: '.mb_substr((string) ($error['message'] ?? 'error '.$response->status()), 0, 300),
            (int) ($error['code'] ?? 0),
        );
    }
}

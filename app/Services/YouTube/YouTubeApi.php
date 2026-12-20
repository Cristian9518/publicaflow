<?php

namespace App\Services\YouTube;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/** YouTube Data API v3: autorización del canal y subida reanudable de videos. */
class YouTubeApi
{
    public const SCOPES = [
        'https://www.googleapis.com/auth/youtube.upload',
        'https://www.googleapis.com/auth/youtube.readonly',
    ];

    private const UPLOAD_URL = 'https://www.googleapis.com/upload/youtube/v3/videos';

    public function isConfigured(): bool
    {
        return filled(config('services.google.client_id')) && filled(config('services.google.client_secret'));
    }

    public function redirectUri(): string
    {
        return route('integrations.youtube.callback');
    }

    public function authorizationUrl(string $state): string
    {
        return 'https://accounts.google.com/o/oauth2/v2/auth?'.http_build_query([
            'client_id' => config('services.google.client_id'),
            'redirect_uri' => $this->redirectUri(),
            'response_type' => 'code',
            'scope' => implode(' ', self::SCOPES),
            'access_type' => 'offline',
            'prompt' => 'consent select_account',
            'state' => $state,
        ], '', '&', PHP_QUERY_RFC3986);
    }

    /** @return array{refresh_token: string, access_token: string, scopes: list<string>} */
    public function connect(string $code): array
    {
        $data = $this->check($this->token([
            'grant_type' => 'authorization_code',
            'code' => $code,
            'redirect_uri' => $this->redirectUri(),
        ]));

        if (blank($data['refresh_token'] ?? null)) {
            throw new YouTubeApiException('Google no entregó el permiso permanente. Vuelve a conectar y acepta todos los permisos.');
        }

        $scopes = preg_split('/\s+/', trim((string) ($data['scope'] ?? ''))) ?: [];

        if (! in_array(self::SCOPES[0], $scopes, true)) {
            throw new YouTubeApiException('Falta el permiso para subir videos. Vuelve a conectar y márcalo.');
        }

        return ['refresh_token' => (string) $data['refresh_token'], 'access_token' => (string) $data['access_token'], 'scopes' => $scopes];
    }

    public function accessToken(string $refreshToken): string
    {
        $data = $this->check($this->token(['grant_type' => 'refresh_token', 'refresh_token' => $refreshToken]));

        return (string) ($data['access_token'] ?? '');
    }

    /** @return array{id: string, title: string} */
    public function channel(string $accessToken): array
    {
        $data = $this->check(Http::acceptJson()->timeout(20)->withToken($accessToken)
            ->get('https://www.googleapis.com/youtube/v3/channels', ['part' => 'snippet', 'mine' => 'true']));
        $channel = $data['items'][0] ?? null;

        if (! $channel) {
            throw new YouTubeApiException('Google no encontró un canal propio en esa cuenta. Conecta con la cuenta propietaria del canal (o elige el nombre del canal si es una cuenta de marca): ser administrador invitado en YouTube Studio no permite conectar aplicaciones.');
        }

        return ['id' => (string) $channel['id'], 'title' => (string) ($channel['snippet']['title'] ?? 'Canal de YouTube')];
    }

    /** Abre una subida reanudable y devuelve la URL donde enviar el archivo. */
    public function startUpload(string $accessToken, string $title, string $description, int $size): string
    {
        $response = Http::timeout(30)->withToken($accessToken)
            ->withHeaders(['X-Upload-Content-Type' => 'video/mp4', 'X-Upload-Content-Length' => (string) $size])
            ->post(self::UPLOAD_URL.'?uploadType=resumable&part=snippet,status', [
                'snippet' => ['title' => $title, 'description' => $description, 'categoryId' => '28'],
                'status' => ['privacyStatus' => 'public', 'selfDeclaredMadeForKids' => false],
            ]);

        $this->check($response);
        $url = $response->header('Location');

        return $url !== '' ? $url : throw new YouTubeApiException('YouTube no abrió la subida del video.');
    }

    /** Envía el archivo completo y devuelve el identificador del video. */
    public function upload(string $uploadUrl, string $accessToken, string $path, int $size): string
    {
        $stream = fopen($path, 'rb') ?: throw new YouTubeApiException('No se pudo leer el video en el servidor.');

        $response = Http::timeout(90)->withToken($accessToken)
            ->withHeaders(['Content-Length' => (string) $size])
            ->withBody($stream, 'video/mp4')
            ->put($uploadUrl);

        return (string) ($this->check($response)['id'] ?? throw new YouTubeApiException('YouTube no devolvió el identificador del video.'));
    }

    /** Identificador del video si esa subida ya se había completado; null si hay que empezar de nuevo. */
    public function uploadedVideoId(string $uploadUrl, string $accessToken, int $size): ?string
    {
        $response = Http::timeout(30)->withToken($accessToken)
            ->withHeaders(['Content-Range' => 'bytes */'.$size])
            ->withBody('', 'video/mp4')
            ->put($uploadUrl);

        return $response->successful() ? ($response->json('id') ?: null) : null;
    }

    /** @param  array<string, string>  $fields */
    private function token(array $fields): Response
    {
        return Http::asForm()->acceptJson()->timeout(20)->post('https://oauth2.googleapis.com/token', [
            'client_id' => config('services.google.client_id'),
            'client_secret' => config('services.google.client_secret'),
            ...$fields,
        ]);
    }

    /** @return array<string, mixed> */
    private function check(Response $response): array
    {
        if ($response->successful()) {
            return $response->json() ?? [];
        }

        if ($response->json('error') === 'invalid_grant' || $response->status() === 401) {
            throw new YouTubeApiException('YouTube rechazó la autorización. Reconecta el canal en Integraciones.', true);
        }

        $message = $response->json('error.message') ?? $response->json('error_description') ?? 'error '.$response->status();

        throw new YouTubeApiException('YouTube respondió: '.mb_substr(strip_tags((string) $message), 0, 300));
    }
}

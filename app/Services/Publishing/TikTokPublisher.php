<?php

namespace App\Services\Publishing;

use App\Models\Publication;
use App\Models\PublicationTarget;
use App\Models\SocialConnection;
use App\Services\Zernio\ZernioApi;
use App\Services\Zernio\ZernioApiException;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Publica el video en TikTok mediante Zernio. Zernio procesa el video de forma asíncrona,
 * así que el post se guarda en el canal y se consulta en el siguiente ciclo sin duplicarlo.
 */
class TikTokPublisher implements ResumablePublisher
{
    public const MAX_CAPTION = 2200;

    public function __construct(private ZernioApi $api) {}

    public function publishTarget(PublicationTarget $target): array
    {
        $publication = $target->publication;
        $connection = SocialConnection::active('tiktok')
            ?? throw new RuntimeException('TikTok no está conectado o requiere reconexión en Integraciones.');

        ReelVideo::size($publication);
        $progress = $target->progress ?? [];

        try {
            if (filled($progress['post_id'] ?? null)) {
                $post = $this->api->getPost((string) $progress['post_id']);
            } else {
                $key = (string) ($progress['idempotency_key'] ?? Str::uuid());
                $target->update(['progress' => ['idempotency_key' => $key]]);

                try {
                    $post = $this->api->createTikTokVideo($connection->external_id, self::caption($publication), ReelVideo::url($publication), $key, ReelCover::url($publication));
                } catch (ZernioApiException $exception) {
                    if ($exception->errorCode !== 'duplicate_content' || blank($exception->details['existingPostId'] ?? null)) {
                        throw $exception;
                    }

                    $post = ['id' => (string) $exception->details['existingPostId']];
                }

                $postId = (string) ($post['id'] ?? '');

                if ($postId === '') {
                    throw new RuntimeException('Zernio no devolvió el identificador de la publicación de TikTok.');
                }

                $target->update(['progress' => ['idempotency_key' => $key, 'post_id' => $postId]]);
            }

            return $this->handlePost($post, $connection, (string) ($progress['post_id'] ?? $post['id'] ?? ''));
        } catch (ZernioApiException $exception) {
            if ($exception->requiresReconnect()) {
                $connection->update(['status' => 'needs_reconnect', 'last_error' => $exception->getMessage()]);
            }

            throw $exception;
        }
    }

    public static function caption(Publication $publication): string
    {
        $source = trim((string) ($publication->tiktok_copy ?: $publication->instagram_copy ?: $publication->facebook_copy ?: $publication->title));

        return mb_substr(strip_tags($source), 0, self::MAX_CAPTION);
    }

    /**
     * @param  array<string, mixed>  $post
     * @return array{id: string, url: string}
     */
    private function handlePost(array $post, SocialConnection $connection, string $knownPostId = ''): array
    {
        $platforms = is_array($post['platforms'] ?? null) ? $post['platforms'] : [];
        $leg = collect($platforms)->first(fn (mixed $item): bool => is_array($item) && ($item['platform'] ?? null) === 'tiktok')
            ?? ($platforms[0] ?? null);
        $status = is_array($leg) ? ($leg['status'] ?? $post['status'] ?? null) : ($post['status'] ?? null);

        if (in_array($status, ['failed', 'cancelled'], true)) {
            $detail = is_array($leg) ? self::errorMessage($leg['error'] ?? null) : '';
            throw new RuntimeException('TikTok no publicó el video'.($detail !== '' ? ': '.$detail : '.'));
        }

        $postId = (string) ($post['id'] ?? $knownPostId);

        if ($status === 'published') {
            $url = is_array($leg) ? (string) ($leg['platformPostUrl'] ?? '') : '';
            $externalId = is_array($leg) && filled($leg['platformPostId'] ?? null) ? (string) $leg['platformPostId'] : $postId;

            return ['id' => $externalId, 'url' => $url !== '' ? $url : self::profileUrl($connection)];
        }

        if (! in_array($status, ['pending', 'processing', 'uploading'], true) && $postId === '') {
            throw new RuntimeException('Zernio no devolvió el estado de la publicación de TikTok.');
        }

        throw new StillProcessingException('TikTok está procesando el video; se revisará en un minuto.');
    }

    private static function profileUrl(SocialConnection $connection): string
    {
        $username = ltrim((string) $connection->name, '@');

        return $username !== '' ? 'https://www.tiktok.com/@'.$username : 'https://www.tiktok.com/';
    }

    private static function errorMessage(mixed $error): string
    {
        if (is_array($error)) {
            return mb_substr(strip_tags((string) ($error['message'] ?? $error['error'] ?? '')), 0, 300);
        }

        return is_string($error) ? mb_substr(strip_tags($error), 0, 300) : '';
    }
}

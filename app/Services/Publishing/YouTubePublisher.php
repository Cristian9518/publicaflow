<?php

namespace App\Services\Publishing;

use App\Models\Publication;
use App\Models\PublicationTarget;
use App\Models\SocialConnection;
use App\Services\YouTube\YouTubeApi;
use App\Services\YouTube\YouTubeApiException;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Sube el video a YouTube. Los verticales de hasta 3 minutos quedan como Shorts sin hacer nada más.
 * La sesión de subida se guarda en el canal para que un reintento no duplique el video.
 */
class YouTubePublisher implements ResumablePublisher
{
    public const MAX_TITLE = 100;

    public function __construct(private YouTubeApi $api) {}

    public function publishTarget(PublicationTarget $target): array
    {
        $publication = $target->publication;
        $connection = SocialConnection::active('youtube')
            ?? throw new RuntimeException('YouTube no está conectado o requiere reconexión en Integraciones.');

        $size = ReelVideo::size($publication);
        $progress = $target->progress ?? [];

        try {
            $token = $this->api->accessToken($connection->access_token);

            if (filled($progress['upload_url'] ?? null)
                && ($videoId = $this->api->uploadedVideoId($progress['upload_url'], $token, $size))) {
                return $this->result($videoId);
            }

            $uploadUrl = $this->api->startUpload($token, self::title($publication), self::description($publication), $size);
            $target->update(['progress' => ['upload_url' => $uploadUrl]]);

            return $this->result($this->api->upload($uploadUrl, $token, ReelVideo::path($publication), $size));
        } catch (YouTubeApiException $exception) {
            if ($exception->requiresReconnect()) {
                $connection->update(['status' => 'needs_reconnect', 'last_error' => $exception->getMessage()]);
            }

            throw $exception;
        }
    }

    /** YouTube no admite los signos < > y limita el título a 100 caracteres. */
    public static function title(Publication $publication): string
    {
        $source = trim((string) ($publication->youtube_title ?: $publication->title));
        $title = trim(str_replace(['<', '>'], '', (string) strtok($source, "\n")));

        return $title !== '' ? Str::limit($title, self::MAX_TITLE - 1, '…') : 'Video';
    }

    private static function description(Publication $publication): string
    {
        return mb_substr(str_replace(['<', '>'], '', (string) $publication->youtube_copy), 0, 4900);
    }

    /** @return array{id: string, url: string} */
    private function result(string $videoId): array
    {
        return ['id' => $videoId, 'url' => 'https://www.youtube.com/watch?v='.$videoId];
    }
}

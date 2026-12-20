<?php

namespace App\Services\Publishing;

use App\Models\PublicationTarget;
use App\Models\SocialConnection;
use App\Services\Facebook\FacebookGraph;
use App\Services\Facebook\FacebookGraphException;
use RuntimeException;

/**
 * Reel de una Página de Facebook en tres fases (iniciar, subir desde URL pública y publicar).
 * El avance se guarda en el canal para continuar en el siguiente ciclo sin duplicar nada.
 */
class FacebookReelPublisher implements ResumablePublisher
{
    private const POLLS = 3;

    private const MAX_WAIT_MINUTES = 30;

    public function __construct(private FacebookGraph $graph) {}

    public function publishTarget(PublicationTarget $target): array
    {
        $publication = $target->publication;
        $connection = SocialConnection::active('facebook')
            ?? throw new RuntimeException('Facebook no está conectado o requiere reconexión en Integraciones.');

        $caption = trim((string) $publication->facebook_copy);

        if ($caption === '') {
            throw new RuntimeException('Falta el texto para Facebook.');
        }

        $size = ReelVideo::size($publication);
        $progress = $target->progress ?? [];

        try {
            if (blank($progress['video_id'] ?? null)) {
                $session = $this->graph->startPageReel($connection->external_id, $connection->access_token);
                $progress = ['video_id' => $session['video_id'], 'stage' => 'uploading', 'since' => now()->timestamp];
                $target->update(['progress' => $progress]);
                $this->graph->uploadPageReelFromFile($session['upload_url'], $connection->access_token, ReelVideo::path($publication), $size);
            }

            return $this->advance($target, $progress, $connection, $caption);
        } catch (FacebookGraphException $exception) {
            if ($exception->requiresReconnect()) {
                $connection->update(['status' => 'needs_reconnect', 'last_error' => $exception->getMessage()]);
            }

            throw $exception;
        }
    }

    /**
     * @param  array<string, mixed>  $progress
     * @return array{id: string, url: ?string}
     */
    private function advance(PublicationTarget $target, array $progress, SocialConnection $connection, string $caption): array
    {
        for ($poll = 0; $poll < self::POLLS; $poll++) {
            $status = $this->graph->pageReelStatus($progress['video_id'], $connection->access_token);

            if (in_array($status['video_status'] ?? '', ['error', 'upload_failed', 'expired'], true)) {
                $detail = $status['processing_phase']['error']['message'] ?? $status['uploading_phase']['errors'][0]['message'] ?? $status['publishing_phase']['error']['message'] ?? 'Meta rechazó el video (revisa que sea MP4 vertical 9:16 de 3 a 90 s).';

                throw new RuntimeException('Facebook no pudo procesar el Reel: '.mb_substr((string) $detail, 0, 250));
            }

            if (($progress['stage'] ?? '') === 'uploading' && in_array($status['uploading_phase']['status'] ?? '', ['completed', 'complete'], true)) {
                $coverPath = ReelCover::path($target->publication);

                if ($coverPath !== null) {
                    try {
                        $this->graph->uploadPageReelThumbnail($progress['video_id'], $connection->access_token, $coverPath);
                    } catch (\Throwable) {
                        // La portada es opcional: no bloquea la publicación del Reel.
                    }
                }

                $this->graph->finishPageReel($connection->external_id, $connection->access_token, $progress['video_id'], $caption);
                $progress['stage'] = 'finished';
                $target->update(['progress' => $progress]);
            } elseif (($progress['stage'] ?? '') === 'finished'
                && (($status['publishing_phase']['publish_status'] ?? '') === 'published' || ($status['publishing_phase']['status'] ?? '') === 'completed')) {
                return ['id' => $progress['video_id'], 'url' => $this->graph->pageReelUrl($progress['video_id'], $connection->access_token)];
            }

            $this->wait();
        }

        if (now()->timestamp - (int) ($progress['since'] ?? now()->timestamp) > self::MAX_WAIT_MINUTES * 60) {
            throw new RuntimeException('Facebook no terminó de procesar el video en '.self::MAX_WAIT_MINUTES.' minutos.');
        }

        throw new StillProcessingException('Facebook sigue procesando el Reel; se vuelve a consultar en un minuto.');
    }

    private function wait(): void
    {
        $seconds = (int) config('content.poll_seconds', 5);

        if ($seconds > 0) {
            sleep($seconds);
        }
    }
}

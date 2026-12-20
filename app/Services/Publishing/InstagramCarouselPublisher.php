<?php

namespace App\Services\Publishing;

use App\Models\PublicationTarget;
use App\Models\SocialConnection;
use App\Services\Facebook\FacebookGraph;
use App\Services\Facebook\FacebookGraphException;
use RuntimeException;

/** Carrusel de Instagram: un contenedor por imagen, uno padre, espera y publicación. */
class InstagramCarouselPublisher implements ResumablePublisher
{
    private const POLLS = 3;

    private const MAX_WAIT_MINUTES = 30;

    public function __construct(private FacebookGraph $graph) {}

    public function publishTarget(PublicationTarget $target): array
    {
        $publication = $target->publication;
        $connection = SocialConnection::active('instagram')
            ?? throw new RuntimeException('Instagram no está conectado o requiere reconexión en Integraciones.');

        $caption = trim((string) $publication->instagram_copy);

        if ($caption === '') {
            throw new RuntimeException('Falta el texto para Instagram.');
        }

        if (filled($publication->page_url)) {
            throw new RuntimeException('Los posts del sitio no se publican en Instagram.');
        }

        SlideImage::count($publication);
        $progress = $target->progress ?? [];

        try {
            if (blank($progress['children'] ?? null)) {
                $children = array_map(
                    fn (string $url): string => $this->graph->createInstagramCarouselItem($connection->external_id, $connection->access_token, $url),
                    SlideImage::urls($publication),
                );
                $progress = ['children' => $children, 'since' => now()->timestamp];
                $target->update(['progress' => $progress]);
            }

            if (blank($progress['container_id'] ?? null)) {
                $progress['container_id'] = $this->graph->createInstagramCarousel($connection->external_id, $connection->access_token, $progress['children'], $caption);
                $target->update(['progress' => $progress]);
            }

            for ($poll = 0; $poll < self::POLLS; $poll++) {
                $status = $this->graph->instagramContainerStatus($progress['container_id'], $connection->access_token);

                if ($status === 'FINISHED') {
                    $post = $this->graph->publishInstagramContainer($connection->external_id, $connection->access_token, $progress['container_id']);

                    return ['id' => $post['id'], 'url' => $post['permalink'] !== '' ? $post['permalink'] : 'https://www.instagram.com/'.ltrim($connection->name, '@').'/'];
                }

                if (in_array($status, ['ERROR', 'EXPIRED'], true)) {
                    throw new RuntimeException('Instagram no pudo procesar el carrusel ('.$status.'). Revisa que las imágenes tengan proporción entre 4:5 y 1,91:1.');
                }

                $this->wait();
            }
        } catch (FacebookGraphException $exception) {
            if ($exception->requiresReconnect()) {
                $connection->update(['status' => 'needs_reconnect', 'last_error' => $exception->getMessage()]);
            }

            throw $exception;
        }

        if (now()->timestamp - (int) ($progress['since'] ?? now()->timestamp) > self::MAX_WAIT_MINUTES * 60) {
            throw new RuntimeException('Instagram no terminó de procesar el carrusel en '.self::MAX_WAIT_MINUTES.' minutos.');
        }

        throw new StillProcessingException('Instagram sigue procesando el carrusel; se vuelve a consultar en un minuto.');
    }

    private function wait(): void
    {
        $seconds = (int) config('content.poll_seconds', 5);

        if ($seconds > 0) {
            sleep($seconds);
        }
    }
}

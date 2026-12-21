<?php

namespace App\Services\Publishing;

use App\Models\PublicationTarget;
use App\Models\SocialConnection;
use App\Services\Threads\ThreadsApi;
use App\Services\Threads\ThreadsApiException;
use RuntimeException;

/** Carrusel de Threads: crea los contenedores y publica tras la espera que pide Threads (~30 s). */
class ThreadsCarouselPublisher implements ResumablePublisher
{
    public const WAIT_SECONDS = 30;

    public const MAX_WAIT_MINUTES = 10;

    public function __construct(private ThreadsApi $api) {}

    public function publishTarget(PublicationTarget $target): array
    {
        $publication = $target->publication;
        $connection = SocialConnection::active('threads')
            ?? throw new RuntimeException('Threads no está conectado o requiere reconexión en Integraciones.');

        $text = trim((string) $publication->threads_copy);

        if ($text === '') {
            throw new RuntimeException('Falta el texto para Threads.');
        }

        if (filled($publication->page_url)) {
            throw new RuntimeException('Los posts del sitio no llevan carrusel.');
        }

        SlideImage::count($publication);
        $progress = $target->progress ?? [];

        try {
            if (blank($progress['container_id'] ?? null)) {
                if (blank($progress['children'] ?? null)) {
                    $progress = [
                        'children' => array_map(
                            fn (string $url): string => $this->api->createCarouselItem($connection->external_id, $connection->access_token, $url),
                            SlideImage::urls($publication),
                        ),
                        'children_at' => now()->timestamp,
                    ];
                    $target->update(['progress' => $progress]);
                }

                $this->ensureChildrenAreReady($progress, $connection->access_token);

                $progress = [
                    'container_id' => $this->api->createCarousel($connection->external_id, $connection->access_token, $progress['children'], $text),
                    'created_at' => now()->timestamp,
                ];
                $target->update(['progress' => $progress]);
            }

            if (now()->timestamp - (int) $progress['created_at'] < self::WAIT_SECONDS) {
                throw new StillProcessingException('Threads pide esperar unos 30 segundos antes de publicar el carrusel; se vuelve a consultar en un minuto.');
            }

            $post = $this->api->publishContainer($connection->external_id, $connection->access_token, $progress['container_id']);
        } catch (ThreadsApiException $exception) {
            if ($exception->requiresReconnect()) {
                $connection->update(['status' => 'needs_reconnect', 'last_error' => $exception->getMessage()]);
            }

            throw $exception;
        }

        return ['id' => $post['id'], 'url' => $post['permalink'] !== '' ? $post['permalink'] : 'https://www.threads.net/'.ltrim($connection->name, '@')];
    }

    /**
     * Threads rechaza el carrusel si alguna imagen aún se está procesando.
     *
     * @param  array{children: list<string>, children_at?: int}  $progress
     */
    private function ensureChildrenAreReady(array $progress, string $token): void
    {
        foreach ($progress['children'] as $child) {
            $status = $this->api->containerStatus($child, $token);

            if (in_array($status['status'], ['ERROR', 'EXPIRED'], true)) {
                $detail = $status['error_message'] !== '' ? ' ('.$status['error_message'].')' : '';

                throw new RuntimeException('Threads no pudo procesar una imagen del carrusel'.$detail.'.');
            }

            if (! in_array($status['status'], ['FINISHED', 'PUBLISHED'], true)) {
                if (now()->timestamp - (int) ($progress['children_at'] ?? now()->timestamp) > self::MAX_WAIT_MINUTES * 60) {
                    throw new RuntimeException('Threads no terminó de procesar las imágenes en '.self::MAX_WAIT_MINUTES.' minutos.');
                }

                throw new StillProcessingException('Threads sigue procesando las imágenes; se vuelve a consultar en un minuto.');
            }
        }
    }
}

<?php

namespace App\Services\Publishing;

use App\Models\PublicationTarget;
use App\Models\SocialConnection;
use App\Services\Threads\ThreadsApi;
use App\Services\Threads\ThreadsApiException;
use RuntimeException;

/**
 * Publica un video nativo en Threads (media_type=VIDEO) en dos fases:
 * crea el contenedor, espera a que Threads procese el video y lo publica.
 * El avance queda en el canal para consultarlo o reintentarlo sin duplicar otros canales.
 */
class ThreadsVideoPublisher implements ResumablePublisher
{
    /** Meta recomienda esperar unos 30 segundos entre crear el contenedor y publicarlo. */
    private const WAIT_SECONDS = 30;

    private const MAX_WAIT_MINUTES = 5;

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
            throw new RuntimeException('Los posts del sitio no se publican como video en Threads.');
        }

        ReelVideo::size($publication);
        $progress = $target->progress ?? [];

        try {
            if (blank($progress['container_id'] ?? null)) {
                $progress = [
                    'container_id' => $this->api->createVideo(
                        $connection->external_id,
                        $connection->access_token,
                        ReelVideo::url($publication),
                        $text,
                    ),
                    'created_at' => now()->timestamp,
                ];
                $target->update(['progress' => $progress]);
            }

            if (now()->timestamp - (int) ($progress['created_at'] ?? 0) < self::WAIT_SECONDS) {
                throw new StillProcessingException('Threads pide esperar unos 30 segundos antes de publicar el video; se vuelve a consultar en un minuto.');
            }

            $status = $this->api->containerStatus((string) $progress['container_id'], $connection->access_token);

            if (in_array($status['status'], ['ERROR', 'EXPIRED'], true)) {
                $detail = $status['error_message'] !== '' ? ' ('.$status['error_message'].')' : '';

                throw new RuntimeException('Threads no pudo procesar el video'.$detail.'. Revisa que sea MP4, H.264/AAC, de hasta 5 minutos.');
            }

            if (! in_array($status['status'], ['FINISHED', 'PUBLISHED'], true)) {
                if (now()->timestamp - (int) ($progress['created_at'] ?? now()->timestamp) > self::MAX_WAIT_MINUTES * 60) {
                    throw new RuntimeException('Threads no terminó de procesar el video en '.self::MAX_WAIT_MINUTES.' minutos.');
                }

                throw new StillProcessingException('Threads sigue procesando el video; se vuelve a consultar en un minuto.');
            }

            // Si el estado ya es PUBLISHED, Threads devuelve el id existente con el mismo creation_id.
            $post = $this->api->publishContainer($connection->external_id, $connection->access_token, (string) $progress['container_id']);
        } catch (ThreadsApiException $exception) {
            if ($exception->requiresReconnect()) {
                $connection->update(['status' => 'needs_reconnect', 'last_error' => $exception->getMessage()]);
            }

            throw $exception;
        }

        return ['id' => $post['id'], 'url' => $post['permalink'] !== '' ? $post['permalink'] : 'https://www.threads.net/'.ltrim($connection->name, '@')];
    }
}

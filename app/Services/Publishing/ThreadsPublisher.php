<?php

namespace App\Services\Publishing;

use App\Models\PublicationTarget;
use App\Models\SocialConnection;
use App\Services\Threads\ThreadsApi;
use App\Services\Threads\ThreadsApiException;
use RuntimeException;

class ThreadsPublisher implements ResumablePublisher
{
    /** Meta recomienda esperar unos 30 segundos entre crear el contenedor y publicarlo. */
    private const WAIT_SECONDS = 30;

    public function __construct(private ThreadsApi $api) {}

    public function publishTarget(PublicationTarget $target): array
    {
        $publication = $target->publication;
        $connection = SocialConnection::active('threads');

        if (! $connection) {
            throw new RuntimeException('Threads no está conectado o requiere reconexión en Integraciones.');
        }

        $text = trim((string) $publication->threads_copy);

        if ($text === '') {
            throw new RuntimeException('Falta el texto para Threads.');
        }

        $progress = $target->progress ?? [];

        try {
            if (blank($progress['container_id'] ?? null)) {
                $pageUrl = $publication->publicUrl();
                PublicPage::ensureLive($publication, $pageUrl);

                $progress = [
                    'container_id' => $this->api->createText(
                        $connection->external_id,
                        $connection->access_token,
                        $text,
                        SocialUtm::link($pageUrl, 'threads', $publication->slug),
                    ),
                    'created_at' => now()->timestamp,
                ];
                $target->update(['progress' => $progress]);
            }

            if (now()->timestamp - (int) $progress['created_at'] < self::WAIT_SECONDS) {
                throw new StillProcessingException('Threads pide esperar unos 30 segundos antes de publicar; se vuelve a consultar en un minuto.');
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
}

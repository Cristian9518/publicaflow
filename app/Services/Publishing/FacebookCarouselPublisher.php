<?php

namespace App\Services\Publishing;

use App\Models\Publication;
use App\Models\SocialConnection;
use App\Services\Facebook\FacebookGraph;
use App\Services\Facebook\FacebookGraphException;
use RuntimeException;

/** Post de Facebook con varias fotos: sube cada una sin publicar y crea un solo post. */
class FacebookCarouselPublisher implements ChannelPublisher
{
    public function __construct(private FacebookGraph $graph) {}

    public function publish(Publication $publication): array
    {
        $connection = SocialConnection::active('facebook')
            ?? throw new RuntimeException('Facebook no está conectado o requiere reconexión en Integraciones.');

        $message = trim((string) $publication->facebook_copy);

        if ($message === '') {
            throw new RuntimeException('Falta el texto para Facebook.');
        }

        if (filled($publication->page_url)) {
            throw new RuntimeException('Los posts del sitio no llevan carrusel.');
        }

        SlideImage::count($publication);

        try {
            $photoIds = array_map(
                fn (string $url): string => $this->graph->uploadUnpublishedPhoto($connection->external_id, $connection->access_token, $url),
                SlideImage::urls($publication),
            );

            $postId = $this->graph->publishPagePhotos($connection->external_id, $connection->access_token, $message, $photoIds);
        } catch (FacebookGraphException $exception) {
            if ($exception->requiresReconnect()) {
                $connection->update(['status' => 'needs_reconnect', 'last_error' => $exception->getMessage()]);
            }

            throw $exception;
        }

        return ['id' => $postId, 'url' => 'https://www.facebook.com/'.$postId];
    }
}

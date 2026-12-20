<?php

namespace App\Services\Publishing;

use App\Models\Publication;
use App\Models\SocialConnection;
use App\Services\Facebook\FacebookGraph;
use App\Services\Facebook\FacebookGraphException;
use RuntimeException;

class FacebookPublisher implements ChannelPublisher
{
    public function __construct(private FacebookGraph $graph) {}

    public function publish(Publication $publication): array
    {
        $connection = SocialConnection::active('facebook');

        if (! $connection) {
            throw new RuntimeException('Facebook no está conectado o requiere reconexión en Integraciones.');
        }

        $message = trim((string) $publication->facebook_copy);

        if ($message === '') {
            throw new RuntimeException('Falta el texto para Facebook.');
        }

        $pageUrl = $publication->publicUrl();

        PublicPage::ensureLive($publication, $pageUrl);

        try {
            $post = $this->graph->publishLink(
                $connection->external_id,
                $connection->access_token,
                $message,
                SocialUtm::link($pageUrl, 'facebook', $publication->slug),
            );
        } catch (FacebookGraphException $exception) {
            if ($exception->requiresReconnect()) {
                $connection->update(['status' => 'needs_reconnect', 'last_error' => $exception->getMessage()]);
            }

            throw $exception;
        }

        return ['id' => $post['id'], 'url' => 'https://www.facebook.com/'.$post['id']];
    }
}

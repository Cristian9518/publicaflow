<?php

namespace App\Services\Publishing;

use App\Models\Publication;

interface ChannelPublisher
{
    /**
     * Publica el registro en un canal y devuelve el identificador y la URL públicos.
     *
     * @return array{id: string, url: ?string}
     */
    public function publish(Publication $publication): array;
}

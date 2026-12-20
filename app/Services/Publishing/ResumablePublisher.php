<?php

namespace App\Services\Publishing;

use App\Models\PublicationTarget;

/** Publicador asíncrono: guarda su avance en el canal y continúa en el siguiente ciclo. */
interface ResumablePublisher
{
    /**
     * @return array{id: string, url: ?string}
     *
     * @throws StillProcessingException cuando la red aún procesa el video
     */
    public function publishTarget(PublicationTarget $target): array;
}

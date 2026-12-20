<?php

namespace App\Services\Publishing;

use App\Models\Publication;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/** Comprueba que la página esté en línea antes de compartir su enlace. */
class PublicPage
{
    public static function ensureLive(Publication $publication, string $url): void
    {
        if (Http::timeout(10)->get($url)->successful()) {
            return;
        }

        throw new RuntimeException('La página pública aún no está disponible; se reintentará.');
    }
}

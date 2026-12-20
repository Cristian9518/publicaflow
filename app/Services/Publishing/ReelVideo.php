<?php

namespace App\Services\Publishing;

use App\Models\Publication;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use RuntimeException;

/** El video de una publicación: un MP4 subido por el titular, entregado a las redes con una URL firmada. */
class ReelVideo
{
    public const URL_HOURS = 6;

    /** Comprueba que haya un MP4 y devuelve su tamaño en bytes. */
    public static function size(Publication $publication): int
    {
        if (blank($publication->media_path) || ! str_ends_with(strtolower($publication->media_path), '.mp4')) {
            throw new RuntimeException('Falta el video MP4 vertical que subes tú en el administrador.');
        }

        $disk = Storage::disk('public');

        if (! $disk->exists($publication->media_path)) {
            throw new RuntimeException('No se encontró el video MP4 en el servidor.');
        }

        return (int) $disk->size($publication->media_path);
    }

    public static function path(Publication $publication): string
    {
        self::size($publication);

        return Storage::disk('public')->path((string) $publication->media_path);
    }

    public static function url(Publication $publication): string
    {
        return URL::temporarySignedRoute('publications.video', now()->addHours(self::URL_HOURS), ['publication' => $publication->id]);
    }
}

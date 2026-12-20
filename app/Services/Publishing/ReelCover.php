<?php

namespace App\Services\Publishing;

use App\Models\Publication;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/** Portada opcional de los videos (Reels y TikTok): la imagen del registro, en JPEG como exige Instagram. */
class ReelCover
{
    private const MAX_BYTES = 8_000_000;

    /** Guarda la foto subida como JPEG (PNG y WebP se convierten, con fondo blanco). */
    public static function store(UploadedFile $file): string
    {
        $path = 'publications/covers/'.Str::random(40).'.jpg';

        if ($file->getMimeType() === 'image/jpeg') {
            Storage::disk('public')->put($path, $file->getContent());

            return $path;
        }

        $source = @imagecreatefromstring($file->getContent())
            ?: throw new RuntimeException('No se pudo leer la foto de portada.');
        $canvas = imagecreatetruecolor(imagesx($source), imagesy($source));
        imagefill($canvas, 0, 0, imagecolorallocate($canvas, 255, 255, 255));
        imagecopy($canvas, $source, 0, 0, 0, 0, imagesx($source), imagesy($source));

        ob_start();
        imagejpeg($canvas, null, 90);
        Storage::disk('public')->put($path, (string) ob_get_clean());

        return $path;
    }

    public static function path(Publication $publication): ?string
    {
        if (blank($publication->image_path)) {
            return null;
        }

        $extension = strtolower(pathinfo((string) $publication->image_path, PATHINFO_EXTENSION));

        $disk = Storage::disk('public');

        if (! in_array($extension, ['jpg', 'jpeg'], true)
            || ! $disk->exists($publication->image_path)
            || $disk->size($publication->image_path) > self::MAX_BYTES) {
            return null;
        }

        return $disk->path($publication->image_path);
    }

    public static function url(Publication $publication): ?string
    {
        if (self::path($publication) === null) {
            return null;
        }

        return Storage::disk('public')->url($publication->image_path);
    }
}

<?php

namespace App\Services\Publishing;

use App\Models\Publication;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use RuntimeException;

/** Imágenes de un carrusel: se entregan a Meta como JPEG reducido, con URL firmada y temporal. */
class SlideImage
{
    public const MIN = 2;

    public const MAX = 10;

    public const MAX_WIDTH = 1440;

    public const URL_HOURS = 6;

    /** Facebook no admite fotos de más de 4 MB. */
    public const MAX_DIRECT_BYTES = 4_000_000;

    /** Comprueba que el carrusel tenga entre 2 y 10 imágenes y devuelve cuántas son. */
    public static function count(Publication $publication): int
    {
        $count = count($publication->slides ?? []);

        if ($count < self::MIN || $count > self::MAX) {
            throw new RuntimeException('Un carrusel necesita entre '.self::MIN.' y '.self::MAX.' imágenes que subes tú en el administrador.');
        }

        return $count;
    }

    /** @return list<string> */
    public static function urls(Publication $publication): array
    {
        $disk = Storage::disk('public');

        return array_map(function (string $path, int $index) use ($publication, $disk): string {
            if (self::isReadyForMeta($path)) {
                return $disk->url($path);
            }

            return URL::temporarySignedRoute('publications.slide', now()->addHours(self::URL_HOURS), ['publication' => $publication->id, 'index' => $index]);
        }, array_values($publication->slides ?? []), array_keys(array_values($publication->slides ?? [])));
    }

    /** Un JPEG que ya cumple ancho y peso se entrega tal cual; el resto pasa por la conversión firmada. */
    private static function isReadyForMeta(string $path): bool
    {
        $disk = Storage::disk('public');

        if (! in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), ['jpg', 'jpeg'], true)
            || ! $disk->exists($path)
            || $disk->size($path) > self::MAX_DIRECT_BYTES) {
            return false;
        }

        $size = @getimagesize($disk->path($path));

        return $size !== false && $size[0] <= self::MAX_WIDTH;
    }

    public function jpeg(Publication $publication, int $index): string
    {
        $path = array_values($publication->slides ?? [])[$index] ?? throw new RuntimeException('No existe esa imagen del carrusel.');

        if (! function_exists('imagecreatefromstring') || ! function_exists('imagejpeg')) {
            throw new RuntimeException('El servidor no puede convertir imágenes a JPEG (falta la extensión GD).');
        }

        $binary = Storage::disk('public')->get($path);
        $source = $binary === null ? false : @imagecreatefromstring($binary);

        if ($source === false) {
            throw new RuntimeException('No se pudo leer una imagen del carrusel.');
        }

        if (imagesx($source) > self::MAX_WIDTH) {
            $source = imagescale($source, self::MAX_WIDTH) ?: $source;
        }

        $width = imagesx($source);
        $height = imagesy($source);
        $canvas = imagecreatetruecolor($width, $height);
        imagefill($canvas, 0, 0, imagecolorallocate($canvas, 255, 255, 255));
        imagecopy($canvas, $source, 0, 0, 0, 0, $width, $height);

        ob_start();
        imagejpeg($canvas, null, 88);

        return (string) ob_get_clean();
    }
}

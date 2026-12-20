<?php

namespace App\Services\Publishing;

use App\Models\Publication;
use Illuminate\Support\Facades\Storage;

/** Borra del servidor los archivos de publicaciones ya terminadas o abandonados. */
class PublicationMediaCleaner
{
    private const DIRECTORY = 'publications';

    /** Margen para no borrar un archivo que se está subiendo o guardando. */
    private const ORPHAN_HOURS = 24;

    /**
     * Borra los archivos de una publicación que ya salió en todos sus canales.
     *
     * @return list<string> Archivos borrados (o que se borrarían con $dryRun).
     */
    public function cleanPublished(Publication $publication, bool $dryRun = false): array
    {
        if (! $this->isFullyPublished($publication)) {
            return [];
        }

        $others = $this->referencedPaths($publication->id);
        $paths = array_values(array_filter(
            $this->pathsOf($publication),
            fn (string $path): bool => ! isset($others[$path]) && Storage::disk('public')->exists($path),
        ));

        if (! $dryRun) {
            Storage::disk('public')->delete($paths);
            $publication->update(['media_path' => null, 'image_path' => null, 'slides' => null]);
        }

        return $paths;
    }

    /**
     * Borra archivos subidos que ningún registro usa (reemplazados o abandonados).
     *
     * @return list<string>
     */
    public function cleanOrphans(bool $dryRun = false): array
    {
        $disk = Storage::disk('public');
        $referenced = $this->referencedPaths();
        $limit = now()->subHours(self::ORPHAN_HOURS)->timestamp;

        $orphans = array_values(array_filter(
            $disk->allFiles(self::DIRECTORY),
            fn (string $path): bool => ! isset($referenced[$path]) && $disk->lastModified($path) < $limit,
        ));

        if (! $dryRun) {
            $disk->delete($orphans);
        }

        return $orphans;
    }

    private function isFullyPublished(Publication $publication): bool
    {
        return $publication->targets()->exists() && ! $publication->targets()->where('status', '!=', 'published')->exists();
    }

    /** @return list<string> */
    private function pathsOf(Publication $publication): array
    {
        $slides = is_array($publication->slides) ? $publication->slides : [];

        return array_values(array_filter([$publication->media_path, $publication->image_path, ...$slides]));
    }

    /** @return array<string, true> */
    private function referencedPaths(?int $exceptId = null): array
    {
        $paths = [];

        Publication::query()
            ->when($exceptId, fn ($query) => $query->whereKeyNot($exceptId))
            ->select(['id', 'media_path', 'image_path', 'slides'])
            ->each(function (Publication $publication) use (&$paths): void {
                foreach ($this->pathsOf($publication) as $path) {
                    $paths[$path] = true;
                }
            });

        return $paths;
    }
}

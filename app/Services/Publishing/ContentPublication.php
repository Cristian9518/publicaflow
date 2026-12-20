<?php

namespace App\Services\Publishing;

use App\Models\Content;
use App\Models\Publication;
use App\Models\PublicationTarget;
use App\Services\Drive\DriveFolder;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/** Une el calendario de Contenido con el motor de publicación en redes. */
class ContentPublication
{
    /** Canales que ofrece un contenido: los de video si tiene MP4; enlace del post si ya está en el sitio. */
    public const VIDEO_CHANNELS = ['facebook_reel', 'instagram_reel', 'threads_video', 'youtube', 'tiktok'];

    public const CAROUSEL_CHANNELS = ['facebook_carousel', 'instagram_carousel', 'threads_carousel'];

    public const SITE_CHANNELS = ['facebook', 'threads'];

    /**
     * Publica (o programa) un contenido: con video, en Facebook Reel, Instagram Reel, Threads video, YouTube y TikTok;
     * con enlace del sitio, en Facebook y Threads.
     *
     * @param  list<string>  $channels
     */
    public function queue(Content $content, array $channels, ?string $pageUrl, ?CarbonImmutable $at = null, ?UploadedFile $media = null): CarbonImmutable
    {
        $channels = array_values(array_unique($channels));
        $allowed = $pageUrl ? self::SITE_CHANNELS : [...self::VIDEO_CHANNELS, ...self::CAROUSEL_CHANNELS];

        if ($channels === [] || array_diff($channels, $allowed) !== []) {
            throw new RuntimeException($pageUrl
                ? 'Si indicas el enlace del post del sitio, solo puedes compartirlo en Facebook y Threads.'
                : 'Sin enlace del sitio, las redes disponibles son '.implode(', ', [...self::VIDEO_CHANNELS, ...self::CAROUSEL_CHANNELS]).'; necesitan un video MP4 o un carrusel de imágenes.');
        }

        $publication = $this->sync($content, $pageUrl);

        if ($media) {
            $publication->update(['media_path' => $media->store('publications/media', 'public')]);
        }

        return app(PublicationScheduler::class)->schedule($publication->fresh(), $channels, $at);
    }

    /** Resumen del estado de publicación de un contenido. */
    public function summary(Content $content): ?array
    {
        $publication = $content->publication;

        if (! $publication) {
            return null;
        }

        return [
            'publication_id' => $publication->id,
            'status' => $publication->status,
            'has_video' => filled($publication->media_path),
            'has_carousel' => count($publication->slides ?? []) > 0,
            'carousel_images' => count($publication->slides ?? []),
            'page_url' => $publication->page_url,
            'scheduled_at' => $publication->scheduled_at?->toIso8601String(),
            'channels' => $publication->targets->mapWithKeys(fn (PublicationTarget $target): array => [$target->channel => [
                'status' => $target->status,
                'url' => $target->external_url,
                'error' => $target->last_error,
            ]])->all(),
        ];
    }

    /** Crea o actualiza el registro de publicación copiando los textos del contenido. */
    public function sync(Content $content, ?string $pageUrl): Publication
    {
        $publication = Publication::query()->firstOrNew(['content_id' => $content->id]);
        $facebook = trim((string) $content->copy_facebook);
        $instagram = trim((string) $content->copy_instagram);

        $publication->fill([
            'title' => $content->title,
            'page_url' => $pageUrl ?: null,
            'category' => $pageUrl ? 'site_post' : 'content',
            'summary' => Str::limit(trim(strip_tags((string) ($content->hook ?: $content->title))), 590, '…'),
            'facebook_copy' => $facebook !== '' ? $facebook : null,
            'instagram_copy' => $instagram !== '' ? $instagram : null,
            'threads_copy' => ($facebook !== '' || $instagram !== '') ? Str::limit($facebook !== '' ? $facebook : $instagram, 440, '…') : null,
        ]);

        $publication->youtube_title = $publication->youtube_title ?: Str::limit($content->title, 90, '');
        $publication->youtube_copy = $instagram !== '' ? $instagram : ($facebook ?: null);
        $publication->tiktok_copy = trim((string) $content->copy_tiktok) ?: null;

        if (! $publication->exists) {
            $base = Str::slug(trim(($content->code ?? '').' '.$content->title)) ?: 'contenido';
            $publication->slug = Publication::query()->where('slug', $base)->exists() ? $base.'-'.$content->id : $base;
            $publication->status = 'draft';
        }

        $publication->save();

        return $publication;
    }

    /** Al terminar un canal, guarda el enlace en el contenido y lo marca publicado cuando salieron todos. */
    public function syncBack(PublicationTarget $target): void
    {
        $this->archiveDriveFiles($target->publication);

        $content = $target->publication->content;

        if (! $content || $target->status !== 'published' || blank($target->external_url)) {
            return;
        }

        $network = match (Publication::providerFor($target->channel)) {
            'facebook' => 'facebook',
            'instagram' => 'instagram',
            'tiktok' => 'tiktok',
            default => 'other',
        };

        $links = $content->published_links ?? [];
        $links[$network] = $target->external_url;
        $attributes = ['published_links' => $links];

        if (! $target->publication->targets()->where('status', '!=', 'published')->exists()) {
            $attributes['status'] = Content::STATUS_PUBLISHED;
        }

        $content->forceFill($attributes)->save();
    }

    /** Cuando salió en todas las redes elegidas, los archivos de Drive pasan a «Publicados». */
    private function archiveDriveFiles(Publication $publication): void
    {
        $ids = array_values(array_filter([$publication->drive_file_id, ...($publication->drive_slide_ids ?? [])]));

        if ($ids === [] || $publication->targets()->where('status', '!=', 'published')->exists()) {
            return;
        }

        foreach ($ids as $id) {
            try {
                app(DriveFolder::class)->markPublished($id);
            } catch (Throwable $exception) {
                report($exception);
            }
        }
    }
}

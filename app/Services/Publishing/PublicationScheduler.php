<?php

namespace App\Services\Publishing;

use App\Models\Publication;
use App\Models\SocialConnection;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class PublicationScheduler
{
    public const SCHEDULABLE_STATUSES = ['draft', 'ready', 'approved'];

    /**
     * Programa los canales elegidos tras comprobar que cada uno puede publicarse.
     * Sin hora, queda para el próximo ciclo del programador (publicar ahora).
     *
     * @param  list<string>  $channels
     */
    public function schedule(Publication $publication, array $channels, ?CarbonImmutable $at = null): CarbonImmutable
    {
        $channels = array_values(array_unique($channels));
        $at ??= CarbonImmutable::now(config('content.timezone', 'America/Bogota'));
        $this->guard($publication, $channels, $at);
        $localAt = $at->setTimezone(config('app.timezone', 'UTC'));

        DB::transaction(function () use ($publication, $channels, $localAt): void {
            $publication->forceFill(['status' => 'scheduled', 'scheduled_at' => $localAt])->save();

            $publication->targets()
                ->whereNotIn('channel', $channels)
                ->whereNotIn('status', ['published', 'publishing'])
                ->delete();

            foreach ($channels as $channel) {
                $target = $publication->targets()->firstOrNew(['channel' => $channel]);

                if (in_array($target->status, ['published', 'publishing'], true)) {
                    continue;
                }

                $target->fill(['status' => 'scheduled', 'scheduled_at' => $localAt, 'attempts' => 0, 'last_error' => null, 'progress' => null])->save();
            }
        });

        return $at;
    }

    /** Vuelve la publicación a «lista para revisión»; lo ya publicado no se toca. */
    public function cancel(Publication $publication): void
    {
        if ($publication->status !== 'scheduled') {
            throw new RuntimeException('Solo se puede cancelar una publicación programada.');
        }

        if ($publication->targets()->where('status', 'publishing')->exists()) {
            throw new RuntimeException('Ya se está publicando; espera a que termine.');
        }

        DB::transaction(function () use ($publication): void {
            $publication->targets()->where('status', '!=', 'published')->update(['status' => 'pending', 'scheduled_at' => null]);
            $publication->forceFill(['status' => 'ready', 'scheduled_at' => null])->save();
        });
    }

    /** @param list<string> $channels */
    private function guard(Publication $publication, array $channels, CarbonImmutable $at): void
    {
        if (! in_array($publication->status, self::SCHEDULABLE_STATUSES, true)) {
            throw new RuntimeException('Solo se puede programar una publicación en borrador, lista para revisión o aprobada.');
        }

        if ($channels === [] || array_diff($channels, array_keys(Publication::CHANNELS)) !== []) {
            throw new RuntimeException('Elige al menos un canal válido: '.implode(', ', array_keys(Publication::CHANNELS)).'.');
        }

        if ($at->lessThan(now()->subMinute())) {
            throw new RuntimeException('La fecha y hora ya pasaron; elige una futura o publica ahora sin indicar hora.');
        }

        foreach ($channels as $channel) {
            $this->guardChannel($publication, $channel);
        }
    }

    private function guardChannel(Publication $publication, string $channel): void
    {
        $label = Publication::CHANNELS[$channel];

        match ($channel) {
            'facebook' => $this->guardLink($publication, 'facebook_copy', 'Facebook'),
            'threads' => $this->guardLink($publication, 'threads_copy', 'Threads'),
            'instagram' => throw new RuntimeException('Instagram se publica como video (Instagram Reel) desde este módulo.'),
            'facebook_reel' => $this->guardReel($publication, 'facebook_copy', 'Facebook'),
            'instagram_reel' => $this->guardReel($publication, 'instagram_copy', 'Instagram'),
            'threads_video' => $this->guardThreadsVideo($publication),
            'facebook_carousel' => $this->guardCarousel($publication, 'facebook_copy', 'Facebook'),
            'instagram_carousel' => $this->guardCarousel($publication, 'instagram_copy', 'Instagram'),
            'threads_carousel' => $this->guardCarousel($publication, 'threads_copy', 'Threads'),
            'youtube' => ReelVideo::size($publication),
            'tiktok' => $this->guardTikTok($publication),
        };

        if (! SocialConnection::active(Publication::providerFor($channel))) {
            throw new RuntimeException($label.' no está conectado o requiere reconexión en Integraciones.');
        }
    }

    private function guardLink(Publication $publication, string $copyField, string $network): void
    {
        if (blank($publication->page_url)) {
            throw new RuntimeException('Para publicar en '.$network.' indica el enlace de una página de tu sitio.');
        }

        if (blank($publication->{$copyField})) {
            throw new RuntimeException('Falta el texto de '.$network.'.');
        }
    }

    private function guardTikTok(Publication $publication): void
    {
        ReelVideo::size($publication);

        if (blank(TikTokPublisher::caption($publication))) {
            throw new RuntimeException('Falta el texto de TikTok.');
        }
    }

    private function guardReel(Publication $publication, string $copyField, string $network): void
    {
        if (filled($publication->page_url)) {
            throw new RuntimeException('Los posts del sitio no llevan Reel.');
        }

        if (blank($publication->{$copyField})) {
            throw new RuntimeException('Falta el texto de '.$network.' para el Reel.');
        }

        ReelVideo::size($publication);
    }

    private function guardThreadsVideo(Publication $publication): void
    {
        if (filled($publication->page_url)) {
            throw new RuntimeException('Los posts del sitio no se publican como video en Threads.');
        }

        if (blank($publication->threads_copy)) {
            throw new RuntimeException('Falta el texto de Threads para el video.');
        }

        ReelVideo::size($publication);
    }

    private function guardCarousel(Publication $publication, string $copyField, string $network): void
    {
        if (filled($publication->page_url)) {
            throw new RuntimeException('Los posts del sitio no llevan carrusel.');
        }

        if (blank($publication->{$copyField})) {
            throw new RuntimeException('Falta el texto de '.$network.' para el carrusel.');
        }

        SlideImage::count($publication);
    }
}

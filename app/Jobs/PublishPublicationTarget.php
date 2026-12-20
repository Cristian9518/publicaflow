<?php

namespace App\Jobs;

use App\Models\PublicationTarget;
use App\Services\Publishing\ChannelPublisher;
use App\Services\Publishing\ContentPublication;
use App\Services\Publishing\FacebookCarouselPublisher;
use App\Services\Publishing\FacebookPublisher;
use App\Services\Publishing\FacebookReelPublisher;
use App\Services\Publishing\InstagramCarouselPublisher;
use App\Services\Publishing\InstagramReelPublisher;
use App\Services\Publishing\PublicationMediaCleaner;
use App\Services\Publishing\ResumablePublisher;
use App\Services\Publishing\StillProcessingException;
use App\Services\Publishing\ThreadsCarouselPublisher;
use App\Services\Publishing\ThreadsPublisher;
use App\Services\Publishing\ThreadsVideoPublisher;
use App\Services\Publishing\TikTokPublisher;
use App\Services\Publishing\YouTubePublisher;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

class PublishPublicationTarget implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 120;

    public function __construct(public readonly int $targetId)
    {
        $this->onQueue('publishing');
    }

    public function handle(): void
    {
        $claimed = PublicationTarget::query()
            ->whereKey($this->targetId)
            ->whereIn('status', ['scheduled', 'failed'])
            ->update(['status' => 'publishing', 'attempts' => DB::raw('attempts + 1'), 'last_error' => null]);

        if ($claimed === 0) {
            return;
        }

        $target = PublicationTarget::with('publication')->findOrFail($this->targetId);

        try {
            $publisher = $this->publisherFor($target->channel);
            $result = $publisher instanceof ResumablePublisher
                ? $publisher->publishTarget($target)
                : $publisher->publish($target->publication);

            $target->update([
                'status' => 'published',
                'published_at' => now(),
                'external_id' => $result['id'],
                'external_url' => $result['url'],
                'last_error' => null,
                'progress' => null,
            ]);

            if (! $target->publication->targets()->where('status', '!=', 'published')->exists()) {
                $target->publication->update(['status' => 'published']);
            }

            try {
                app(PublicationMediaCleaner::class)->cleanPublished($target->publication);
            } catch (Throwable $exception) {
                report($exception);
            }

            try {
                app(ContentPublication::class)->syncBack($target->refresh());
            } catch (Throwable $exception) {
                report($exception);
            }
        } catch (StillProcessingException $exception) {
            // La red aún procesa el video: no es un fallo; se conserva el avance y se vuelve a consultar en un minuto.
            // Esperar no consume reintentos: se reservan para fallos reales.
            $target->update(['status' => 'scheduled', 'scheduled_at' => now()->addMinute(), 'attempts' => max(0, $target->attempts - 1), 'last_error' => $exception->getMessage()]);
        } catch (Throwable $exception) {
            $target->update(['status' => 'failed', 'last_error' => mb_substr($exception->getMessage(), 0, 500), 'progress' => null]);
            report($exception);
        }
    }

    private function publisherFor(string $channel): ChannelPublisher|ResumablePublisher
    {
        return match ($channel) {
            'facebook' => app(FacebookPublisher::class),
            'threads' => app(ThreadsPublisher::class),
            'facebook_reel' => app(FacebookReelPublisher::class),
            'instagram_reel' => app(InstagramReelPublisher::class),
            'threads_video' => app(ThreadsVideoPublisher::class),
            'facebook_carousel' => app(FacebookCarouselPublisher::class),
            'instagram_carousel' => app(InstagramCarouselPublisher::class),
            'threads_carousel' => app(ThreadsCarouselPublisher::class),
            'youtube' => app(YouTubePublisher::class),
            'tiktok' => app(TikTokPublisher::class),
            default => throw new RuntimeException('El canal '.$channel.' todavía no está conectado.'),
        };
    }
}

<?php

namespace Tests\Feature;

use App\Jobs\PublishPublicationTarget;
use App\Models\Content;
use App\Models\Publication;
use App\Models\PublicationTarget;
use App\Models\SocialConnection;
use App\Models\User;
use App\Services\Publishing\PublicationScheduler;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

class ThreadsVideoPublishingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        config([
            'services.threads.app_id' => '555',
            'services.threads.app_secret' => 'secreto-de-prueba',
            'content.site_url' => 'https://example.com',
            'content.poll_seconds' => 0,
        ]);
    }

    private function admin(): User
    {
        return User::factory()->create(['is_admin' => true]);
    }

    private function connectThreads(array $overrides = []): SocialConnection
    {
        return SocialConnection::create([
            'provider' => 'threads', 'external_id' => '777', 'name' => '@demo', 'access_token' => 'token-de-prueba',
            'expires_at' => now()->addDays(50), ...$overrides,
        ]);
    }

    private function videoTarget(array $overrides = []): PublicationTarget
    {
        Storage::disk('public')->put('publications/media/v.mp4', 'video-bytes');

        $publication = Publication::factory()->create([
            'status' => 'scheduled',
            'slug' => 'video-x',
            'media_path' => 'publications/media/v.mp4',
            'threads_copy' => 'Mira este video',
            ...$overrides,
        ]);

        return PublicationTarget::factory()->create([
            'publication_id' => $publication->id,
            'channel' => 'threads_video',
            'status' => 'scheduled',
        ]);
    }

    public function test_threads_video_creates_one_container_waits_and_publishes_after_it_is_ready(): void
    {
        $this->connectThreads();
        Http::fake([
            'graph.threads.net/v1.0/777/threads' => Http::response(['id' => 'V1']),
            'graph.threads.net/v1.0/V1*' => Http::sequence()
                ->push(['status' => 'IN_PROGRESS'])
                ->push(['status' => 'FINISHED']),
            'graph.threads.net/v1.0/777/threads_publish' => Http::response(['id' => 'T9']),
            'graph.threads.net/v1.0/T9*' => Http::response(['permalink' => 'https://www.threads.net/@demo/post/XYZ']),
        ]);
        $target = $this->videoTarget();

        PublishPublicationTarget::dispatchSync($target->id);

        $target->refresh();
        $this->assertSame('scheduled', $target->status);
        $this->assertSame(0, $target->attempts);
        $this->assertSame('V1', $target->progress['container_id']);
        $this->assertStringContainsString('30 segundos', $target->last_error);
        Http::assertNotSent(fn (Request $request) => str_ends_with($request->url(), '/threads_publish'));

        $this->travel(31)->seconds();
        PublishPublicationTarget::dispatchSync($target->id);

        $target->refresh();
        $this->assertSame('scheduled', $target->status);
        $this->assertSame('V1', $target->progress['container_id']);
        $this->assertStringContainsString('sigue procesando', $target->last_error);
        Http::assertNotSent(fn (Request $request) => str_ends_with($request->url(), '/threads_publish'));

        $this->travel(1)->minutes();
        PublishPublicationTarget::dispatchSync($target->id);

        $target->refresh();
        $this->assertSame('published', $target->status);
        $this->assertSame('T9', $target->external_id);
        $this->assertSame('https://www.threads.net/@demo/post/XYZ', $target->external_url);
        $this->assertNull($target->progress);
        $this->assertCount(1, Http::recorded(fn (Request $request) => str_ends_with($request->url(), '/777/threads')));
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/777/threads')
            && $request['media_type'] === 'VIDEO'
            && $request['text'] === 'Mira este video'
            && str_contains($request['video_url'], '/publications/')
            && str_contains($request['video_url'], 'signature='));
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/777/threads_publish')
            && $request['creation_id'] === 'V1');
    }

    public function test_threads_video_rejected_by_meta_fails_with_the_reason_and_clears_progress(): void
    {
        $this->connectThreads();
        Http::fake([
            'graph.threads.net/v1.0/777/threads' => Http::response(['id' => 'V1']),
            'graph.threads.net/v1.0/V1*' => Http::response(['status' => 'ERROR', 'error_message' => 'INVALID_DURATION']),
        ]);
        $target = $this->videoTarget();

        PublishPublicationTarget::dispatchSync($target->id);
        $this->travel(31)->seconds();
        PublishPublicationTarget::dispatchSync($target->id);

        $target->refresh();
        $this->assertSame('failed', $target->status);
        $this->assertStringContainsString('INVALID_DURATION', $target->last_error);
        $this->assertNull($target->progress);
        Http::assertNotSent(fn (Request $request) => str_ends_with($request->url(), '/threads_publish'));
    }

    public function test_a_published_container_is_safe_to_publish_again_without_duplicating(): void
    {
        $this->connectThreads();
        Http::fake([
            'graph.threads.net/v1.0/V1*' => Http::response(['status' => 'PUBLISHED']),
            'graph.threads.net/v1.0/777/threads_publish' => Http::response(['id' => 'T9']),
            'graph.threads.net/v1.0/T9*' => Http::response(['permalink' => 'https://www.threads.net/@demo/post/XYZ']),
        ]);
        $target = $this->videoTarget();
        $target->update(['progress' => ['container_id' => 'V1', 'created_at' => now()->subMinute()->timestamp]]);

        PublishPublicationTarget::dispatchSync($target->id);

        $this->assertSame('published', $target->fresh()->status);
        $this->assertSame('T9', $target->fresh()->external_id);
    }

    public function test_retrying_a_failed_threads_video_does_not_touch_other_published_channels(): void
    {
        $this->connectThreads();
        $publication = Publication::factory()->create([
            'status' => 'scheduled', 'slug' => 'video-y', 'media_path' => 'publications/media/v.mp4',
            'threads_copy' => 'Mira este video',
        ]);
        $threads = PublicationTarget::factory()->create([
            'publication_id' => $publication->id, 'channel' => 'threads_video', 'status' => 'failed',
            'attempts' => 5, 'last_error' => 'Error anterior',
        ]);
        $youtube = PublicationTarget::factory()->create([
            'publication_id' => $publication->id, 'channel' => 'youtube', 'status' => 'published',
            'external_id' => 'YT1', 'external_url' => 'https://www.youtube.com/watch?v=YT1',
        ]);

        $this->actingAs($this->admin())
            ->put(route('publications.retry', [$publication, 'threads_video']))
            ->assertSessionHas('status');

        $threads->refresh();
        $this->assertSame('scheduled', $threads->status);
        $this->assertSame(0, $threads->attempts);
        $this->assertNull($threads->last_error);
        $this->assertSame('published', $youtube->fresh()->status);
        $this->assertSame('YT1', $youtube->fresh()->external_id);
    }

    public function test_threads_video_needs_an_mp4_text_and_connection_before_scheduling(): void
    {
        $scheduler = app(PublicationScheduler::class);
        $at = CarbonImmutable::now()->addHour();
        Storage::disk('public')->put('publications/media/a.mp4', 'x');
        $attempt = function (Publication $publication) use ($scheduler, $at): string {
            try {
                $scheduler->schedule($publication, ['threads_video'], $at);

                return 'ok';
            } catch (RuntimeException $exception) {
                return $exception->getMessage();
            }
        };

        $ready = fn (array $extra = []) => Publication::factory()->create([
            'status' => 'ready', 'media_path' => 'publications/media/a.mp4', 'threads_copy' => 'Texto', ...$extra,
        ]);

        $this->assertStringContainsString('no está conectado', $attempt($ready()));

        $this->connectThreads();
        $this->assertStringContainsString('video MP4', $attempt(Publication::factory()->create(['status' => 'ready', 'threads_copy' => 'Texto'])));
        $this->assertStringContainsString('Falta el texto', $attempt(Publication::factory()->create(['status' => 'ready', 'media_path' => 'publications/media/a.mp4'])));
        $this->assertStringContainsString('no se publican como video', $attempt($ready(['page_url' => 'https://example.com/x/'])));
        $this->assertSame('ok', $attempt($ready()));
    }

    public function test_content_panel_can_publish_a_video_to_threads_video(): void
    {
        $this->connectThreads();
        $content = Content::query()->create([
            'code' => 'V01', 'title' => 'Video para Threads', 'planned_date' => now()->toDateString(),
            'status' => 'edited', 'copy_facebook' => 'Copy de Facebook', 'copy_instagram' => 'Copy de Instagram',
        ]);

        $this->actingAs($this->admin())->put(route('contents.publish', $content), [
            'action' => 'publish_now',
            'publish_channels' => ['threads_video'],
            'media' => UploadedFile::fake()->create('clip.mp4', 500, 'video/mp4'),
            'media_authorized' => '1',
        ])->assertRedirect()->assertSessionHas('status');

        $publication = $content->fresh()->publication;
        $this->assertSame('Copy de Facebook', $publication->threads_copy);
        $this->assertSame(['threads_video'], $publication->targets->pluck('channel')->all());
        $this->assertSame(['scheduled'], $publication->targets->pluck('status')->unique()->all());
    }

    public function test_composer_publishes_a_video_to_threads_as_threads_video(): void
    {
        $this->connectThreads();

        $this->actingAs($this->admin())->post(route('composer.store'), [
            'action' => 'publish_now',
            'content_type' => 'video',
            'networks' => ['threads'],
            'text' => 'Texto común',
            'text_threads' => 'Texto para Threads',
            'media' => UploadedFile::fake()->create('clip.mp4', 500, 'video/mp4'),
            'media_authorized' => '1',
        ])->assertRedirect()->assertSessionHas('status');

        $publication = Publication::query()->firstOrFail();
        $this->assertSame('Texto para Threads', $publication->threads_copy);
        $this->assertSame(['threads_video'], $publication->targets->pluck('channel')->all());
        $this->assertSame('Threads video', Publication::CHANNELS['threads_video']);
        $this->assertSame('threads', Publication::providerFor('threads_video'));
    }

    public function test_composer_explains_when_a_network_does_not_fit_the_format(): void
    {
        $this->actingAs($this->admin())->post(route('composer.store'), [
            'action' => 'draft',
            'content_type' => 'link',
            'networks' => ['instagram'],
            'text' => 'x',
            'page_url' => 'https://example.com/nota/',
        ])->assertSessionHasErrors(['networks' => 'Instagram no admite un post con enlace: desmárcalo.']);
    }
}

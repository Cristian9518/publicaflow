<?php

namespace Tests\Feature;

use App\Models\Content;
use App\Models\Publication;
use App\Models\PublicationTarget;
use App\Models\SocialConnection;
use App\Models\User;
use App\Services\Publishing\ContentPublication;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ContentPublishingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        config([
            'content.site_url' => 'https://example.com',
            'content.timezone' => 'America/Bogota',
            'services.facebook.graph_version' => 'v27.0',
        ]);
        $this->actingAs(User::factory()->create(['is_admin' => true]));
    }

    private function connect(string ...$providers): void
    {
        foreach ($providers as $provider) {
            SocialConnection::create(['provider' => $provider, 'external_id' => '1', 'name' => '@demo', 'access_token' => 'token']);
        }
    }

    private function content(array $overrides = []): Content
    {
        return Content::query()->create([
            'code' => 'V01', 'title' => 'Mi primer video', 'planned_date' => now()->toDateString(), 'status' => 'edited',
            'hook' => 'Un gancho', 'copy_facebook' => 'Copy de Facebook', 'copy_instagram' => 'Copy de Instagram',
            'copy_tiktok' => 'Copy de TikTok', ...$overrides,
        ]);
    }

    private function mp4(): UploadedFile
    {
        return UploadedFile::fake()->create('clip.mp4', 500, 'video/mp4');
    }

    public function test_publishing_a_video_creates_the_record_and_queues_all_video_channels(): void
    {
        $this->connect('facebook', 'instagram', 'threads', 'youtube', 'tiktok');
        $content = $this->content();

        $this->put(route('contents.publish', $content), [
            'action' => 'publish_now',
            'publish_channels' => ['facebook_reel', 'instagram_reel', 'threads_video', 'youtube', 'tiktok'],
            'media' => $this->mp4(),
            'media_authorized' => '1',
        ])->assertRedirect()->assertSessionHas('status');

        $publication = Publication::query()->where('content_id', $content->id)->firstOrFail();
        $this->assertSame('Copy de Facebook', $publication->facebook_copy);
        $this->assertSame('Copy de Instagram', $publication->instagram_copy);
        $this->assertSame('Copy de Facebook', $publication->threads_copy);
        $this->assertSame('Copy de TikTok', $publication->tiktok_copy);
        $this->assertStringEndsWith('.mp4', $publication->media_path);
        $this->assertSame('scheduled', $publication->status);
        $this->assertEqualsCanonicalizing(
            ['facebook_reel', 'instagram_reel', 'threads_video', 'youtube', 'tiktok'],
            $publication->targets->pluck('channel')->all(),
        );
        $this->assertSame(['scheduled'], $publication->targets->pluck('status')->unique()->all());
    }

    public function test_the_copies_typed_in_the_form_are_saved_before_publishing(): void
    {
        $this->connect('facebook');
        $content = $this->content();

        $this->put(route('contents.publish', $content), [
            'action' => 'publish_now', 'publish_channels' => ['facebook_reel'], 'copy_facebook' => 'Copy corregido',
            'media' => $this->mp4(), 'media_authorized' => '1',
        ])->assertSessionHas('status');

        $this->assertSame('Copy corregido', $content->fresh()->copy_facebook);
        $this->assertSame('Copy corregido', $content->publication->facebook_copy);
    }

    public function test_video_without_an_mp4_explains_what_is_missing(): void
    {
        $this->connect('facebook');
        $content = $this->content();

        $this->put(route('contents.publish', $content), ['action' => 'publish_now', 'publish_channels' => ['facebook_reel']])
            ->assertSessionHas('error', fn ($message) => str_contains($message, 'video MP4'));

        $this->assertSame('draft', $content->publication->status);
        $this->assertSame(0, $content->publication->targets()->count());
    }

    public function test_a_video_needs_authorization_and_must_be_mp4(): void
    {
        $content = $this->content();

        $this->put(route('contents.publish', $content), ['action' => 'publish_now', 'publish_channels' => ['facebook_reel'], 'media' => $this->mp4()])
            ->assertSessionHasErrors('media_authorized');
        $this->put(route('contents.publish', $content), ['action' => 'publish_now', 'publish_channels' => ['facebook_reel'], 'media' => UploadedFile::fake()->create('clip.mov', 10, 'video/quicktime'), 'media_authorized' => '1'])
            ->assertSessionHasErrors('media');
    }

    public function test_a_site_post_link_only_goes_to_facebook_and_threads(): void
    {
        $this->connect('facebook', 'threads', 'instagram');
        $content = $this->content(['code' => 'WEB01', 'title' => 'Mi artículo']);
        $page = 'https://example.com/noticias/mi-articulo/';

        $this->put(route('contents.publish', $content), ['action' => 'publish_now', 'publish_channels' => ['instagram_reel'], 'page_url' => $page])
            ->assertSessionHas('error', fn ($message) => str_contains($message, 'solo puedes compartirlo en Facebook y Threads'));
        $this->put(route('contents.publish', $content), ['action' => 'publish_now', 'publish_channels' => ['facebook'], 'page_url' => 'https://otro.example/x/'])
            ->assertSessionHasErrors('page_url');
        $this->put(route('contents.publish', $content), ['action' => 'publish_now', 'publish_channels' => ['facebook', 'threads'], 'page_url' => $page])
            ->assertSessionHas('status');

        $publication = $content->fresh()->publication;
        $this->assertSame('site_post', $publication->category);
        $this->assertSame($page, $publication->page_url);
        $this->assertEqualsCanonicalizing(['facebook', 'threads'], $publication->targets->pluck('channel')->all());
    }

    public function test_scheduling_needs_a_date_and_keeps_it(): void
    {
        $this->connect('facebook');
        $content = $this->content();
        $payload = ['action' => 'schedule', 'publish_channels' => ['threads_video'], 'media' => $this->mp4(), 'media_authorized' => '1'];
        $this->connect('threads');

        $this->put(route('contents.publish', $content), $payload)->assertSessionHasErrors('schedule_local');

        $at = now(config('content.timezone'))->addDays(2)->setTime(10, 30);
        $this->put(route('contents.publish', $content), [...$payload, 'media' => $this->mp4(), 'schedule_local' => $at->format('Y-m-d\TH:i')])->assertSessionHas('status');

        $this->assertTrue($content->fresh()->publication->scheduled_at->equalTo($at->utc()));
    }

    public function test_sync_back_marks_the_content_published_with_its_links(): void
    {
        $content = $this->content();
        $publication = Publication::factory()->create(['content_id' => $content->id, 'status' => 'scheduled']);
        $target = PublicationTarget::factory()->create([
            'publication_id' => $publication->id, 'channel' => 'facebook', 'status' => 'published',
            'external_url' => 'https://www.facebook.com/1_9',
        ]);

        app(ContentPublication::class)->syncBack($target);

        $content->refresh();
        $this->assertSame('published', $content->status);
        $this->assertSame('https://www.facebook.com/1_9', $content->published_links['facebook']);
    }
}

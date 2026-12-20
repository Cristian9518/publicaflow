<?php

namespace Tests\Feature;

use App\Jobs\PublishPublicationTarget;
use App\Models\Publication;
use App\Models\PublicationTarget;
use App\Models\SocialConnection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ChannelPublishingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        config([
            'services.facebook.graph_version' => 'v27.0',
            'services.google.client_id' => 'google-id',
            'services.google.client_secret' => 'google-secret',
            'services.zernio.api_key' => 'zernio-key',
            'services.zernio.profile_id' => 'profile-demo',
            'services.zernio.base_url' => 'https://api.zernio.com/v2',
            'content.site_url' => 'https://example.com',
            'content.poll_seconds' => 0,
        ]);
    }

    private function connect(string $provider, array $overrides = []): SocialConnection
    {
        return SocialConnection::create([
            'provider' => $provider, 'external_id' => '1', 'name' => '@demo',
            'access_token' => 'token', 'status' => 'active', ...$overrides,
        ]);
    }

    private function videoTarget(string $channel, array $publicationOverrides = []): PublicationTarget
    {
        Storage::disk('public')->put('publications/media/v.mp4', 'video-bytes');
        $publication = Publication::factory()->create([
            'status' => 'scheduled',
            'slug' => 'video-x',
            'media_path' => 'publications/media/v.mp4',
            'facebook_copy' => 'Texto FB',
            'instagram_copy' => 'Texto IG',
            'threads_copy' => 'Texto Threads',
            'tiktok_copy' => 'Texto TikTok',
            'youtube_title' => 'Título YouTube',
            'youtube_copy' => 'Descripción YouTube',
            ...$publicationOverrides,
        ]);

        return PublicationTarget::factory()->create([
            'publication_id' => $publication->id,
            'channel' => $channel,
            'status' => 'scheduled',
        ]);
    }

    public function test_facebook_link_post_publishes_with_utm(): void
    {
        $this->connect('facebook', ['external_id' => '999']);
        Http::fake([
            'example.com/*' => Http::response('ok', 200),
            'graph.facebook.com/v27.0/999/feed' => Http::response(['id' => '999_555']),
        ]);
        $publication = Publication::factory()->create([
            'status' => 'scheduled', 'slug' => 'nota-x', 'page_url' => 'https://example.com/nota/', 'facebook_copy' => 'Mira esto',
        ]);
        $target = PublicationTarget::factory()->create(['publication_id' => $publication->id, 'channel' => 'facebook', 'status' => 'scheduled']);

        PublishPublicationTarget::dispatchSync($target->id);

        $target->refresh();
        $this->assertSame('published', $target->status);
        $this->assertSame('https://www.facebook.com/999_555', $target->external_url);
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/999/feed')
            && $request['message'] === 'Mira esto'
            && str_contains($request['link'], 'utm_source=facebook'));
    }

    public function test_facebook_reel_uploads_from_server_and_finishes(): void
    {
        $this->connect('facebook');
        Http::fake([
            'graph.facebook.com/v27.0/1/video_reels' => Http::sequence()
                ->push(['video_id' => 'V1', 'upload_url' => 'https://rupload.facebook.com/video-upload/v27.0/V1'])
                ->push(['success' => true]),
            'rupload.facebook.com/*' => Http::response(['success' => true]),
            'graph.facebook.com/v27.0/V1*' => Http::sequence()
                ->push(['status' => ['video_status' => 'upload_complete', 'uploading_phase' => ['status' => 'completed']]])
                ->push(['status' => ['video_status' => 'ready', 'publishing_phase' => ['status' => 'completed', 'publish_status' => 'published']]])
                ->push(['permalink_url' => '/reel/V1']),
        ]);
        $target = $this->videoTarget('facebook_reel');

        PublishPublicationTarget::dispatchSync($target->id);

        $target->refresh();
        $this->assertSame('published', $target->status);
        $this->assertSame('https://www.facebook.com/reel/V1', $target->external_url);
        Http::assertSent(fn (Request $request) => str_contains($request->url(), 'rupload.facebook.com')
            && $request->header('Authorization') === ['OAuth token']);
    }

    public function test_instagram_reel_creates_container_waits_and_publishes(): void
    {
        $this->connect('instagram');
        Http::fake([
            'graph.facebook.com/v27.0/1/media' => Http::response(['id' => 'C1']),
            'graph.facebook.com/v27.0/C1*' => Http::sequence()
                ->push(['status_code' => 'IN_PROGRESS'])->push(['status_code' => 'IN_PROGRESS'])->push(['status_code' => 'IN_PROGRESS'])
                ->push(['status_code' => 'FINISHED']),
            'graph.facebook.com/v27.0/1/media_publish' => Http::response(['id' => 'M1']),
            'graph.facebook.com/v27.0/M1*' => Http::response(['permalink' => 'https://www.instagram.com/reel/ABC/']),
        ]);
        $target = $this->videoTarget('instagram_reel');

        PublishPublicationTarget::dispatchSync($target->id);
        $this->assertSame('scheduled', $target->fresh()->status);
        PublishPublicationTarget::dispatchSync($target->id);

        $target->refresh();
        $this->assertSame('published', $target->status);
        $this->assertSame('https://www.instagram.com/reel/ABC/', $target->external_url);
    }

    public function test_youtube_uploads_the_file_as_a_public_video(): void
    {
        $this->connect('youtube', ['access_token' => 'refresh-secreto']);
        Http::fake([
            'oauth2.googleapis.com/token' => Http::response(['access_token' => 'acceso']),
            'www.googleapis.com/upload/youtube/v3/videos?uploadType=resumable*' => Http::response('', 200, ['Location' => 'https://www.googleapis.com/upload/youtube/v3/videos?upload_id=abc']),
            'www.googleapis.com/upload/youtube/v3/videos?upload_id=abc' => Http::response(['id' => 'VID9']),
        ]);
        $target = $this->videoTarget('youtube');

        PublishPublicationTarget::dispatchSync($target->id);

        $target->refresh();
        $this->assertSame('published', $target->status);
        $this->assertSame('https://www.youtube.com/watch?v=VID9', $target->external_url);
        Http::assertSent(fn (Request $request) => str_contains($request->url(), 'uploadType=resumable')
            && $request['snippet']['title'] === 'Título YouTube'
            && $request['status']['privacyStatus'] === 'public');
    }

    public function test_tiktok_creates_the_post_and_polls_until_published(): void
    {
        $this->connect('tiktok', ['external_id' => 'cuenta-1']);
        Http::fake([
            'api.zernio.com/v2/posts' => Http::response([
                'id' => 'zpost1', 'status' => 'processing',
                'platforms' => [['platform' => 'tiktok', 'status' => 'processing']],
            ], 202),
            'api.zernio.com/v2/posts/zpost1' => Http::response([
                'id' => 'zpost1', 'status' => 'published',
                'platforms' => [['platform' => 'tiktok', 'status' => 'published', 'platformPostId' => 'tt123', 'platformPostUrl' => 'https://www.tiktok.com/@demo/video/tt123']],
            ]),
        ]);
        $target = $this->videoTarget('tiktok');

        PublishPublicationTarget::dispatchSync($target->id);
        $this->assertSame('scheduled', $target->fresh()->status);
        $this->assertSame('zpost1', $target->fresh()->progress['post_id'] ?? null);

        PublishPublicationTarget::dispatchSync($target->id);
        $target->refresh();
        $this->assertSame('published', $target->status);
        $this->assertSame('tt123', $target->external_id);
        $this->assertSame('https://www.tiktok.com/@demo/video/tt123', $target->external_url);
    }
}

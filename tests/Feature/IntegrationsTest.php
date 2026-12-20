<?php

namespace Tests\Feature;

use App\Jobs\PublishPublicationTarget;
use App\Models\Publication;
use App\Models\PublicationTarget;
use App\Models\SocialConnection;
use App\Models\User;
use App\Services\Threads\ThreadsTokenRefresher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class IntegrationsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'services.facebook.app_id' => 'fb-app',
            'services.facebook.app_secret' => 'fb-secret',
            'services.facebook.graph_version' => 'v27.0',
            'services.facebook.login_config_id' => '',
            'services.threads.app_id' => 'th-app',
            'services.threads.app_secret' => 'th-secret',
            'services.google.client_id' => 'google-id',
            'services.google.client_secret' => 'google-secret',
            'services.zernio.api_key' => 'zernio-key',
            'services.zernio.profile_id' => 'profile-demo',
            'services.zernio.base_url' => 'https://api.zernio.com/v2',
            'content.site_url' => 'https://example.com',
            'content.poll_seconds' => 0,
        ]);
    }

    private function admin(): User
    {
        return User::factory()->create(['is_admin' => true]);
    }

    public function test_integrations_page_lists_only_the_supported_social_networks_and_required_env_names(): void
    {
        $this->actingAs($this->admin())->get(route('integrations.index'))
            ->assertOk()
            ->assertSee('Facebook')
            ->assertSee('Instagram')
            ->assertSee('Threads')
            ->assertSee('YouTube')
            ->assertSee('TikTok')
            ->assertDontSee('Drive')
            ->assertDontSee('Sitio web');

        config([
            'services.facebook.app_id' => '',
            'services.threads.app_id' => '',
            'services.google.client_id' => '',
            'services.zernio.api_key' => '',
        ]);
        $this->actingAs($this->admin())->get(route('integrations.index'))
            ->assertOk()
            ->assertSee('FACEBOOK_APP_ID')
            ->assertSee('THREADS_APP_ID')
            ->assertSee('GOOGLE_CLIENT_ID')
            ->assertSee('ZERNIO_API_KEY');
    }

    public function test_facebook_and_instagram_oauth_stores_page_token_encrypted(): void
    {
        Http::fake([
            'graph.facebook.com/v27.0/oauth/access_token*' => Http::response(['access_token' => 'user-token']),
            'graph.facebook.com/v27.0/me/accounts*' => Http::response(['data' => [
                ['id' => 'page-1', 'name' => 'Mi página', 'access_token' => 'page-token-secreto'],
            ]]),
            'graph.facebook.com/v27.0/debug_token*' => Http::response(['data' => ['expires_at' => 0, 'scopes' => ['pages_manage_posts']]]),
            'graph.facebook.com/v27.0/page-1*' => Http::response(['id' => 'page-1', 'instagram_business_account' => ['id' => 'ig-1', 'username' => 'demo']]),
        ]);
        $admin = $this->admin();
        $redirect = $this->actingAs($admin)->get(route('integrations.facebook.redirect'));
        $redirect->assertRedirectContains('https://www.facebook.com/v27.0/dialog/oauth');
        $redirect->assertRedirectContains('pages_manage_posts');

        $state = session('facebook_oauth_state');
        $this->actingAs($admin)->withSession(['facebook_oauth_state' => $state])
            ->get(route('integrations.facebook.callback', ['code' => 'abc', 'state' => $state]))
            ->assertRedirect(route('integrations.index'))
            ->assertSessionHas('status');

        $this->actingAs($admin)->post(route('integrations.facebook.select'), ['page_id' => 'page-1'])->assertRedirect();

        $this->assertSame('page-token-secreto', SocialConnection::active('facebook')->access_token);
        $this->assertSame('@demo', SocialConnection::active('instagram')->name);
        $this->assertStringNotContainsString('page-token-secreto', (string) DB::table('social_connections')->where('provider', 'facebook')->value('access_token'));
        $this->actingAs($admin)->get(route('integrations.index'))->assertDontSee('page-token-secreto');
    }

    public function test_threads_oauth_and_token_refresh_work_and_token_is_hidden(): void
    {
        Http::fake([
            'graph.threads.net/oauth/access_token' => Http::response(['access_token' => 'corto', 'user_id' => 777]),
            'graph.threads.net/access_token*' => Http::response(['access_token' => 'largo-secreto', 'expires_in' => 5184000]),
            'graph.threads.net/v1.0/me*' => Http::response(['id' => '777', 'username' => 'demo']),
            'graph.threads.net/refresh_access_token*' => Http::response(['access_token' => 'renovado', 'expires_in' => 5184000]),
        ]);
        $admin = $this->admin();
        $redirect = $this->actingAs($admin)->get(route('integrations.threads.redirect'));
        $redirect->assertRedirectContains('https://threads.net/oauth/authorize');
        $redirect->assertRedirectContains('threads_content_publish');

        $this->actingAs($admin)->withSession(['threads_oauth_state' => 's'])
            ->get(route('integrations.threads.callback', ['code' => 'abc', 'state' => 's']))
            ->assertSessionHas('status');

        $connection = SocialConnection::active('threads');
        $this->assertSame('777', $connection->external_id);
        $this->assertSame('@demo', $connection->name);
        $this->assertSame('largo-secreto', $connection->access_token);
        $this->actingAs($admin)->get(route('integrations.index'))->assertDontSee('largo-secreto');

        $connection->update(['expires_at' => now()->addDays(5)]);
        $this->assertTrue(app(ThreadsTokenRefresher::class)->refreshIfDue());
        $this->assertSame('renovado', SocialConnection::active('threads')->access_token);
    }

    public function test_youtube_oauth_stores_refresh_token_encrypted(): void
    {
        Http::fake([
            'oauth2.googleapis.com/token' => Http::response([
                'access_token' => 'access', 'refresh_token' => 'refresh-secreto',
                'scope' => 'https://www.googleapis.com/auth/youtube.upload https://www.googleapis.com/auth/youtube.readonly',
            ]),
            'www.googleapis.com/youtube/v3/channels*' => Http::response(['items' => [['id' => 'UC1', 'snippet' => ['title' => 'Mi canal']]]]),
        ]);
        $admin = $this->admin();
        $redirect = $this->actingAs($admin)->get(route('integrations.youtube.redirect'));
        $redirect->assertRedirectContains('youtube.upload');
        $state = session('youtube_oauth_state');

        $this->actingAs($admin)->withSession(['youtube_oauth_state' => $state])
            ->get(route('integrations.youtube.callback', ['code' => 'c', 'state' => $state]))
            ->assertSessionHas('status');

        $this->assertSame('refresh-secreto', SocialConnection::active('youtube')->access_token);
        $this->assertStringNotContainsString('refresh-secreto', (string) DB::table('social_connections')->where('provider', 'youtube')->value('access_token'));
    }

    public function test_tiktok_connection_is_imported_from_zernio_without_showing_the_api_key(): void
    {
        Http::fake(['api.zernio.com/v2/accounts*' => Http::response(['data' => [[
            'id' => 'cuenta-1', 'platform' => 'tiktok', 'username' => 'demo',
            'status' => 'connected', 'isActive' => true, 'needsReconnection' => false, 'isEnabled' => true,
        ]]])]);
        $admin = $this->admin();

        $this->actingAs($admin)->get(route('integrations.tiktok.redirect'))->assertRedirect(route('integrations.index'))->assertSessionHas('status');

        $this->assertSame('@demo', SocialConnection::active('tiktok')->name);
        $this->actingAs($admin)->get(route('integrations.index'))->assertDontSee('zernio-key');
    }

    public function test_publishing_a_threads_text_link_waits_and_records_the_post(): void
    {
        SocialConnection::create(['provider' => 'threads', 'external_id' => '777', 'name' => '@demo', 'access_token' => 'token']);
        Http::fake([
            'example.com/*' => Http::response('ok', 200),
            'graph.threads.net/v1.0/777/threads' => Http::response(['id' => 'contenedor-1']),
            'graph.threads.net/v1.0/777/threads_publish' => Http::response(['id' => 'hilo-9']),
            'graph.threads.net/v1.0/hilo-9*' => Http::response(['permalink' => 'https://www.threads.net/@demo/post/ABC']),
        ]);
        $publication = Publication::factory()->create([
            'status' => 'scheduled', 'slug' => 'nota-x', 'page_url' => 'https://example.com/nota/',
            'threads_copy' => 'Mira esta nota',
        ]);
        $target = PublicationTarget::factory()->create(['publication_id' => $publication->id, 'channel' => 'threads', 'status' => 'scheduled']);

        PublishPublicationTarget::dispatchSync($target->id);
        $this->assertSame('scheduled', $target->fresh()->status);
        Http::assertNotSent(fn (Request $request) => str_ends_with($request->url(), '/threads_publish'));

        $this->travel(1)->minutes();
        PublishPublicationTarget::dispatchSync($target->id);

        $target->refresh();
        $this->assertSame('published', $target->status);
        $this->assertSame('https://www.threads.net/@demo/post/ABC', $target->external_url);
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/777/threads')
            && $request['media_type'] === 'TEXT'
            && str_contains($request['link_attachment'], 'utm_source=threads'));
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/777/threads_publish')
            && $request['creation_id'] === 'contenedor-1');
    }
}

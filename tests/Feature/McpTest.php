<?php

namespace Tests\Feature;

use App\Mcp\Servers\ContentServer;
use App\Mcp\Tools\CancelPublicationScheduleTool;
use App\Mcp\Tools\GetPublicationTool;
use App\Mcp\Tools\ListConnectedNetworksTool;
use App\Mcp\Tools\ListPublicationsTool;
use App\Mcp\Tools\ReschedulePublicationTool;
use App\Mcp\Tools\SavePublicationDraftTool;
use App\Mcp\Tools\SchedulePublicationTool;
use App\Models\Publication;
use App\Models\PublicationTarget;
use App\Models\SocialConnection;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Passport\Client;
use Laravel\Passport\Passport;
use Laravel\Passport\RefreshToken;
use Laravel\Passport\Token;
use Tests\TestCase;

class McpTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'content.site_url' => 'https://example.com',
            'content.timezone' => 'America/Bogota',
        ]);

        if (! is_file(Passport::keyPath('oauth-private.key'))) {
            $this->artisan('passport:keys', ['--no-interaction' => true]);
        }
    }

    private function admin(array $overrides = []): User
    {
        return User::factory()->create(['is_admin' => true, ...$overrides]);
    }

    private function initialize(): array
    {
        return ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize', 'params' => [
            'protocolVersion' => '2025-06-18', 'capabilities' => (object) [], 'clientInfo' => ['name' => 'cliente', 'version' => '1'],
        ]];
    }

    private function connect(string $provider, array $overrides = []): SocialConnection
    {
        return SocialConnection::create([
            'provider' => $provider, 'external_id' => '1', 'name' => '@demo',
            'access_token' => 'token-secreto', 'status' => 'active', ...$overrides,
        ]);
    }

    public function test_bearer_endpoint_requires_token_and_lists_publication_tools(): void
    {
        $token = str_repeat('c', 64);
        config(['content.mcp_token_hash' => hash('sha256', $token)]);

        $this->postJson('/mcp/content', $this->initialize())->assertUnauthorized();

        $response = $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/mcp/content', ['jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/list'])
            ->assertOk();

        $names = array_column($response->json('result.tools'), 'name');
        foreach ([
            'list-publications',
            'get-publication',
            'save-publication-draft',
            'schedule-publication',
            'reschedule-publication',
            'cancel-publication-schedule',
            'list-connected-networks',
        ] as $tool) {
            $this->assertContains($tool, $names);
        }
    }

    public function test_oauth_endpoint_requires_an_admin_oauth_token(): void
    {
        $this->postJson('/mcp/oauth', $this->initialize())->assertUnauthorized();
        $this->postJson('/mcp/oauth', $this->initialize(), ['Authorization' => 'Bearer '.str_repeat('a', 64)])->assertUnauthorized();

        Passport::actingAs(User::factory()->create(['is_admin' => false]), ['mcp:use'], 'api');
        $this->postJson('/mcp/oauth', $this->initialize())->assertForbidden();

        Passport::actingAs($this->admin(), ['mcp:use'], 'api');
        $this->postJson('/mcp/oauth', $this->initialize())
            ->assertOk()
            ->assertJsonPath('result.serverInfo.name', 'PublicaFlow');
    }

    public function test_oauth_metadata_and_dynamic_registration_allow_chatgpt_and_claude_only(): void
    {
        $this->getJson('/.well-known/oauth-authorization-server')
            ->assertOk()
            ->assertJsonPath('registration_endpoint', route('mcp.oauth.register'))
            ->assertJsonPath('code_challenge_methods_supported', ['S256']);

        $this->getJson('/.well-known/oauth-protected-resource/mcp/oauth')
            ->assertOk()
            ->assertJsonPath('scopes_supported', ['mcp:use']);

        $this->postJson('/oauth/register', [
            'client_name' => 'Claude', 'redirect_uris' => ['https://claude.ai/api/mcp/auth_callback'],
        ])->assertCreated()->assertJsonPath('token_endpoint_auth_method', 'none');

        $this->postJson('/oauth/register', [
            'client_name' => 'Otro', 'redirect_uris' => ['https://evil.example.com/callback'],
        ])->assertStatus(400)->assertJsonPath('error', 'invalid_redirect_uri');
    }

    public function test_dynamic_oauth_registration_is_rate_limited(): void
    {
        for ($attempt = 0; $attempt < 20; $attempt++) {
            $this->postJson('/oauth/register', [
                'client_name' => 'Cliente '.$attempt,
                'redirect_uris' => ['https://claude.ai/api/mcp/auth_callback'],
            ])->assertCreated();
        }

        $this->postJson('/oauth/register', [
            'client_name' => 'Cliente extra',
            'redirect_uris' => ['https://claude.ai/api/mcp/auth_callback'],
        ])->assertStatus(429);
    }

    public function test_oauth_authorization_screen_asks_the_admin_and_redirects_to_client(): void
    {
        $redirect = 'https://claude.ai/api/mcp/auth_callback';
        $clientId = $this->postJson('/oauth/register', ['client_name' => 'Claude', 'redirect_uris' => [$redirect]])->json('client_id');
        $query = http_build_query([
            'response_type' => 'code', 'client_id' => $clientId, 'redirect_uri' => $redirect, 'scope' => 'mcp:use',
            'code_challenge' => 'NK-iqjVdx05Te6U9u1j_CNL5OfqlK7FV9oZ8_pFO0Ww', 'code_challenge_method' => 'S256', 'state' => 'xyz',
            'resource' => url('/mcp/oauth'),
        ]);

        $this->get('/oauth/authorize?'.$query)->assertRedirect(route('login'));

        $admin = $this->admin();
        $screen = $this->actingAs($admin)->get('/oauth/authorize?'.$query);
        $screen->assertOk()->assertSee('Autorizar Claude')->assertSee($admin->email);

        $approved = $this->actingAs($admin)->post(route('passport.authorizations.approve'), [
            'state' => '', 'client_id' => $clientId, 'auth_token' => $screen->viewData('authToken'),
        ]);
        $approved->assertRedirectContains($redirect.'?code=');
        parse_str((string) parse_url((string) $approved->headers->get('Location'), PHP_URL_QUERY), $redirectQuery);
        $this->assertSame('xyz', $redirectQuery['state'] ?? null);
    }

    public function test_mcp_settings_generate_hashed_token_and_revocation_blocks_access(): void
    {
        $this->get(route('settings.mcp'))->assertRedirect(route('login'));
        $operator = User::factory()->create(['is_admin' => false]);
        $this->actingAs($operator)->get(route('settings.mcp'))->assertForbidden();

        $admin = $this->admin();
        $this->actingAs($admin)->get(route('settings.mcp'))
            ->assertOk()
            ->assertSee('ChatGPT')
            ->assertSee('Claude')
            ->assertSee(route('mcp.oauth'))
            ->assertSee(route('mcp.content'))
            ->assertSee('list-publications');

        $this->actingAs($admin)->post(route('settings.mcp.generate'))->assertRedirect(route('settings.mcp'));
        $token = session('mcp_new_token');
        $this->assertMatchesRegularExpression('/\A[a-f0-9]{64}\z/', $token);
        $this->assertDatabaseHas('mcp_credentials', ['id' => 1, 'token_hash' => hash('sha256', $token)]);

        $this->actingAs($admin)->delete(route('settings.mcp.revoke'))->assertRedirect(route('settings.mcp'));
        $this->withHeader('Authorization', 'Bearer '.$token)->postJson('/mcp/content', [])->assertServiceUnavailable();
    }

    public function test_connected_oauth_apps_are_listed_and_revocation_cuts_access(): void
    {
        $admin = $this->admin(['email' => 'admin@example.test']);
        $clientId = $this->postJson('/oauth/register', ['client_name' => 'Claude', 'redirect_uris' => ['https://claude.ai/api/mcp/auth_callback']])->json('client_id');
        $token = Token::forceCreate([
            'id' => str_repeat('a', 80), 'user_id' => $admin->id, 'client_id' => $clientId, 'scopes' => ['mcp:use'],
            'revoked' => false, 'expires_at' => now()->addDays(10),
        ]);
        $refresh = RefreshToken::forceCreate(['id' => str_repeat('b', 80), 'access_token_id' => $token->id, 'revoked' => false, 'expires_at' => now()->addDays(40)]);

        $this->actingAs($admin)->get(route('settings.mcp'))->assertOk()->assertSee('Claude')->assertSee('admin@example.test');
        $this->actingAs($admin)->delete(route('settings.mcp.oauth.revoke', $clientId))->assertRedirect(route('settings.mcp'));

        $this->assertTrue($token->fresh()->revoked);
        $this->assertTrue($refresh->fresh()->revoked);
        $this->assertTrue(Client::query()->findOrFail($clientId)->revoked);
        $this->actingAs($admin)->get(route('settings.mcp'))->assertSee('Ninguna aplicación conectada');
    }

    public function test_draft_tool_creates_and_updates_without_scheduling_or_assigning_channels(): void
    {
        $server = ContentServer::actingAs($this->admin());

        $server->tool(SavePublicationDraftTool::class, [
            'title' => 'Nueva publicación', 'threads_copy' => 'Texto para Threads', 'facebook_copy' => 'Texto FB',
            'page_url' => 'https://example.com/nota/',
        ])->assertOk();

        $publication = Publication::query()->firstOrFail();
        $this->assertSame('nueva-publicacion', $publication->slug);
        $this->assertSame('draft', $publication->status);
        $this->assertSame('site_post', $publication->category);
        $this->assertNull($publication->scheduled_at);
        $this->assertSame(0, $publication->targets()->count());

        $server->tool(SavePublicationDraftTool::class, [
            'id' => $publication->id, 'threads_copy' => 'Texto actualizado', 'status' => 'ready',
        ])->assertOk();

        $fresh = $publication->fresh();
        $this->assertSame('ready', $fresh->status);
        $this->assertSame('Texto actualizado', $fresh->threads_copy);
        $this->assertSame('Texto FB', $fresh->facebook_copy);
        $this->assertSame('Nueva publicación', $fresh->title);
    }

    public function test_draft_tool_validates_slug_limits_and_protects_scheduled_publications(): void
    {
        $server = ContentServer::actingAs($this->admin());
        Publication::factory()->create(['slug' => 'ya-existe', 'title' => 'Original']);
        $scheduled = Publication::factory()->create(['status' => 'scheduled', 'title' => 'Programada', 'slug' => 'programada']);

        $server->tool(SavePublicationDraftTool::class, ['title' => 'Otra', 'slug' => 'ya-existe'])->assertHasErrors();
        $server->tool(SavePublicationDraftTool::class, ['title' => 'X', 'threads_copy' => str_repeat('a', 451)])->assertHasErrors();
        $server->tool(SavePublicationDraftTool::class, ['title' => 'X', 'page_url' => 'http://example.com/nota/'])->assertHasErrors();
        $server->tool(SavePublicationDraftTool::class, ['title' => 'X', 'status' => 'approved'])->assertHasErrors();
        $server->tool(SavePublicationDraftTool::class, ['id' => $scheduled->id, 'title' => 'Cambio'])->assertHasErrors();

        $this->assertSame('Original', Publication::query()->where('slug', 'ya-existe')->value('title'));
        $this->assertSame('Programada', $scheduled->fresh()->title);
    }

    public function test_schedule_reschedule_and_cancel_tools_use_the_real_scheduler(): void
    {
        $this->connect('facebook');
        $this->connect('threads');
        $admin = $this->admin();
        $server = ContentServer::actingAs($admin);

        $server->tool(SavePublicationDraftTool::class, [
            'title' => 'Enlace programado', 'page_url' => 'https://example.com/nota/',
            'facebook_copy' => 'Texto FB', 'threads_copy' => 'Texto TH',
        ])->assertOk();
        $publication = Publication::query()->firstOrFail();

        $future = now('America/Bogota')->addDay()->format('Y-m-d\TH:i');
        $server->tool(SchedulePublicationTool::class, [
            'id' => $publication->id, 'channels' => ['facebook', 'threads'], 'scheduled_local' => $future,
        ])->assertOk();

        $publication->refresh();
        $this->assertSame('scheduled', $publication->status);
        $this->assertEqualsCanonicalizing(['facebook', 'threads'], $publication->targets->pluck('channel')->all());

        $later = now('America/Bogota')->addDays(2)->format('Y-m-d\TH:i');
        $server->tool(ReschedulePublicationTool::class, ['id' => $publication->id, 'scheduled_local' => $later])->assertOk();
        $this->assertSame('scheduled', $publication->fresh()->status);
        $this->assertSame($later, $publication->fresh()->scheduled_at->setTimezone('America/Bogota')->format('Y-m-d\TH:i'));

        $server->tool(CancelPublicationScheduleTool::class, ['id' => $publication->id])->assertOk();
        $publication->refresh();
        $this->assertSame('ready', $publication->status);
        $this->assertSame('pending', $publication->targets()->firstOrFail()->status);
    }

    public function test_schedule_tool_explains_missing_connection_or_required_copy(): void
    {
        $server = ContentServer::actingAs($this->admin());
        $draft = Publication::factory()->create(['status' => 'draft', 'title' => 'Sin red', 'slug' => 'sin-red']);

        $server->tool(SchedulePublicationTool::class, ['id' => $draft->id, 'channels' => ['facebook']])->assertHasErrors();

        $this->connect('facebook');
        $server->tool(SchedulePublicationTool::class, ['id' => $draft->id, 'channels' => ['facebook']])->assertHasErrors();
    }

    public function test_list_get_and_connected_networks_tools_are_read_only_and_hide_tokens(): void
    {
        $facebook = $this->connect('facebook', ['name' => 'Mi página']);
        Publication::factory()->create([
            'title' => 'Publicación visible', 'slug' => 'visible', 'status' => 'scheduled',
            'scheduled_at' => now()->addDay(), 'threads_copy' => 'Texto',
        ])->targets()->create(['channel' => 'facebook', 'status' => 'scheduled']);
        $server = ContentServer::actingAs($this->admin());

        $server->tool(ListPublicationsTool::class, ['status' => 'scheduled'])->assertOk()->assertSee('Publicación visible');
        $server->tool(GetPublicationTool::class, ['slug' => 'visible'])->assertOk()->assertSee('Texto')->assertDontSee($facebook->access_token);
        $server->tool(ListConnectedNetworksTool::class)->assertOk()->assertSee('Mi página')->assertDontSee($facebook->access_token);
    }
}

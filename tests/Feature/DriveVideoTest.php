<?php

namespace Tests\Feature;

use App\Mcp\Servers\ContentServer;
use App\Mcp\Tools\AttachDriveVideoTool;
use App\Mcp\Tools\ListDriveVideosTool;
use App\Models\Content;
use App\Models\PublicationTarget;
use App\Models\User;
use App\Services\Publishing\ContentPublication;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DriveVideoTest extends TestCase
{
    use RefreshDatabase;

    private int $size = 1000;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Storage::fake('local');
        Storage::disk('local')->put('robot.json', json_encode(['client_email' => 'robot@example.test', 'private_key' => 'x']));
        config(['services.drive.folder_id' => 'raiz', 'services.drive.key_file' => Storage::disk('local')->path('robot.json')]);
        Cache::put('drive-access-token', 'token', 600);
        Http::preventStrayRequests();
        Http::fake(fn (Request $request) => match (true) {
            str_contains($request->url(), 'alt=media') => Http::response('video'),
            $request->method() === 'PATCH' => Http::response([]),
            str_contains(urldecode($request->url()), 'Por publicar') => Http::response(['files' => [['id' => 'pendientes']]]),
            str_contains(urldecode($request->url()), 'Publicados') => Http::response(['files' => [['id' => 'publicados']]]),
            default => Http::response(['files' => [['id' => 'vid1', 'name' => 'tema.mp4', 'size' => $this->size]]]),
        });
    }

    private function server()
    {
        return ContentServer::actingAs(User::factory()->create(['is_admin' => true]));
    }

    private function content(): Content
    {
        return Content::query()->create([
            'code' => 'V01', 'title' => 'Mi video', 'planned_date' => now()->toDateString(), 'status' => 'edited',
            'copy_instagram' => 'Copy IG', 'copy_tiktok' => 'Copy TT',
        ]);
    }

    public function test_a_drive_video_is_listed_attached_and_archived_once_published(): void
    {
        $content = $this->content();
        $this->server()->tool(ListDriveVideosTool::class)->assertOk()->assertSee('tema.mp4');
        $this->server()->tool(AttachDriveVideoTool::class, ['code' => 'V01', 'file_id' => 'vid1'])->assertOk();

        $publication = $content->fresh()->publication;
        Storage::disk('public')->assertExists($publication->media_path);
        $this->assertSame('vid1', $publication->drive_file_id);
        $this->assertSame('Copy TT', $publication->tiktok_copy);

        $target = PublicationTarget::factory()->create(['publication_id' => $publication->id, 'channel' => 'youtube', 'status' => 'published', 'external_url' => 'https://youtu.be/x']);
        app(ContentPublication::class)->syncBack($target);

        Http::assertSent(fn (Request $request): bool => $request->method() === 'PATCH' && str_contains($request->url(), 'addParents=publicados'));
    }

    public function test_a_video_over_the_limit_is_refused(): void
    {
        $this->content();
        $this->size = 120 * 1048576;

        $this->server()->tool(AttachDriveVideoTool::class, ['code' => 'V01', 'file_id' => 'vid1'])->assertHasErrors()->assertSee('100 MB');
    }
}

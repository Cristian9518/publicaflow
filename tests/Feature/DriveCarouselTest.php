<?php

namespace Tests\Feature;

use App\Mcp\Servers\ContentServer;
use App\Mcp\Tools\AttachDriveImagesTool;
use App\Mcp\Tools\ListDriveImagesTool;
use App\Models\Content;
use App\Models\PublicationTarget;
use App\Models\SocialConnection;
use App\Models\User;
use App\Services\Publishing\ContentPublication;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DriveCarouselTest extends TestCase
{
    use RefreshDatabase;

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
            str_contains($request->url(), 'alt=media') => Http::response('imagen'),
            $request->method() === 'PATCH' => Http::response([]),
            str_contains(urldecode($request->url()), 'Por publicar') => Http::response(['files' => [['id' => 'pendientes']]]),
            str_contains(urldecode($request->url()), 'Publicados') => Http::response(['files' => [['id' => 'publicados']]]),
            default => Http::response(['files' => [['id' => 'img1', 'name' => 'uno.jpg', 'size' => 1000], ['id' => 'img2', 'name' => 'dos.png', 'size' => 1000], ['id' => 'img3', 'name' => 'grande.jpg', 'size' => 9 * 1048576]]]),
        });
    }

    private function server()
    {
        return ContentServer::actingAs(User::factory()->create(['is_admin' => true]));
    }

    private function content(): Content
    {
        return Content::query()->create(['code' => 'C01', 'title' => 'Mi carrusel', 'planned_date' => now()->toDateString(), 'status' => 'edited', 'copy_instagram' => 'Copy IG']);
    }

    public function test_drive_images_become_the_carousel_and_are_archived_once_published(): void
    {
        $content = $this->content();
        SocialConnection::create(['provider' => 'instagram', 'external_id' => 'ig1', 'name' => 'cuenta', 'access_token' => 't', 'status' => 'active', 'scopes' => []]);

        $this->server()->tool(ListDriveImagesTool::class)->assertOk()->assertSee('uno.jpg');
        $this->server()->tool(AttachDriveImagesTool::class, ['code' => 'C01', 'file_ids' => ['img2', 'img1']])->assertOk()->assertSee('"carousel_images":2');

        $record = $content->fresh()->publication;
        $this->assertCount(2, $record->slides);
        $this->assertStringEndsWith('.png', $record->slides[0]);
        Storage::disk('public')->assertExists($record->slides[0]);

        app(ContentPublication::class)->queue($content, ['instagram_carousel'], null);
        $this->assertTrue($record->targets()->where('channel', 'instagram_carousel')->exists());

        $target = PublicationTarget::query()->where('publication_id', $record->id)->sole();
        $target->update(['status' => 'published', 'external_url' => 'https://instagram.com/p/x']);
        app(ContentPublication::class)->syncBack($target->fresh());

        Http::assertSent(fn (Request $request): bool => $request->method() === 'PATCH' && str_contains($request->url(), 'addParents=publicados'));
    }

    public function test_a_carousel_needs_two_images_that_are_in_the_folder_and_not_too_heavy(): void
    {
        $this->content();

        $this->server()->tool(AttachDriveImagesTool::class, ['code' => 'C01', 'file_ids' => ['img1']])->assertHasErrors();
        $this->server()->tool(AttachDriveImagesTool::class, ['code' => 'C01', 'file_ids' => ['img1', 'otra']])->assertHasErrors()->assertSee('no está en la carpeta');
        $this->server()->tool(AttachDriveImagesTool::class, ['code' => 'C01', 'file_ids' => ['img1', 'img3']])->assertHasErrors()->assertSee('8 MB');
        $this->assertSame([], Storage::disk('public')->allFiles('publications/slides'));
    }
}

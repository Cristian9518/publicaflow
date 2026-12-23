<?php

namespace Tests\Feature;

use App\Models\Publication;
use App\Models\SocialConnection;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ComposerManageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        config(['content.site_url' => 'https://example.com']);
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        SocialConnection::create(['provider' => 'facebook', 'external_id' => '1', 'name' => '@demo', 'access_token' => 'tok']);
    }

    private function scheduledVideo(): Publication
    {
        $this->post(route('composer.store'), [
            'action' => 'schedule', 'content_type' => 'video', 'networks' => ['facebook'], 'text' => 'Hola',
            'media' => UploadedFile::fake()->create('v.mp4', 100, 'video/mp4'), 'media_authorized' => '1',
            'schedule_local' => now()->addDays(2)->format('Y-m-d\TH:i'),
        ])->assertSessionHasNoErrors();

        return Publication::firstOrFail();
    }

    private function changes(array $extra = []): array
    {
        return [...['action' => 'schedule', 'content_type' => 'video', 'networks' => ['facebook'], 'text' => 'Nuevo', 'schedule_local' => now()->addDays(3)->format('Y-m-d\TH:i')], ...$extra];
    }

    public function test_scheduled_publication_shows_manage_buttons_and_can_change_type(): void
    {
        $publication = $this->scheduledVideo();

        $this->get(route('composer.edit', $publication))->assertOk()->assertSee('Guardar cambios')->assertSee('Cancelar programación')->assertSee('Eliminar');

        $this->put(route('composer.update', $publication), $this->changes([
            'content_type' => 'carousel', 'media_authorized' => '1',
            'slides' => [UploadedFile::fake()->image('a.png', 400, 500), UploadedFile::fake()->image('b.png', 400, 500)],
        ]))->assertSessionHasNoErrors()->assertSessionMissing('error');

        $publication->refresh();
        $this->assertSame('scheduled', $publication->status);
        $this->assertSame('carousel', $publication->format());
        $this->assertNull($publication->media_path);
        $this->assertSame(['facebook_carousel'], $publication->targets()->pluck('channel')->all());
    }

    public function test_failed_edit_keeps_the_original_schedule(): void
    {
        $publication = $this->scheduledVideo();
        $at = $publication->scheduled_at;

        $this->put(route('composer.update', $publication), $this->changes(['content_type' => 'carousel']))->assertSessionHas('error');

        $publication->refresh();
        $this->assertSame('scheduled', $publication->status);
        $this->assertTrue($at->equalTo($publication->scheduled_at));
        $this->assertSame(['facebook_reel'], $publication->targets()->pluck('channel')->all());
        $this->assertSame('Hola', $publication->facebook_copy);
    }

    public function test_cancel_and_delete(): void
    {
        $publication = $this->scheduledVideo();

        $this->put(route('composer.cancel', $publication))->assertSessionHas('status');
        $this->assertSame('ready', $publication->refresh()->status);
        $this->assertNull($publication->scheduled_at);

        $this->delete(route('composer.destroy', $publication))->assertRedirect(route('contents.index'));
        $this->assertDatabaseCount('publications', 0);
        $this->assertDatabaseCount('publication_targets', 0);
    }

    public function test_sent_publications_cannot_be_deleted_or_change_type(): void
    {
        $publication = $this->scheduledVideo();
        $publication->targets()->update(['status' => 'published']);

        $this->delete(route('composer.destroy', $publication))->assertSessionHas('error');
        $this->put(route('composer.update', $publication), $this->changes(['content_type' => 'carousel']))->assertSessionHas('error');
        $this->assertDatabaseCount('publications', 1);
    }
}

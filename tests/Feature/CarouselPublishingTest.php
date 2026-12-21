<?php

namespace Tests\Feature;

use App\Jobs\PublishPublicationTarget;
use App\Models\Publication;
use App\Models\PublicationTarget;
use App\Models\SocialConnection;
use App\Models\User;
use App\Services\Publishing\PublicationScheduler;
use App\Services\Publishing\SlideImage;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use RuntimeException;
use Tests\TestCase;

class CarouselPublishingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        config([
            'services.facebook.graph_version' => 'v27.0',
            'services.threads.app_id' => '1',
            'services.threads.app_secret' => 's',
            'content.site_url' => 'https://example.com',
            'content.poll_seconds' => 0,
        ]);
    }

    private function connect(string $provider, string $id = '1'): void
    {
        SocialConnection::create(['provider' => $provider, 'external_id' => $id, 'name' => '@demo', 'access_token' => 'tok']);
    }

    private function slides(int $count, int $width = 400): array
    {
        return array_map(fn (int $i): string => UploadedFile::fake()->image("slide{$i}.png", $width, 500)->store('publications/slides', 'public'), range(1, $count));
    }

    private function target(string $channel, int $slides = 3): PublicationTarget
    {
        $publication = Publication::factory()->create([
            'status' => 'scheduled', 'slides' => $this->slides($slides),
            'facebook_copy' => 'Texto FB', 'instagram_copy' => 'Texto IG', 'threads_copy' => 'Texto TH',
        ]);

        return PublicationTarget::factory()->create(['publication_id' => $publication->id, 'channel' => $channel, 'status' => 'scheduled']);
    }

    public function test_a_facebook_carousel_uploads_each_photo_unpublished_and_makes_one_post(): void
    {
        $this->connect('facebook');
        Http::fake([
            'graph.facebook.com/v27.0/1/photos' => Http::sequence()->push(['id' => 'P1'])->push(['id' => 'P2'])->push(['id' => 'P3']),
            'graph.facebook.com/v27.0/1/feed' => Http::response(['id' => '1_55']),
        ]);
        $target = $this->target('facebook_carousel');

        PublishPublicationTarget::dispatchSync($target->id);

        $target->refresh();
        $this->assertSame('published', $target->status);
        $this->assertSame('https://www.facebook.com/1_55', $target->external_url);
        $this->assertCount(3, Http::recorded(fn (Request $request) => str_ends_with($request->url(), '/1/photos') && $request['published'] === 'false' && str_contains($request['url'], '/slides/') && str_contains($request['url'], 'signature=')));
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/1/feed')
            && $request['message'] === 'Texto FB'
            && $request['attached_media[0]'] === json_encode(['media_fbid' => 'P1'])
            && $request['attached_media[2]'] === json_encode(['media_fbid' => 'P3']));
    }

    public function test_an_instagram_carousel_creates_children_then_the_parent_waits_and_publishes_once(): void
    {
        $this->connect('instagram');
        Http::fake([
            'graph.facebook.com/v27.0/1/media' => Http::sequence()->push(['id' => 'C1'])->push(['id' => 'C2'])->push(['id' => 'C3'])->push(['id' => 'PAR']),
            'graph.facebook.com/v27.0/PAR*' => Http::sequence()->push(['status_code' => 'IN_PROGRESS'])->push(['status_code' => 'IN_PROGRESS'])->push(['status_code' => 'IN_PROGRESS'])->push(['status_code' => 'FINISHED']),
            'graph.facebook.com/v27.0/1/media_publish' => Http::response(['id' => 'M1']),
            'graph.facebook.com/v27.0/M1*' => Http::response(['permalink' => 'https://www.instagram.com/p/ABC/']),
        ]);
        $target = $this->target('instagram_carousel');

        PublishPublicationTarget::dispatchSync($target->id);
        $this->assertSame('scheduled', $target->fresh()->status);
        $this->assertSame('PAR', $target->fresh()->progress['container_id']);

        PublishPublicationTarget::dispatchSync($target->id);

        $this->assertSame('published', $target->fresh()->status);
        $this->assertSame('https://www.instagram.com/p/ABC/', $target->fresh()->external_url);
        $this->assertCount(4, Http::recorded(fn (Request $request) => str_ends_with($request->url(), '/1/media')));
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/1/media') && ($request['is_carousel_item'] ?? null) === 'true' && str_contains($request['image_url'], '/slides/'));
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/1/media') && ($request['media_type'] ?? null) === 'CAROUSEL' && $request['children'] === 'C1,C2,C3' && $request['caption'] === 'Texto IG');
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/1/media_publish') && $request['creation_id'] === 'PAR');
    }

    public function test_an_instagram_carousel_rejected_by_meta_fails_with_a_hint_about_the_ratio(): void
    {
        $this->connect('instagram');
        Http::fake([
            'graph.facebook.com/v27.0/1/media' => Http::sequence()->push(['id' => 'C1'])->push(['id' => 'C2'])->push(['id' => 'PAR']),
            'graph.facebook.com/v27.0/PAR*' => Http::response(['status_code' => 'ERROR']),
        ]);
        $target = $this->target('instagram_carousel', 2);

        PublishPublicationTarget::dispatchSync($target->id);

        $target->refresh();
        $this->assertSame('failed', $target->status);
        $this->assertStringContainsString('4:5', $target->last_error);
        $this->assertNull($target->progress);
    }

    public function test_a_threads_carousel_waits_the_thirty_seconds_meta_asks_for_before_publishing(): void
    {
        $this->connect('threads', '777');
        Http::fake([
            'graph.threads.net/v1.0/777/threads' => Http::sequence()->push(['id' => 'I1'])->push(['id' => 'I2'])->push(['id' => 'I3'])->push(['id' => 'CAR']),
            'graph.threads.net/v1.0/777/threads_publish' => Http::response(['id' => 'T9']),
            'graph.threads.net/v1.0/I*' => Http::sequence()->push(['status' => 'IN_PROGRESS'])->push(['status' => 'FINISHED'])->push(['status' => 'FINISHED'])->push(['status' => 'FINISHED'])->push(['status' => 'FINISHED']),
            'graph.threads.net/v1.0/T9*' => Http::response(['permalink' => 'https://www.threads.net/@demo/post/XYZ']),
        ]);
        $target = $this->target('threads_carousel');

        PublishPublicationTarget::dispatchSync($target->id);
        $this->assertSame('scheduled', $target->fresh()->status);
        $this->assertStringContainsString('procesando las imágenes', $target->fresh()->last_error);
        Http::assertNotSent(fn (Request $request) => ($request['media_type'] ?? null) === 'CAROUSEL');

        PublishPublicationTarget::dispatchSync($target->id);
        $this->assertStringContainsString('30 segundos', $target->fresh()->last_error);
        Http::assertNotSent(fn (Request $request) => str_ends_with($request->url(), '/threads_publish'));

        $this->travel(31)->seconds();
        PublishPublicationTarget::dispatchSync($target->id);

        $this->assertSame('published', $target->fresh()->status);
        $this->assertSame('https://www.threads.net/@demo/post/XYZ', $target->fresh()->external_url);
        $this->assertCount(4, Http::recorded(fn (Request $request) => str_ends_with($request->url(), '/777/threads')));
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/777/threads') && ($request['media_type'] ?? null) === 'CAROUSEL' && $request['children'] === 'I1,I2,I3' && $request['text'] === 'Texto TH');
    }

    public function test_the_slides_are_served_as_small_jpeg_only_with_a_valid_signature(): void
    {
        $publication = Publication::factory()->create(['slides' => $this->slides(2, 3000)]);

        $this->get(route('publications.slide', [$publication, 0]))->assertForbidden();

        $response = $this->get(URL::temporarySignedRoute('publications.slide', now()->addHour(), ['publication' => $publication->id, 'index' => 0]))
            ->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $size = getimagesizefromstring((string) $response->getContent());
        $this->assertSame(1440, $size[0]);
        $this->assertSame('image/jpeg', $size['mime']);

        $this->get(URL::temporarySignedRoute('publications.slide', now()->addHour(), ['publication' => $publication->id, 'index' => 5]))->assertNotFound();
    }

    public function test_only_jpeg_images_within_the_limits_are_sent_without_conversion(): void
    {
        $small = UploadedFile::fake()->image('a.jpg', 800, 800)->store('publications/slides', 'public');
        $wide = UploadedFile::fake()->image('b.jpg', 3000, 800)->store('publications/slides', 'public');
        $png = UploadedFile::fake()->image('c.png', 800, 800)->store('publications/slides', 'public');

        $urls = SlideImage::urls(Publication::factory()->create(['slides' => [$small, $wide, $png]]));

        $this->assertStringContainsString($small, $urls[0]);
        $this->assertStringContainsString('signature=', $urls[1]);
        $this->assertStringContainsString('signature=', $urls[2]);
    }

    public function test_a_carousel_needs_between_two_and_ten_images_the_copy_and_the_connection(): void
    {
        $scheduler = app(PublicationScheduler::class);
        $at = CarbonImmutable::now()->addHour();
        $attempt = function (Publication $publication, string $channel) use ($scheduler, $at): string {
            try {
                $scheduler->schedule($publication, [$channel], $at);

                return 'ok';
            } catch (RuntimeException $exception) {
                return $exception->getMessage();
            }
        };
        $make = fn (int $count, array $extra = []) => Publication::factory()->create(['status' => 'ready', 'facebook_copy' => 'FB', 'slides' => $count > 0 ? $this->slides($count) : null, ...$extra]);

        $this->assertStringContainsString('no está conectado', $attempt($make(3), 'facebook_carousel'));

        $this->connect('facebook');
        $this->assertStringContainsString('entre 2 y 10', $attempt($make(1), 'facebook_carousel'));
        $this->assertStringContainsString('entre 2 y 10', $attempt($make(0), 'facebook_carousel'));
        $this->assertStringContainsString('entre 2 y 10', $attempt($make(11), 'facebook_carousel'));
        $this->assertStringContainsString('Falta el texto', $attempt($make(3, ['facebook_copy' => null]), 'facebook_carousel'));
        $this->assertStringContainsString('no llevan carrusel', $attempt($make(3, ['page_url' => 'https://example.com/x/']), 'facebook_carousel'));
        $this->assertSame('ok', $attempt($make(3), 'facebook_carousel'));
    }

    public function test_the_composer_publishes_a_carousel_on_three_networks_with_the_images_in_order(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $this->connect('facebook');
        $this->connect('instagram');
        $this->connect('threads', '777');

        $this->get(route('composer.create'))->assertOk()->assertSee('De 2 a 10 imágenes')->assertSee('Imágenes del carrusel')->assertSee('Carrusel de imágenes');

        $this->post(route('composer.store'), [
            'action' => 'publish_now', 'format' => 'carousel', 'networks' => ['facebook', 'instagram', 'threads'], 'text' => 'Mi carrusel',
            'slides' => [UploadedFile::fake()->image('a.jpg', 800, 800), UploadedFile::fake()->image('b.png', 800, 800), UploadedFile::fake()->image('c.webp', 800, 800)],
            'media_authorized' => '1',
        ])->assertRedirect()->assertSessionHas('status');

        $publication = Publication::query()->firstOrFail();
        $this->assertCount(3, $publication->slides);
        $this->assertStringContainsString('slides/', $publication->slides[0]);
        $this->assertEqualsCanonicalizing(['facebook_carousel', 'instagram_carousel', 'threads_carousel'], $publication->targets->pluck('channel')->all());
        $this->assertSame(['scheduled'], $publication->targets->pluck('status')->unique()->all());
    }

    public function test_the_composer_refuses_a_single_image_or_a_missing_authorization(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $base = ['action' => 'draft', 'format' => 'carousel', 'networks' => ['instagram'], 'text' => 'x'];

        $this->post(route('composer.store'), [...$base, 'slides' => [UploadedFile::fake()->image('a.jpg')], 'media_authorized' => '1'])->assertSessionHasErrors('slides');
        $this->post(route('composer.store'), [...$base, 'slides' => [UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->image('b.jpg')]])->assertSessionHasErrors('media_authorized');
        $this->post(route('composer.store'), [...$base, 'slides' => [UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->create('doc.pdf', 10, 'application/pdf')], 'media_authorized' => '1'])->assertSessionHasErrors('slides.1');

        $this->assertDatabaseCount('publications', 0);
    }
}

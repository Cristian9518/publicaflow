<?php

namespace Tests\Feature;

use App\Models\Content;
use App\Models\Publication;
use App\Models\User;
use App\Services\ContentScriptPresenter;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ContentModuleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['content.timezone' => 'America/Bogota']);
    }

    private function admin(): User
    {
        return User::factory()->create(['is_admin' => true]);
    }

    public function test_contents_page_requires_an_authenticated_admin(): void
    {
        $this->get(route('contents.index'))->assertRedirect(route('login'));

        $operator = User::factory()->create(['is_admin' => false]);
        $this->actingAs($operator)->get(route('contents.index'))->assertForbidden();
    }

    public function test_admin_can_create_content_with_a_new_series_and_default_checklist(): void
    {
        $admin = $this->admin();

        $response = $this->actingAs($admin)->post(route('contents.store'), [
            'title' => 'Contenido nuevo',
            'code' => 'V01',
            'new_series_name' => 'Serie Demo',
            'planned_date' => '2027-01-10',
            'status' => 'pending',
            'hook' => 'Gancho nuevo',
            'cta' => 'CTA nuevo',
            'script' => 'Guion nuevo',
            'recording_instructions' => 'Grabar nuevo',
            'editing_instructions' => 'Editar nuevo',
            'material_available' => 'Material disponible',
            'material_pending' => 'Material pendiente',
            'copy_instagram' => 'IG nuevo',
            'copy_facebook' => 'FB nuevo',
            'copy_tiktok' => 'TT nuevo',
            'notes' => 'Notas nuevas',
            'published_links' => ['instagram' => '', 'facebook' => '', 'tiktok' => '', 'other' => ''],
            'return_view' => 'month',
            'return_month' => '2027-01',
        ]);

        $content = Content::query()->where('code', 'V01')->firstOrFail();
        $response->assertRedirect(route('contents.index', ['view' => 'month', 'month' => '2027-01', 'selected' => $content->id]));
        $this->assertSame('Contenido nuevo', $content->title);
        $this->assertSame('Serie Demo', $content->series->name);
        $this->assertSame('2027-01-10', $content->planned_date->format('Y-m-d'));
        $this->assertSame('Guion nuevo', $content->script);
        $this->assertSame([], $content->published_links);
        $this->assertCount(5, $content->tasks);

        $this->actingAs($admin)->get(route('contents.index'))
            ->assertOk()
            ->assertSee('Nueva publicación')
            ->assertDontSee('Crear contenido');
    }

    public function test_calendar_shows_scheduled_publications_without_publishing(): void
    {
        $admin = $this->admin();
        $publication = Publication::factory()->create([
            'title' => 'Publicación programada', 'status' => 'scheduled',
            'scheduled_at' => CarbonImmutable::parse('2026-12-17 10:00', 'America/Bogota')->utc(),
        ]);
        $publication->targets()->create(['channel' => 'threads_video', 'status' => 'scheduled', 'scheduled_at' => $publication->scheduled_at]);

        $response = $this->actingAs($admin)
            ->get(route('contents.index', ['view' => 'month', 'month' => '2026-12']))
            ->assertOk()
            ->assertSee('Diciembre 2026')
            ->assertSee('Publicación programada')
            ->assertSee('Threads video');
        $this->assertStringContainsString(route('composer.edit', $publication), $response->getContent());
        $this->assertDatabaseCount('publications', 1);
        $this->assertSame('scheduled', $publication->fresh()->status);
    }

    public function test_admin_can_update_content_tasks_and_published_links(): void
    {
        $admin = $this->admin();
        $content = Content::create([
            'title' => 'Original', 'code' => 'V03', 'planned_date' => '2026-12-16',
            'status' => 'pending', 'published_links' => [],
        ]);
        $content->tasks()->create(['title' => 'Tarea inicial', 'is_done' => false, 'sort_order' => 1]);
        $task = $content->tasks()->firstOrFail();

        $this->actingAs($admin)->put(route('contents.update', $content), [
            'title' => 'Actualizado',
            'code' => 'V03',
            'planned_date' => '2026-12-17',
            'status' => 'edited',
            'hook' => 'Gancho actualizado',
            'copy_instagram' => 'IG actualizado',
            'published_links' => ['instagram' => 'https://www.instagram.com/reel/demo/', 'facebook' => '', 'tiktok' => '', 'other' => ''],
            'tasks' => [$task->id => ['title' => 'Tarea editada', 'is_done' => '1']],
            'delete_task_ids' => [],
            'new_tasks' => ['Nueva tarea'],
            'return_view' => 'month',
            'return_month' => '2026-12',
        ])->assertRedirect();

        $fresh = $content->fresh(['tasks']);
        $this->assertSame('Actualizado', $fresh->title);
        $this->assertSame(Content::STATUS_EDITED, $fresh->status);
        $this->assertSame('https://www.instagram.com/reel/demo/', $fresh->published_links['instagram']);
        $this->assertTrue($fresh->tasks->firstWhere('id', $task->id)->is_done);
        $this->assertTrue($fresh->tasks->contains('title', 'Nueva tarea'));
    }

    public function test_content_form_validates_required_fields(): void
    {
        $content = Content::create([
            'title' => 'Original', 'planned_date' => '2026-12-16', 'status' => 'pending', 'published_links' => [],
        ]);
        $admin = $this->admin();

        $this->actingAs($admin)
            ->from(route('contents.index', ['selected' => $content->id]))
            ->put(route('contents.update', $content), ['title' => 'Título', 'planned_date' => 'fecha-mala', 'status' => 'inventado'])
            ->assertRedirect(route('contents.index', ['selected' => $content->id]))
            ->assertSessionHasErrors(['planned_date', 'status']);

        $this->assertSame('Original', $content->fresh()->title);
    }

    public function test_script_presenter_estimates_missing_times_without_changing_spoken_text(): void
    {
        $presenter = app(ContentScriptPresenter::class);
        $result = $presenter->present("| En pantalla | Lo que dices |\n|---|---|\n| Cámara | «Texto hablado exacto para estimar.» |\n| OBS demo | «Segundo bloque hablado.» |");

        $this->assertCount(2, $result['blocks']);
        $this->assertTrue($result['has_estimated']);
        $this->assertSame('Texto hablado exacto para estimar.', $result['blocks'][0]['say']);
        $this->assertSame('Segundo bloque hablado.', $result['blocks'][1]['say']);
    }
}

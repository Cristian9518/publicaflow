<?php

namespace App\Mcp\Tools;

use App\Models\Content;
use App\Models\ContentSeries;
use App\Services\ContentManager;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;

#[Name('create-content')]
#[Description('Crea un contenido nuevo en el calendario editorial con título, fecha prevista, serie opcional, guion, copies y checklist. Si no se envían tareas, crea la checklist estándar de producción. No publica en redes sociales.')]
class CreateContentTool extends Tool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'title' => $schema->string()->max(200)->description('Título o tema del contenido.')->required(),
            'planned_date' => $schema->string()->description('Fecha prevista de publicación en formato YYYY-MM-DD.')->required(),
            'code' => $schema->string()->max(40)->description('Código visible opcional, por ejemplo V25.'),
            'content_series_id' => $schema->integer()->min(1)->description('ID de una serie existente.'),
            'series' => $schema->string()->max(120)->description('Nombre o slug de la serie; si no existe se crea. Se ignora si envías content_series_id.'),
            'status' => $schema->string()->max(30)->description('Estado inicial: pending (por defecto), recorded, edited o published. También acepta su nombre en español.'),
            'hook' => $schema->string()->description('Gancho de los primeros segundos.'),
            'cta' => $schema->string()->description('Llamada a la acción final.'),
            'script' => $schema->string()->description('Guion completo.'),
            'recording_instructions' => $schema->string()->description('Instrucciones de grabación.'),
            'editing_instructions' => $schema->string()->description('Instrucciones de edición.'),
            'material_available' => $schema->string()->description('Material audiovisual disponible.'),
            'material_pending' => $schema->string()->description('Material pendiente de grabar.'),
            'copy_instagram' => $schema->string()->description('Copy completo para Instagram.'),
            'copy_facebook' => $schema->string()->description('Copy completo para Facebook.'),
            'copy_tiktok' => $schema->string()->description('Copy completo para TikTok.'),
            'notes' => $schema->string()->description('Notas de producción y privacidad.'),
            'tasks' => $schema->array()->items($schema->string()->max(255))->description('Títulos de la checklist inicial; si se omite usa la checklist estándar de producción.'),
        ];
    }

    public function handle(Request $request, ContentManager $manager): Response
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'planned_date' => ['required', 'date_format:Y-m-d'],
            'code' => ['nullable', 'string', 'max:40'],
            'content_series_id' => ['nullable', 'integer', 'exists:content_series,id'],
            'series' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', 'string', 'max:30'],
            'hook' => ['nullable', 'string', 'max:20000'],
            'cta' => ['nullable', 'string', 'max:20000'],
            'script' => ['nullable', 'string', 'max:200000'],
            'recording_instructions' => ['nullable', 'string', 'max:200000'],
            'editing_instructions' => ['nullable', 'string', 'max:200000'],
            'material_available' => ['nullable', 'string', 'max:100000'],
            'material_pending' => ['nullable', 'string', 'max:100000'],
            'copy_instagram' => ['nullable', 'string', 'max:50000'],
            'copy_facebook' => ['nullable', 'string', 'max:50000'],
            'copy_tiktok' => ['nullable', 'string', 'max:50000'],
            'notes' => ['nullable', 'string', 'max:200000'],
            'tasks' => ['nullable', 'array'],
            'tasks.*' => ['nullable', 'string', 'max:255'],
        ]);

        $status = isset($data['status']) && $data['status'] !== ''
            ? Content::normalizeStatus((string) $data['status'])
            : Content::STATUS_PENDING;

        if ($status === null) {
            return Response::error('Estado no válido. Usa pending, recorded, edited o published.');
        }

        $series = null;

        if (! empty($data['content_series_id'])) {
            $series = ContentSeries::query()->find($data['content_series_id']);

            if (! $series) {
                return Response::error('La serie indicada no existe.');
            }
        } elseif (! empty($data['series'])) {
            $series = $manager->resolveOrCreateSeries(null, $data['series']);
        }

        $taskTitles = array_key_exists('tasks', $data) && is_array($data['tasks'])
            ? array_values($data['tasks'])
            : null;

        $fields = [
            'code', 'title', 'planned_date', 'hook', 'cta', 'script',
            'recording_instructions', 'editing_instructions', 'material_available',
            'material_pending', 'copy_instagram', 'copy_facebook', 'copy_tiktok', 'notes',
        ];
        $attributes = array_intersect_key($data, array_flip($fields));

        if (array_key_exists('code', $attributes)) {
            $attributes['code'] = filled($attributes['code']) ? trim((string) $attributes['code']) : null;
        }

        $content = $manager->createContent($attributes + [
            'content_series_id' => $series?->id,
            'status' => $status,
            'published_links' => [],
            'created_by' => null,
        ], $taskTitles);

        return Response::json([
            'content' => $content->toDetailArray(),
            'message' => 'Contenido creado en el calendario editorial. No se publicó en redes sociales.',
        ]);
    }
}

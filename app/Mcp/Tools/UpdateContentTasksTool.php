<?php

namespace App\Mcp\Tools;

use App\Mcp\Tools\Concerns\ResolvesContent;
use App\Services\ContentManager;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use InvalidArgumentException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;

#[Name('update-content-tasks')]
#[Description('Actualiza la checklist de producción de un contenido: edita o completa una tarea con task_id, agrega nuevas con new_tasks o elimina con remove_task_ids. Devuelve la checklist resultante con sus conteos.')]
class UpdateContentTasksTool extends Tool
{
    use ResolvesContent;

    public function schema(JsonSchema $schema): array
    {
        return $this->contentIdentifierSchema($schema) + [
            'task_id' => $schema->integer()->min(1)->description('ID de una tarea existente para editar su título o marcarla completada.'),
            'title' => $schema->string()->max(255)->description('Nuevo título de la tarea (requiere task_id).'),
            'is_done' => $schema->boolean()->description('true para completar la tarea o false para reabrirla (requiere task_id).'),
            'new_tasks' => $schema->array()->items($schema->string()->max(255))->description('Lista de nuevas tareas para agregar a la checklist.'),
            'remove_task_ids' => $schema->array()->items($schema->integer()->min(1))->description('IDs de tareas que se quieren eliminar.'),
        ];
    }

    public function handle(Request $request, ContentManager $manager): Response
    {
        $data = $request->validate([
            'content_id' => ['nullable', 'integer', 'min:1'],
            'code' => ['nullable', 'string', 'max:40'],
            'task_id' => ['nullable', 'integer', 'min:1'],
            'title' => ['nullable', 'string', 'max:255'],
            'is_done' => ['nullable', 'boolean'],
            'new_tasks' => ['nullable', 'array'],
            'new_tasks.*' => ['nullable', 'string', 'max:255'],
            'remove_task_ids' => ['nullable', 'array'],
            'remove_task_ids.*' => ['integer', 'min:1'],
        ]);

        $content = $this->locateContent($data, $manager);

        if ($content instanceof Response) {
            return $content;
        }

        if ((array_key_exists('title', $data) || array_key_exists('is_done', $data)) && empty($data['task_id'])) {
            return Response::error('Envía task_id para editar el título o el estado de una tarea.');
        }

        if (empty($data['task_id']) && empty($data['new_tasks']) && empty($data['remove_task_ids'])) {
            return Response::error('Indica task_id, new_tasks o remove_task_ids.');
        }

        try {
            $content = $manager->updateTasks($content, $data);
        } catch (InvalidArgumentException $exception) {
            return Response::error($exception->getMessage());
        }

        $tasks = $content->tasks;

        return Response::json([
            'content' => $content->toSummaryArray(),
            'tasks' => $tasks->map(fn ($task): array => [
                'id' => $task->id,
                'title' => $task->title,
                'is_done' => (bool) $task->is_done,
                'sort_order' => $task->sort_order,
            ])->all(),
            'tasks_total' => $tasks->count(),
            'tasks_done' => $tasks->where('is_done', true)->count(),
            'pending_tasks' => $tasks->where('is_done', false)->count(),
            'message' => 'Checklist de producción actualizada.',
        ]);
    }
}

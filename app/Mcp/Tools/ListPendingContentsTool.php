<?php

namespace App\Mcp\Tools;

use App\Models\Content;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;

#[Name('list-pending-contents')]
#[Description('Lista contenidos pendientes (no publicados) con fecha prevista, estado, serie y tareas pendientes de la checklist. Sirve para saber qué falta por grabar, editar o publicar. Solo lectura; no publica en redes.')]
class ListPendingContentsTool extends Tool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'status' => $schema->string()->max(30)->description('Filtro opcional: pending, recorded o edited (pendiente, grabado o editado). Si se omite, devuelve todos los no publicados.'),
            'until_date' => $schema->string()->description('Fecha máxima prevista en formato YYYY-MM-DD.'),
            'limit' => $schema->integer()->min(1)->max(100)->default(50)->description('Cantidad máxima de contenidos.'),
        ];
    }

    public function handle(Request $request): Response
    {
        $data = $request->validate([
            'status' => ['nullable', 'string', 'max:30'],
            'until_date' => ['nullable', 'date_format:Y-m-d'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $status = null;

        if (! empty($data['status'])) {
            $status = Content::normalizeStatus($data['status']);

            if (! in_array($status, [Content::STATUS_PENDING, Content::STATUS_RECORDED, Content::STATUS_EDITED], true)) {
                return Response::error('Para contenidos pendientes usa status pending, recorded o edited.');
            }
        }

        $limit = (int) ($data['limit'] ?? 50);
        $contents = Content::query()
            ->with(['series', 'tasks'])
            ->when($status, fn ($query) => $query->where('status', $status), fn ($query) => $query->where('status', '!=', Content::STATUS_PUBLISHED))
            ->when(! empty($data['until_date']), fn ($query) => $query->whereDate('planned_date', '<=', $data['until_date']))
            ->orderBy('planned_date')
            ->orderBy('code')
            ->limit($limit)
            ->get();

        $pendingTasks = $contents->sum(fn (Content $content): int => $content->tasks->where('is_done', false)->count());

        return Response::json([
            'count' => $contents->count(),
            'pending_tasks' => $pendingTasks,
            'contents' => $contents->map(fn (Content $content): array => $content->toSummaryArray())->all(),
        ]);
    }
}

<?php

namespace App\Mcp\Tools;

use App\Models\Content;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;

#[Name('get-content-day')]
#[Description('Consulta todos los contenidos planificados para una fecha concreta, con guion, gancho, CTA, copies, instrucciones, material y checklist. Solo lectura; nunca publica en redes.')]
class GetContentDayTool extends Tool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'date' => $schema->string()->description('Fecha de publicación prevista en formato YYYY-MM-DD.')->required(),
        ];
    }

    public function handle(Request $request): Response
    {
        $data = $request->validate(['date' => ['required', 'date_format:Y-m-d']]);
        $contents = Content::query()
            ->with(['series', 'tasks'])
            ->whereDate('planned_date', $data['date'])
            ->orderBy('code')
            ->orderBy('id')
            ->get();

        return Response::json([
            'date' => $data['date'],
            'count' => $contents->count(),
            'contents' => $contents->map(fn (Content $content): array => $content->toDetailArray())->all(),
        ]);
    }
}

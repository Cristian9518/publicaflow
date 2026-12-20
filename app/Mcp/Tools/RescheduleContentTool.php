<?php

namespace App\Mcp\Tools;

use App\Mcp\Tools\Concerns\ResolvesContent;
use App\Services\ContentManager;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;

#[Name('reschedule-content')]
#[Description('Cambia la fecha prevista de publicación de un contenido en el calendario editorial. Solo mueve la fecha planificada; no programa ni publica en redes sociales.')]
class RescheduleContentTool extends Tool
{
    use ResolvesContent;

    public function schema(JsonSchema $schema): array
    {
        return $this->contentIdentifierSchema($schema) + [
            'planned_date' => $schema->string()->description('Nueva fecha prevista en formato YYYY-MM-DD.')->required(),
        ];
    }

    public function handle(Request $request, ContentManager $manager): Response
    {
        $data = $request->validate([
            'content_id' => ['nullable', 'integer', 'min:1'],
            'code' => ['nullable', 'string', 'max:40'],
            'planned_date' => ['required', 'date_format:Y-m-d'],
        ]);

        $content = $this->locateContent($data, $manager);

        if ($content instanceof Response) {
            return $content;
        }

        $previous = $content->planned_date?->format('Y-m-d');
        $content = $manager->updateContent($content, ['planned_date' => $data['planned_date']]);

        return Response::json([
            'content' => $content->toSummaryArray(),
            'previous_date' => $previous,
            'planned_date' => $content->planned_date?->format('Y-m-d'),
            'message' => 'Fecha prevista actualizada en el calendario editorial. No se publicó en redes sociales.',
        ]);
    }
}

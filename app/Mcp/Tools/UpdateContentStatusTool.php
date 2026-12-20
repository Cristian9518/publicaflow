<?php

namespace App\Mcp\Tools;

use App\Mcp\Tools\Concerns\ResolvesContent;
use App\Models\Content;
use App\Services\ContentManager;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;

#[Name('update-content-status')]
#[Description('Actualiza el estado de producción de un contenido: pending (pendiente), recorded (grabado), edited (editado) o published (publicado). Solo cambia el estado editorial local; nunca publica en redes sociales.')]
class UpdateContentStatusTool extends Tool
{
    use ResolvesContent;

    public function schema(JsonSchema $schema): array
    {
        return $this->contentIdentifierSchema($schema) + [
            'status' => $schema->string()->description('Nuevo estado: pending, recorded, edited o published (también acepta pendiente, grabado, editado o publicado).')->required(),
        ];
    }

    public function handle(Request $request, ContentManager $manager): Response
    {
        $data = $request->validate([
            'content_id' => ['nullable', 'integer', 'min:1'],
            'code' => ['nullable', 'string', 'max:40'],
            'status' => ['required', 'string', 'max:30'],
        ]);

        $content = $this->locateContent($data, $manager);

        if ($content instanceof Response) {
            return $content;
        }

        $status = Content::normalizeStatus($data['status']);

        if ($status === null) {
            return Response::error('Estado no válido. Usa pending, recorded, edited o published.');
        }

        $content = $manager->updateContent($content, ['status' => $status]);

        return Response::json([
            'content' => $content->toSummaryArray(),
            'status' => $content->status,
            'status_label' => $content->statusLabel(),
            'message' => "Estado actualizado a {$content->statusLabel()}. No se publicó ni programó nada en redes sociales.",
        ]);
    }
}

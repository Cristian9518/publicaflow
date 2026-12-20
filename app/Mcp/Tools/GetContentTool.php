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

#[Name('get-content')]
#[Description('Obtiene toda la información de un contenido: guion completo, gancho, CTA, instrucciones de grabación y edición, material disponible y pendiente, copies para Instagram, Facebook y TikTok, enlaces publicados y checklist de producción. Solo lectura; no publica en redes.')]
class GetContentTool extends Tool
{
    use ResolvesContent;

    public function schema(JsonSchema $schema): array
    {
        return $this->contentIdentifierSchema($schema);
    }

    public function handle(Request $request, ContentManager $manager): Response
    {
        $data = $request->validate([
            'content_id' => ['nullable', 'integer', 'min:1'],
            'code' => ['nullable', 'string', 'max:40'],
        ]);

        $content = $this->locateContent($data, $manager);

        if ($content instanceof Response) {
            return $content;
        }

        return Response::json(['content' => $content->toDetailArray()]);
    }
}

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

#[Name('update-content-copies')]
#[Description('Actualiza los copies de Instagram, Facebook y TikTok de un contenido. Puedes enviar uno o varios campos; los no enviados se conservan. No publica en redes sociales.')]
class UpdateContentCopiesTool extends Tool
{
    use ResolvesContent;

    public function schema(JsonSchema $schema): array
    {
        return $this->contentIdentifierSchema($schema) + [
            'copy_instagram' => $schema->string()->description('Copy completo para Instagram.'),
            'copy_facebook' => $schema->string()->description('Copy completo para Facebook.'),
            'copy_tiktok' => $schema->string()->description('Copy completo para TikTok.'),
        ];
    }

    public function handle(Request $request, ContentManager $manager): Response
    {
        $data = $request->validate([
            'content_id' => ['nullable', 'integer', 'min:1'],
            'code' => ['nullable', 'string', 'max:40'],
            'copy_instagram' => ['nullable', 'string', 'max:50000'],
            'copy_facebook' => ['nullable', 'string', 'max:50000'],
            'copy_tiktok' => ['nullable', 'string', 'max:50000'],
        ]);

        $content = $this->locateContent($data, $manager);

        if ($content instanceof Response) {
            return $content;
        }

        $updates = array_intersect_key($data, array_flip(['copy_instagram', 'copy_facebook', 'copy_tiktok']));

        if ($updates === []) {
            return Response::error('Indica al menos un copy para actualizar.');
        }

        $content = $manager->updateContent($content, $updates);

        return Response::json([
            'content' => $content->toSummaryArray(),
            'copy_instagram' => $content->copy_instagram,
            'copy_facebook' => $content->copy_facebook,
            'copy_tiktok' => $content->copy_tiktok,
            'message' => 'Copies actualizados. No se publicó nada en redes sociales.',
        ]);
    }
}

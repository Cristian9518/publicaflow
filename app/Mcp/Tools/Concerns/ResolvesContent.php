<?php

namespace App\Mcp\Tools\Concerns;

use App\Models\Content;
use App\Services\ContentManager;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Response;

trait ResolvesContent
{
    /**
     * @return array<string, mixed>
     */
    protected function contentIdentifierSchema(JsonSchema $schema): array
    {
        return [
            'content_id' => $schema->integer()->min(1)->description('ID del contenido. Envía content_id o code.'),
            'code' => $schema->string()->max(40)->description('Código visible del contenido, por ejemplo V01. Envía content_id o code.'),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function locateContent(array $data, ContentManager $manager): Content|Response
    {
        $content = $manager->resolveContent(
            isset($data['content_id']) ? (int) $data['content_id'] : null,
            isset($data['code']) ? (string) $data['code'] : null,
        );

        if (! $content) {
            return Response::error('No se encontró el contenido indicado. Usa content_id o code válido.');
        }

        return $content;
    }
}

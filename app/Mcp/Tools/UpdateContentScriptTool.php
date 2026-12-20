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

#[Name('update-content-script')]
#[Description('Actualiza el guion completo, gancho, llamada a la acción, instrucciones de grabación o edición, material y notas de un contenido existente. No modifica los copies ni la fecha ni el estado. No publica en redes sociales.')]
class UpdateContentScriptTool extends Tool
{
    use ResolvesContent;

    public function schema(JsonSchema $schema): array
    {
        return $this->contentIdentifierSchema($schema) + [
            'hook' => $schema->string()->description('Nuevo gancho.'),
            'cta' => $schema->string()->description('Nueva llamada a la acción.'),
            'script' => $schema->string()->description('Nuevo guion completo.'),
            'recording_instructions' => $schema->string()->description('Nuevas instrucciones de grabación.'),
            'editing_instructions' => $schema->string()->description('Nuevas instrucciones de edición.'),
            'material_available' => $schema->string()->description('Material audiovisual disponible actualizado.'),
            'material_pending' => $schema->string()->description('Material pendiente de grabar actualizado.'),
            'notes' => $schema->string()->description('Notas de producción y privacidad.'),
        ];
    }

    public function handle(Request $request, ContentManager $manager): Response
    {
        $data = $request->validate([
            'content_id' => ['nullable', 'integer', 'min:1'],
            'code' => ['nullable', 'string', 'max:40'],
            'hook' => ['nullable', 'string', 'max:20000'],
            'cta' => ['nullable', 'string', 'max:20000'],
            'script' => ['nullable', 'string', 'max:200000'],
            'recording_instructions' => ['nullable', 'string', 'max:200000'],
            'editing_instructions' => ['nullable', 'string', 'max:200000'],
            'material_available' => ['nullable', 'string', 'max:100000'],
            'material_pending' => ['nullable', 'string', 'max:100000'],
            'notes' => ['nullable', 'string', 'max:200000'],
        ]);

        $content = $this->locateContent($data, $manager);

        if ($content instanceof Response) {
            return $content;
        }

        $fields = ['hook', 'cta', 'script', 'recording_instructions', 'editing_instructions', 'material_available', 'material_pending', 'notes'];
        $updates = array_intersect_key($data, array_flip($fields));

        if ($updates === []) {
            return Response::error('Indica al menos un campo del guion o instrucciones para actualizar.');
        }

        $content = $manager->updateContent($content, $updates);

        return Response::json([
            'content' => $content->toDetailArray(),
            'message' => 'Guion e instrucciones actualizados. No se publicó nada en redes sociales.',
        ]);
    }
}

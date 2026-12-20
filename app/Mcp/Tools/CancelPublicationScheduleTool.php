<?php

namespace App\Mcp\Tools;

use App\Models\Publication;
use App\Services\Publishing\PublicationScheduler;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use RuntimeException;

#[Name('cancel-publication-schedule')]
#[Description('Cancela la programación de una publicación y la devuelve a "ready". Los canales ya publicados no se tocan. Úsala antes de que llegue la hora si el titular quiere detener la publicación.')]
class CancelPublicationScheduleTool extends Tool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->min(1)->required()->description('ID de la publicación programada.'),
        ];
    }

    public function handle(Request $request, PublicationScheduler $scheduler): Response
    {
        $data = $request->validate(['id' => ['required', 'integer', 'min:1']]);
        $publication = Publication::query()->find($data['id']);

        if (! $publication) {
            return Response::error('No existe esa publicación.');
        }

        try {
            $scheduler->cancel($publication);
        } catch (RuntimeException $exception) {
            return Response::error($exception->getMessage());
        }

        return Response::json([
            'id' => $publication->id,
            'status' => 'ready',
            'message' => 'Programación cancelada. La publicación vuelve a estar lista para revisión.',
        ]);
    }
}

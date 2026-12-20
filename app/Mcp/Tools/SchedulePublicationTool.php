<?php

namespace App\Mcp\Tools;

use App\Models\Publication;
use App\Services\Publishing\PublicationScheduler;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use RuntimeException;

#[Name('schedule-publication')]
#[Description('Publica o programa una publicación en los canales indicados, ahora o a la hora que indique el titular. Úsala solo cuando el titular lo pida expresamente en el chat. Cada canal exige su texto, estar conectado y que el medio o enlace ya exista. Sin scheduled_local queda en cola para publicarse ahora; con scheduled_local usa la hora local configurada (por defecto America/Bogota, formato YYYY-MM-DDTHH:mm).')]
class SchedulePublicationTool extends Tool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->min(1)->required()->description('ID de la publicación.'),
            'channels' => $schema->array()->items($schema->string()->enum(array_keys(Publication::CHANNELS)))->required()->description('Canales donde se publicará.'),
            'scheduled_local' => $schema->string()->description('Opcional. Fecha y hora local configurada (por defecto America/Bogota), formato YYYY-MM-DDTHH:mm. Si se omite, se publica ahora.'),
        ];
    }

    public function handle(Request $request, PublicationScheduler $scheduler): Response
    {
        $data = $request->validate([
            'id' => ['required', 'integer', 'min:1'],
            'channels' => ['required', 'array', 'min:1'],
            'channels.*' => ['string', 'in:'.implode(',', array_keys(Publication::CHANNELS))],
            'scheduled_local' => ['nullable', 'date_format:Y-m-d\TH:i'],
        ]);

        $publication = Publication::query()->find($data['id']);

        if (! $publication) {
            return Response::error('No existe esa publicación.');
        }

        $timezone = config('content.timezone', 'America/Bogota');
        $at = filled($data['scheduled_local'] ?? null)
            ? CarbonImmutable::createFromFormat('Y-m-d\TH:i', $data['scheduled_local'], $timezone)
            : null;

        try {
            $when = $scheduler->schedule($publication, $data['channels'], $at);
        } catch (RuntimeException $exception) {
            return Response::error($exception->getMessage());
        }

        return Response::json([
            'id' => $publication->id,
            'status' => 'scheduled',
            'scheduled_at' => $when->toIso8601String(),
            'channels' => array_values($data['channels']),
            'message' => $at
                ? 'Programado para la hora indicada. Se publica automáticamente; puedes cancelarlo con cancel-publication-schedule antes de esa hora.'
                : 'En cola para publicarse ahora (menos de un minuto). Confirma el resultado con get-publication: cada canal pasa a "published" con su enlace, o muestra el error.',
        ]);
    }
}

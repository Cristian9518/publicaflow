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

#[Name('reschedule-publication')]
#[Description('Cambia la fecha y hora de una publicación programada, conservando sus canales y lo que ya se haya publicado. Usa la hora local configurada (por defecto America/Bogota, formato YYYY-MM-DDTHH:mm). Úsala solo cuando el titular pida cambiar la fecha; no publica antes de tiempo.')]
class ReschedulePublicationTool extends Tool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->min(1)->required()->description('ID de la publicación programada.'),
            'scheduled_local' => $schema->string()->required()->description('Nueva fecha y hora local YYYY-MM-DDTHH:mm (America/Bogota), futura.'),
        ];
    }

    public function handle(Request $request, PublicationScheduler $scheduler): Response
    {
        $data = $request->validate([
            'id' => ['required', 'integer', 'min:1'],
            'scheduled_local' => ['required', 'date_format:Y-m-d\TH:i'],
        ]);

        $publication = Publication::query()->with('targets')->find($data['id']);

        if (! $publication) {
            return Response::error('No existe esa publicación.');
        }

        if ($publication->status !== 'scheduled') {
            return Response::error('Solo se puede reprogramar una publicación que esté programada.');
        }

        if ($publication->targets->contains('status', 'publishing')) {
            return Response::error('Ya se está publicando; espera a que termine.');
        }

        $timezone = config('content.timezone', 'America/Bogota');
        $at = CarbonImmutable::createFromFormat('Y-m-d\TH:i', $data['scheduled_local'], $timezone);

        if ($at->lessThan(now()->subMinute())) {
            return Response::error('La fecha y hora ya pasaron; elige una futura.');
        }

        $channels = $publication->targets->where('status', '!=', 'published')->pluck('channel')->values()->all();

        if ($channels === []) {
            return Response::error('No hay canales pendientes para reprogramar.');
        }

        try {
            $scheduler->cancel($publication);
            $when = $scheduler->schedule($publication->fresh(), $channels, $at);
        } catch (RuntimeException $exception) {
            return Response::error($exception->getMessage());
        }

        return Response::json([
            'id' => $publication->id,
            'status' => 'scheduled',
            'scheduled_at' => $when->toIso8601String(),
            'channels' => $channels,
            'message' => 'Fecha de publicación actualizada. Los canales ya publicados no se modificaron.',
        ]);
    }
}

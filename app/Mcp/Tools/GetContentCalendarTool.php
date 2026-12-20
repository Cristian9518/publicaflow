<?php

namespace App\Mcp\Tools;

use App\Models\Content;
use App\Services\ContentManager;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;

#[Name('get-content-calendar')]
#[Description('Consulta el calendario editorial de contenido de Soy Cristian Loaiza por mes o por semana. Devuelve los contenidos con serie, fecha prevista, estado y tareas pendientes. Solo lectura; nunca publica en redes sociales.')]
class GetContentCalendarTool extends Tool
{
    public function schema(JsonSchema $schema): array
    {
        return [
            'month' => $schema->string()->description('Mes en formato YYYY-MM. Si se omite month y week, usa el mes actual.'),
            'week' => $schema->string()->description('Cualquier fecha YYYY-MM-DD de la semana que se quiere consultar.'),
            'series' => $schema->string()->max(120)->description('Filtro opcional por serie: ID, slug o nombre.'),
            'status' => $schema->string()->max(30)->description('Filtro opcional: pending, recorded, edited, published (o pendiente, grabado, editado, publicado).'),
        ];
    }

    public function handle(Request $request, ContentManager $manager): Response
    {
        $data = $request->validate([
            'month' => ['nullable', 'string', 'regex:/\A\d{4}-\d{2}\z/'],
            'week' => ['nullable', 'date_format:Y-m-d'],
            'series' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', 'string', 'max:30'],
        ]);

        if (! empty($data['month']) && ! empty($data['week'])) {
            return Response::error('Usa month o week, no ambos.');
        }

        $timezone = config('content.timezone', 'America/Bogota');
        $today = CarbonImmutable::now($timezone)->startOfDay();
        $view = ! empty($data['week']) ? 'week' : 'month';

        if ($view === 'week') {
            $week = CarbonImmutable::createFromFormat('!Y-m-d', $data['week'], $timezone);

            if (! $week) {
                return Response::error('La fecha de week no es válida. Usa YYYY-MM-DD.');
            }

            $from = $week->startOfWeek(CarbonInterface::MONDAY);
            $to = $from->endOfWeek(CarbonInterface::SUNDAY);
        } else {
            if (! empty($data['month'])) {
                $month = CarbonImmutable::createFromFormat('!Y-m-d', $data['month'].'-01', $timezone);

                if (! $month) {
                    return Response::error('El mes no es válido. Usa YYYY-MM.');
                }
            } else {
                $month = $today->startOfMonth();
            }

            $from = $month->startOfMonth();
            $to = $month->endOfMonth();
        }

        $series = null;

        if (! empty($data['series'])) {
            $series = $manager->resolveSeriesFilter($data['series']);

            if (! $series) {
                return Response::error('No se encontró la serie indicada.');
            }
        }

        $status = null;

        if (! empty($data['status'])) {
            $status = Content::normalizeStatus($data['status']);

            if ($status === null) {
                return Response::error('Estado no válido. Usa pending, recorded, edited o published.');
            }
        }

        $contents = Content::query()
            ->with(['series', 'tasks'])
            ->when($series, fn ($query) => $query->where('content_series_id', $series->id))
            ->when($status, fn ($query) => $query->where('status', $status))
            ->whereDate('planned_date', '>=', $from->toDateString())
            ->whereDate('planned_date', '<=', $to->toDateString())
            ->orderBy('planned_date')
            ->orderBy('code')
            ->orderBy('id')
            ->get();

        return Response::json([
            'view' => $view,
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'timezone' => $timezone,
            'filters' => [
                'series' => $series?->slug,
                'status' => $status,
            ],
            'count' => $contents->count(),
            'contents' => $contents->map(fn (Content $content): array => $content->toSummaryArray())->all(),
        ]);
    }
}

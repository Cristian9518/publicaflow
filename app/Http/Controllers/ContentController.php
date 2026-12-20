<?php

namespace App\Http\Controllers;

use App\Models\Content;
use App\Models\ContentSeries;
use App\Models\ContentTask;
use App\Models\Publication;
use App\Services\ContentManager;
use App\Services\ContentScriptPresenter;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ViewErrorBag;
use Illuminate\Validation\Rule;

class ContentController extends Controller
{
    /** @var array<int, string> */
    private const MONTHS = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];

    /** @var array<int, string> */
    private const MONTHS_SHORT = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];

    /** @var array<int, string> */
    private const WEEKDAYS = ['Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado', 'Domingo'];

    private const NETWORKS = ['facebook' => 'Facebook', 'instagram' => 'Instagram', 'threads' => 'Threads', 'youtube' => 'YouTube', 'tiktok' => 'TikTok'];

    private const STATES = ['scheduled' => 'Programadas', 'published' => 'Publicadas', 'failed' => 'Con error'];

    /** @var array<int, string> */
    private const TABS = ['guion', 'grabacion', 'edicion', 'copies', 'publicacion'];

    public function __construct(
        private ContentManager $contents,
        private ContentScriptPresenter $scripts,
    ) {}

    public function index(Request $request): Response
    {
        $timezone = config('content.timezone', 'America/Bogota');
        $today = CarbonImmutable::now($timezone)->startOfDay();
        $requestedView = $request->query('view');
        $view = in_array($requestedView, ['month', 'week', 'agenda'], true) ? (string) $requestedView : 'month';
        $seriesOptions = ContentSeries::query()->orderBy('name')->get();
        $seriesFilter = $request->integer('series') ?: null;

        if ($seriesFilter && ! $seriesOptions->contains('id', $seriesFilter)) {
            $seriesFilter = null;
        }

        $statusFilter = trim((string) $request->query('status', ''));

        if ($statusFilter !== '' && ! array_key_exists($statusFilter, Content::STATUSES)) {
            $statusFilter = '';
        }

        $search = mb_substr(trim((string) $request->query('q', '')), 0, 100);
        $month = $this->parseMonth($request->query('month'), $today);
        $week = $this->parseDate($request->query('week'), $today)->startOfWeek(CarbonInterface::MONDAY);
        $periodEnd = $month->endOfMonth();

        if ($view === 'month') {
            $periodStart = $month->startOfMonth();
            $periodEnd = $month->endOfMonth();
            $gridStart = $periodStart->startOfWeek(CarbonInterface::MONDAY);
            $gridEnd = $periodEnd->endOfWeek(CarbonInterface::SUNDAY);
        } elseif ($view === 'week') {
            $periodStart = $week;
            $periodEnd = $week->endOfWeek(CarbonInterface::SUNDAY);
            $gridStart = $week;
            $gridEnd = $periodEnd;
        } else {
            $periodStart = $month->startOfMonth();
            $periodEnd = $month->endOfMonth();
            $gridStart = $periodStart;
            $gridEnd = $periodEnd;
        }

        $network = (string) $request->query('network', '');
        $network = array_key_exists($network, self::NETWORKS) ? $network : '';
        $state = (string) $request->query('state', '');
        $state = array_key_exists($state, self::STATES) ? $state : '';

        $publicationsByDate = Publication::query()->with('targets')
            ->whereNotNull('scheduled_at')
            ->whereBetween('scheduled_at', [$gridStart->startOfDay()->utc(), $gridEnd->endOfDay()->utc()])
            ->when($search !== '', fn ($builder) => $builder->where('title', 'like', '%'.$search.'%'))
            ->when($network !== '', fn ($builder) => $builder->whereHas('targets', fn ($targets) => $targets->where('channel', 'like', $network.'%')))
            ->when($state === 'failed', fn ($builder) => $builder->whereHas('targets', fn ($targets) => $targets->where('status', 'failed')))
            ->when($state !== '' && $state !== 'failed', fn ($builder) => $builder->where('status', $state))
            ->orderBy('scheduled_at')->get()
            ->groupBy(fn (Publication $publication): string => $publication->scheduled_at->setTimezone($timezone)->toDateString());

        $publicationStatusCounts = Publication::query()
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $publicationTotal = $publicationStatusCounts->sum();
        $failedTargets = \App\Models\PublicationTarget::query()->where('status', 'failed')->count();

        $weeks = [];
        $weekDays = [];
        $agendaDays = [];

        if ($view === 'month') {
            $cells = [];

            for ($cursor = $gridStart; $cursor->lessThanOrEqualTo($gridEnd); $cursor = $cursor->addDay()) {
                $key = $cursor->toDateString();
                $cells[] = [
                    'date' => $cursor,
                    'key' => $key,
                    'inPeriod' => $cursor->month === $month->month && $cursor->year === $month->year,
                    'isToday' => $cursor->equalTo($today),
                    'contents' => $publicationsByDate->get($key, collect()),
                ];
            }

            $weeks = array_chunk($cells, 7);
        } elseif ($view === 'week') {
            for ($cursor = $week; $cursor->lessThanOrEqualTo($periodEnd); $cursor = $cursor->addDay()) {
                $key = $cursor->toDateString();
                $weekDays[] = [
                    'date' => $cursor,
                    'key' => $key,
                    'isToday' => $cursor->equalTo($today),
                    'contents' => $publicationsByDate->get($key, collect()),
                ];
            }
        } else {
            $agendaDays = $publicationsByDate
                ->map(function ($items, string $key) use ($today, $timezone): array {
                    $date = CarbonImmutable::createFromFormat('!Y-m-d', $key, $timezone)->startOfDay();

                    return [
                        'date' => $date,
                        'key' => $key,
                        'isToday' => $key === $today->toDateString(),
                        'contents' => $items,
                    ];
                })
                ->values()
                ->all();
        }

        $calendarParams = array_filter([
            'view' => $view,
            'month' => in_array($view, ['month', 'agenda'], true) ? $month->format('Y-m') : null,
            'week' => $view === 'week' ? $week->format('Y-m-d') : null,
            'series' => $seriesFilter,
            'status' => $statusFilter !== '' ? $statusFilter : null,
            'q' => $search !== '' ? $search : null,
            'network' => $network !== '' ? $network : null,
            'state' => $state !== '' ? $state : null,
        ], fn ($value): bool => $value !== null && $value !== '');

        $isWeek = $view === 'week';
        $periodParam = $isWeek ? 'week' : 'month';
        $previousPeriod = $isWeek ? $week->subWeek()->format('Y-m-d') : $month->subMonthNoOverflow()->format('Y-m');
        $nextPeriod = $isWeek ? $week->addWeek()->format('Y-m-d') : $month->addMonthNoOverflow()->format('Y-m');
        $todayPeriod = $isWeek ? $today->startOfWeek(CarbonInterface::MONDAY)->format('Y-m-d') : $today->format('Y-m');
        $weekAnchor = $view === 'week' ? $week : $today->startOfWeek(CarbonInterface::MONDAY);

        return response()->view('contents.index', [
            'agenda' => Publication::query()->with('targets')->where('status', 'scheduled')->orderBy('scheduled_at')->limit(15)->get(),
            'toSchedule' => Publication::query()->with('targets')->whereIn('status', ['draft', 'ready', 'approved'])->latest('updated_at')->limit(8)->get(),
            'view' => $view,
            'month' => $month,
            'week' => $week,
            'monthLabel' => $this->monthLabel($month),
            'weekLabel' => $this->weekLabel($week, $periodEnd),
            'weeks' => $weeks,
            'weekDays' => $weekDays,
            'agendaDays' => $agendaDays,
            'weekdays' => self::WEEKDAYS,
            'monthNames' => self::MONTHS,
            'todayKey' => $today->toDateString(),
            'calendarParams' => $calendarParams,
            'seriesOptions' => $seriesOptions,
            'seriesFilter' => $seriesFilter,
            'statusFilter' => $statusFilter,
            'search' => $search,
            'network' => $network,
            'state' => $state,
            'networks' => self::NETWORKS,
            'states' => self::STATES,
            'publicationStatusCounts' => $publicationStatusCounts,
            'publicationTotal' => $publicationTotal,
            'failedTargets' => $failedTargets,
            'prevUrl' => route('contents.index', [...$calendarParams, $periodParam => $previousPeriod]),
            'nextUrl' => route('contents.index', [...$calendarParams, $periodParam => $nextPeriod]),
            'todayUrl' => route('contents.index', [...$calendarParams, $periodParam => $todayPeriod]),
            'monthViewUrl' => route('contents.index', array_filter([...$calendarParams, 'view' => 'month', 'month' => $month->format('Y-m'), 'week' => null], fn ($value): bool => $value !== null && $value !== '')),
            'weekViewUrl' => route('contents.index', array_filter([...$calendarParams, 'view' => 'week', 'week' => $weekAnchor->format('Y-m-d'), 'month' => null], fn ($value): bool => $value !== null && $value !== '')),
            'agendaViewUrl' => route('contents.index', array_filter([...$calendarParams, 'view' => 'agenda', 'month' => $month->format('Y-m'), 'week' => null], fn ($value): bool => $value !== null && $value !== '')),
            'closeUrl' => route('contents.index', $calendarParams),
        ])->header('Cache-Control', 'no-store, private');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);

        $content = DB::transaction(function () use ($request, $data): Content {
            $series = $this->resolveSeries($data);
            $attributes = $this->contentAttributes($data, [
                'content_series_id' => $series?->id,
                'status' => $data['status'],
                'published_links' => $this->publishedLinks($request),
                'created_by' => $request->user()->id,
            ]);

            return $this->contents->createContent($attributes);
        });

        return redirect()
            ->to($this->calendarUrl($request, ['selected' => $content->id]))
            ->with('status', "Contenido {$content->code} creado. Su checklist de producción ya está lista.");
    }

    public function update(Request $request, Content $content): RedirectResponse
    {
        $data = $this->validated($request);

        DB::transaction(function () use ($request, $content, $data): void {
            $series = $this->resolveSeries($data);
            $overrides = [
                'content_series_id' => $series?->id,
                'status' => $data['status'],
            ];

            if ($request->exists('published_links')) {
                $overrides['published_links'] = $this->publishedLinks($request);
            }

            $attributes = $this->contentAttributes($data, $overrides, true);

            $this->contents->updateContent($content, $attributes);
            $this->contents->syncTasksFromForm(
                $content,
                is_array($request->input('tasks')) ? $request->input('tasks') : [],
                is_array($request->input('new_tasks')) ? $request->input('new_tasks') : [],
                is_array($request->input('delete_task_ids')) ? $request->input('delete_task_ids') : [],
            );
        });

        return redirect()
            ->to($this->calendarUrl($request, ['selected' => $content->id]))
            ->with('status', 'Contenido actualizado. Los cambios quedaron guardados en el calendario.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'code' => ['nullable', 'string', 'max:40'],
            'content_series_id' => ['nullable', 'integer', 'exists:content_series,id'],
            'new_series_name' => ['nullable', 'string', 'max:120'],
            'planned_date' => ['required', 'date_format:Y-m-d'],
            'status' => ['required', Rule::in(array_keys(Content::STATUSES))],
            'hook' => ['nullable', 'string', 'max:20000'],
            'cta' => ['nullable', 'string', 'max:20000'],
            'script' => ['nullable', 'string', 'max:200000'],
            'recording_instructions' => ['nullable', 'string', 'max:200000'],
            'editing_instructions' => ['nullable', 'string', 'max:200000'],
            'material_available' => ['nullable', 'string', 'max:100000'],
            'material_pending' => ['nullable', 'string', 'max:100000'],
            'copy_instagram' => ['nullable', 'string', 'max:50000'],
            'copy_facebook' => ['nullable', 'string', 'max:50000'],
            'copy_tiktok' => ['nullable', 'string', 'max:50000'],
            'published_links' => ['nullable', 'array'],
            'published_links.instagram' => ['nullable', 'url:http,https', 'max:500'],
            'published_links.facebook' => ['nullable', 'url:http,https', 'max:500'],
            'published_links.tiktok' => ['nullable', 'url:http,https', 'max:500'],
            'published_links.other' => ['nullable', 'url:http,https', 'max:500'],
            'notes' => ['nullable', 'string', 'max:200000'],
            'tasks' => ['nullable', 'array'],
            'tasks.*.title' => ['nullable', 'string', 'max:255'],
            'tasks.*.is_done' => ['nullable', 'in:0,1'],
            'new_tasks' => ['nullable', 'array'],
            'new_tasks.*' => ['nullable', 'string', 'max:255'],
            'delete_task_ids' => ['nullable', 'array'],
            'delete_task_ids.*' => ['integer'],
            'return_view' => ['nullable', 'in:month,week,agenda'],
            'return_month' => ['nullable', 'regex:/\A\d{4}-\d{2}\z/'],
            'return_week' => ['nullable', 'date_format:Y-m-d'],
            'return_series' => ['nullable', 'integer'],
            'return_status' => ['nullable', 'string', 'max:20'],
            'return_q' => ['nullable', 'string', 'max:100'],
            'return_tab' => ['nullable', 'in:guion,grabacion,edicion,copies,publicacion'],
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function contentAttributes(array $data, array $overrides = [], bool $partial = false): array
    {
        $fields = [
            'code', 'title', 'planned_date', 'status', 'hook', 'cta', 'script',
            'recording_instructions', 'editing_instructions', 'material_available',
            'material_pending', 'copy_instagram', 'copy_facebook', 'copy_tiktok', 'notes',
        ];

        $attributes = [];

        foreach ($fields as $field) {
            if (! $partial || array_key_exists($field, $data)) {
                $attributes[$field] = $data[$field] ?? null;
            }
        }

        if (array_key_exists('code', $attributes)) {
            $attributes['code'] = filled($attributes['code']) ? trim((string) $attributes['code']) : null;
        }

        return array_merge($attributes, $overrides);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function resolveSeries(array $data): ?ContentSeries
    {
        $newName = trim((string) ($data['new_series_name'] ?? ''));

        if ($newName !== '') {
            return $this->contents->resolveOrCreateSeries(null, $newName);
        }

        return ! empty($data['content_series_id']) ? ContentSeries::query()->find($data['content_series_id']) : null;
    }

    /**
     * @return array<string, string>
     */
    private function publishedLinks(Request $request): array
    {
        $links = $request->input('published_links', []);
        $links = is_array($links) ? $links : [];

        return collect(['instagram', 'facebook', 'tiktok', 'other'])
            ->mapWithKeys(fn (string $network): array => [$network => trim((string) ($links[$network] ?? ''))])
            ->filter(fn (string $url): bool => $url !== '')
            ->all();
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function calendarUrl(Request $request, array $extra = []): string
    {
        $view = in_array($request->input('return_view', $request->query('view', 'month')), ['month', 'week', 'agenda'], true)
            ? (string) $request->input('return_view', $request->query('view', 'month'))
            : 'month';
        $params = ['view' => $view];

        if ($view === 'week') {
            $week = (string) $request->input('return_week', $request->query('week', ''));
            if (preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $week)) {
                $params['week'] = $week;
            }
        } else {
            $month = (string) $request->input('return_month', $request->query('month', ''));
            if (preg_match('/\A\d{4}-\d{2}\z/', $month)) {
                $params['month'] = $month;
            }
        }

        $series = (int) $request->input('return_series', $request->query('series', 0));
        if ($series > 0) {
            $params['series'] = $series;
        }

        $status = (string) $request->input('return_status', $request->query('status', ''));
        if (array_key_exists($status, Content::STATUSES)) {
            $params['status'] = $status;
        }

        $search = mb_substr(trim((string) $request->input('return_q', $request->query('q', ''))), 0, 100);
        if ($search !== '') {
            $params['q'] = $search;
        }

        $tab = (string) $request->input('return_tab', $request->query('tab', ''));
        if (in_array($tab, self::TABS, true)) {
            $params['tab'] = $tab;
        }

        return route('contents.index', array_filter([...$params, ...$extra], fn ($value): bool => $value !== null && $value !== ''));
    }

    private function resolveActiveTab(Request $request, bool $isCreating): string
    {
        $requested = $request->query('tab');

        if (is_string($requested) && in_array($requested, self::TABS, true)) {
            return $requested;
        }

        $errors = session('errors');

        if ($errors instanceof ViewErrorBag) {
            $keys = $errors->getBag('default')->keys();
            $groups = [
                'guion' => ['hook', 'cta', 'script'],
                'grabacion' => ['recording_instructions', 'material_available', 'material_pending', 'tasks', 'new_tasks', 'delete_task_ids'],
                'edicion' => ['editing_instructions', 'notes'],
                'copies' => ['copy_instagram', 'copy_facebook', 'copy_tiktok'],
                'publicacion' => ['title', 'code', 'content_series_id', 'new_series_name', 'planned_date', 'status', 'published_links'],
            ];

            foreach ($groups as $tab => $fields) {
                foreach ($keys as $key) {
                    foreach ($fields as $field) {
                        if ($key === $field || str_starts_with((string) $key, $field.'.')) {
                            return $tab;
                        }
                    }
                }
            }
        }

        return $isCreating ? 'publicacion' : 'guion';
    }

    private function parseMonth(mixed $value, CarbonImmutable $today): CarbonImmutable
    {
        if (is_string($value) && preg_match('/\A(\d{4})-(\d{2})\z/', $value, $match)) {
            $month = (int) $match[2];

            if ($month >= 1 && $month <= 12) {
                return CarbonImmutable::create((int) $match[1], $month, 1, 0, 0, 0, $today->timezone)->startOfDay();
            }
        }

        return $today->startOfMonth();
    }

    private function parseDate(mixed $value, CarbonImmutable $fallback): CarbonImmutable
    {
        if (is_string($value) && preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $value)) {
            try {
                return CarbonImmutable::createFromFormat('!Y-m-d', $value, $fallback->timezone);
            } catch (\Throwable) {
                // Usa la fecha de respaldo.
            }
        }

        return $fallback;
    }

    private function monthLabel(CarbonImmutable $month): string
    {
        return ucfirst(self::MONTHS[$month->month - 1].' '.$month->year);
    }

    private function weekLabel(CarbonImmutable $start, CarbonImmutable $end): string
    {
        $startLabel = $start->day.' '.self::MONTHS_SHORT[$start->month - 1];
        $endLabel = $end->day.' '.self::MONTHS_SHORT[$end->month - 1];

        if ($start->year !== $end->year) {
            return $startLabel.' '.$start->year.' – '.$endLabel.' '.$end->year;
        }

        if ($start->month !== $end->month) {
            return $startLabel.' – '.$endLabel.' '.$end->year;
        }

        return $start->day.' – '.$end->day.' '.self::MONTHS_SHORT[$end->month - 1].' '.$end->year;
    }
}

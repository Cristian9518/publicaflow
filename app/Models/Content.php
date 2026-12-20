<?php

namespace App\Models;

use App\Services\Publishing\ContentPublication;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable([
    'content_series_id',
    'code',
    'title',
    'planned_date',
    'status',
    'hook',
    'cta',
    'script',
    'recording_instructions',
    'editing_instructions',
    'material_available',
    'material_pending',
    'copy_instagram',
    'copy_facebook',
    'copy_tiktok',
    'published_links',
    'notes',
    'import_key',
    'created_by',
])]
class Content extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_RECORDED = 'recorded';

    public const STATUS_EDITED = 'edited';

    public const STATUS_PUBLISHED = 'published';

    /** @var array<string, string> */
    public const STATUSES = [
        self::STATUS_PENDING => 'Pendiente',
        self::STATUS_RECORDED => 'Grabado',
        self::STATUS_EDITED => 'Editado',
        self::STATUS_PUBLISHED => 'Publicado',
    ];

    /** @var array<string, string> */
    public const STATUS_BADGES = [
        self::STATUS_PENDING => 'pending',
        self::STATUS_RECORDED => 'recorded',
        self::STATUS_EDITED => 'edited',
        self::STATUS_PUBLISHED => 'published',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'planned_date' => 'date',
            'published_links' => 'array',
        ];
    }

    /**
     * @return BelongsTo<ContentSeries, $this>
     */
    public function series(): BelongsTo
    {
        return $this->belongsTo(ContentSeries::class, 'content_series_id');
    }

    /** El registro de publicación en redes de este contenido (mismo motor de publicación). */
    public function publication(): HasOne
    {
        return $this->hasOne(Publication::class);
    }

    /**
     * @return HasMany<ContentTask, $this>
     */
    public function tasks(): HasMany
    {
        return $this->hasMany(ContentTask::class)->orderBy('sort_order')->orderBy('id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? ucfirst((string) $this->status);
    }

    public function statusBadge(): string
    {
        return self::STATUS_BADGES[$this->status] ?? 'pending';
    }

    /**
     * @return array<string, string>
     */
    public function publishedLinks(): array
    {
        $links = is_array($this->published_links) ? $this->published_links : [];

        return collect(['instagram', 'facebook', 'tiktok', 'other'])
            ->mapWithKeys(fn (string $network): array => [$network => trim((string) ($links[$network] ?? ''))])
            ->filter(fn (string $url): bool => $url !== '')
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    public function toSummaryArray(): array
    {
        $tasks = $this->relationLoaded('tasks') ? $this->tasks : $this->tasks()->get();

        return [
            'id' => $this->id,
            'code' => $this->code,
            'title' => $this->title,
            'series' => $this->series ? [
                'id' => $this->series->id,
                'name' => $this->series->name,
                'slug' => $this->series->slug,
            ] : null,
            'planned_date' => $this->planned_date?->format('Y-m-d'),
            'status' => $this->status,
            'status_label' => $this->statusLabel(),
            'hook' => $this->hook,
            'tasks_total' => $tasks->count(),
            'tasks_done' => $tasks->where('is_done', true)->count(),
            'pending_tasks' => $tasks->where('is_done', false)->count(),
            'published_links' => $this->publishedLinks(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function toDetailArray(): array
    {
        $tasks = $this->relationLoaded('tasks') ? $this->tasks : $this->tasks()->get();

        return [
            ...$this->toSummaryArray(),
            'cta' => $this->cta,
            'script' => $this->script,
            'recording_instructions' => $this->recording_instructions,
            'editing_instructions' => $this->editing_instructions,
            'material_available' => $this->material_available,
            'material_pending' => $this->material_pending,
            'copy_instagram' => $this->copy_instagram,
            'copy_facebook' => $this->copy_facebook,
            'copy_tiktok' => $this->copy_tiktok,
            'published_links' => $this->publishedLinks(),
            'notes' => $this->notes,
            'publication' => app(ContentPublication::class)->summary($this),
            'tasks' => $tasks->map(fn (ContentTask $task): array => [
                'id' => $task->id,
                'title' => $task->title,
                'is_done' => (bool) $task->is_done,
                'sort_order' => $task->sort_order,
            ])->values()->all(),
        ];
    }

    public static function normalizeStatus(string $status): ?string
    {
        $key = mb_strtolower(trim($status));
        $aliases = [
            'pendiente' => self::STATUS_PENDING,
            'pending' => self::STATUS_PENDING,
            'grabado' => self::STATUS_RECORDED,
            'recorded' => self::STATUS_RECORDED,
            'editado' => self::STATUS_EDITED,
            'edited' => self::STATUS_EDITED,
            'publicado' => self::STATUS_PUBLISHED,
            'published' => self::STATUS_PUBLISHED,
        ];

        return $aliases[$key] ?? null;
    }
}

<?php

namespace App\Services;

use App\Models\Content;
use App\Models\ContentSeries;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

class ContentManager
{
    /** @var array<int, string> */
    public const DEFAULT_TASKS = [
        'Revisar guion y llamada a la acción',
        'Grabar material audiovisual pendiente',
        'Editar video vertical (1080 × 1920, 30 fps)',
        'Verificar privacidad y datos',
        'Publicar y registrar enlaces',
    ];

    public function resolveContent(?int $contentId, ?string $code): ?Content
    {
        $query = Content::query()->with(['series', 'tasks']);

        if ($contentId) {
            return $query->find($contentId);
        }

        $normalizedCode = mb_strtolower(trim((string) $code));

        if ($normalizedCode === '') {
            return null;
        }

        return $query->whereRaw('LOWER(code) = ?', [$normalizedCode])->first();
    }

    public function resolveSeriesFilter(?string $filter): ?ContentSeries
    {
        $value = trim((string) $filter);

        if ($value === '') {
            return null;
        }

        if (ctype_digit($value)) {
            return ContentSeries::query()->find((int) $value);
        }

        return ContentSeries::query()
            ->where('slug', Str::slug($value))
            ->orWhereRaw('LOWER(name) = ?', [mb_strtolower($value)])
            ->first();
    }

    public function resolveOrCreateSeries(?int $seriesId, ?string $seriesName): ?ContentSeries
    {
        if ($seriesId) {
            return ContentSeries::query()->find($seriesId);
        }

        $name = trim((string) $seriesName);

        if ($name === '') {
            return null;
        }

        return ContentSeries::query()->firstOrCreate(
            ['slug' => Str::slug($name)],
            ['name' => $name],
        );
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @param  array<int, string>|null  $taskTitles
     */
    public function createContent(array $attributes, ?array $taskTitles = null): Content
    {
        return DB::transaction(function () use ($attributes, $taskTitles): Content {
            $content = Content::query()->create($attributes + [
                'status' => Content::STATUS_PENDING,
                'published_links' => [],
            ]);

            $this->createTasks($content, $taskTitles ?? self::DEFAULT_TASKS);

            return $content->load(['series', 'tasks']);
        });
    }

    /**
     * @param  array<int, string>  $titles
     */
    public function createTasks(Content $content, array $titles): void
    {
        $order = (int) $content->tasks()->max('sort_order');
        $created = 0;

        foreach ($titles as $title) {
            $clean = trim((string) $title);

            if ($clean === '') {
                continue;
            }

            $content->tasks()->create([
                'title' => Str::limit($clean, 255, ''),
                'is_done' => false,
                'sort_order' => $order + (++$created),
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function updateContent(Content $content, array $attributes): Content
    {
        $content->fill($attributes)->save();

        return $content->fresh(['series', 'tasks']);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateTasks(Content $content, array $data): Content
    {
        return DB::transaction(function () use ($content, $data): Content {
            if (isset($data['task_id'])) {
                $task = $content->tasks()->whereKey($data['task_id'])->first();

                if (! $task) {
                    throw new InvalidArgumentException('La tarea indicada no pertenece a este contenido.');
                }

                $updates = [];

                if (array_key_exists('title', $data) && trim((string) $data['title']) !== '') {
                    $updates['title'] = Str::limit(trim((string) $data['title']), 255, '');
                }

                if (array_key_exists('is_done', $data)) {
                    $updates['is_done'] = (bool) $data['is_done'];
                }

                if ($updates === []) {
                    throw new InvalidArgumentException('Indica título o estado para la tarea.');
                }

                $task->update($updates);
            }

            if (! empty($data['new_tasks']) && is_array($data['new_tasks'])) {
                $this->createTasks($content, $data['new_tasks']);
            }

            if (! empty($data['remove_task_ids']) && is_array($data['remove_task_ids'])) {
                $content->tasks()->whereIn('id', array_map('intval', $data['remove_task_ids']))->delete();
            }

            return $content->fresh(['series', 'tasks']);
        });
    }

    /**
     * Sincroniza la checklist enviada desde el formulario web.
     *
     * @param  array<int|string, mixed>  $tasksInput
     * @param  array<int, mixed>  $newTasksInput
     * @param  array<int, mixed>  $removeIdsInput
     */
    public function syncTasksFromForm(Content $content, array $tasksInput, array $newTasksInput, array $removeIdsInput): void
    {
        DB::transaction(function () use ($content, $tasksInput, $newTasksInput, $removeIdsInput): void {
            if ($removeIdsInput !== []) {
                $content->tasks()->whereIn('id', array_map('intval', $removeIdsInput))->delete();
            }

            foreach ($tasksInput as $taskId => $taskData) {
                if (! is_array($taskData)) {
                    continue;
                }

                $task = $content->tasks()->whereKey((int) $taskId)->first();

                if (! $task) {
                    continue;
                }

                $title = trim((string) ($taskData['title'] ?? $task->title));

                $task->update([
                    'title' => $title !== '' ? Str::limit($title, 255, '') : $task->title,
                    'is_done' => (string) ($taskData['is_done'] ?? '0') === '1',
                ]);
            }

            $this->createTasks($content, $newTasksInput);
        });
    }
}

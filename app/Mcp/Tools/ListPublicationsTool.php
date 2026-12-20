<?php

namespace App\Mcp\Tools;

use App\Mcp\Tools\Concerns\FormatsPublications;
use App\Models\Publication;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('list-publications')]
#[Description('Lista las publicaciones del calendario con su estado, fecha y estado por canal. Solo lectura.')]
#[IsReadOnly]
class ListPublicationsTool extends Tool
{
    use FormatsPublications;

    public function schema(JsonSchema $schema): array
    {
        return [
            'status' => $schema->string()->enum(array_keys(Publication::STATUSES))->description('Filtra por estado editorial.'),
            'channel' => $schema->string()->enum(array_keys(Publication::CHANNELS))->description('Filtra por canal de publicación.'),
            'query' => $schema->string()->max(100)->description('Texto que debe contener el título.'),
            'limit' => $schema->integer()->min(1)->max(50)->description('Máximo de resultados (20 por defecto).'),
        ];
    }

    public function handle(Request $request): Response
    {
        $data = $request->validate([
            'status' => ['nullable', 'string', 'in:'.implode(',', array_keys(Publication::STATUSES))],
            'channel' => ['nullable', 'string', 'in:'.implode(',', array_keys(Publication::CHANNELS))],
            'query' => ['nullable', 'string', 'max:100'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $publications = Publication::query()->with('targets')
            ->when($data['status'] ?? null, fn ($query, $value) => $query->where('status', $value))
            ->when($data['channel'] ?? null, fn ($query, $value) => $query->whereHas('targets', fn ($targets) => $targets->where('channel', $value)))
            ->when($data['query'] ?? null, fn ($query, $value) => $query->where('title', 'like', '%'.$value.'%'))
            ->latest('updated_at')
            ->limit((int) ($data['limit'] ?? 20))
            ->get();

        return Response::json([
            'publications' => $publications->map(fn (Publication $publication): array => $this->publicationSummary($publication))->all(),
        ]);
    }
}

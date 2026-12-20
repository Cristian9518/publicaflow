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

#[Name('get-publication')]
#[Description('Devuelve todos los campos de una publicación, sus textos por red y el estado real de cada canal. Solo lectura.')]
#[IsReadOnly]
class GetPublicationTool extends Tool
{
    use FormatsPublications;

    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->min(1)->description('ID de la publicación.'),
            'slug' => $schema->string()->max(120)->description('Slug de la publicación, si no tienes el ID.'),
        ];
    }

    public function handle(Request $request): Response
    {
        $data = $request->validate([
            'id' => ['nullable', 'integer', 'min:1', 'required_without:slug'],
            'slug' => ['nullable', 'string', 'max:120', 'required_without:id'],
        ]);

        $publication = Publication::query()->with('targets')
            ->when($data['id'] ?? null, fn ($query, $id) => $query->whereKey($id))
            ->when(blank($data['id'] ?? null) && filled($data['slug'] ?? null), fn ($query) => $query->where('slug', $data['slug']))
            ->first();

        if (! $publication) {
            return Response::error('No existe esa publicación.');
        }

        return Response::json(['publication' => $this->publicationDetail($publication)]);
    }
}

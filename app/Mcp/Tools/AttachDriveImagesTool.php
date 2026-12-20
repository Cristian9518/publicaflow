<?php

namespace App\Mcp\Tools;

use App\Mcp\Tools\Concerns\ResolvesContent;
use App\Models\Publication;
use App\Services\ContentManager;
use App\Services\Drive\DriveFolder;
use App\Services\Publishing\ContentPublication;
use App\Services\Publishing\PublicationScheduler;
use App\Services\Publishing\SlideImage;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Storage;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use RuntimeException;

#[Name('attach-drive-images')]
#[Description('Arma el carrusel de un contenido con imágenes de Drive (ids de list-drive-images, en el orden en que deben verse, de 2 a 10). Reemplaza el carrusel anterior. No publica nada: muestra al titular las imágenes y los textos, y usa publish-content con instagram_carousel, facebook_carousel o threads_carousel solo cuando lo apruebe.')]
class AttachDriveImagesTool extends Tool
{
    use ResolvesContent;

    public function schema(JsonSchema $schema): array
    {
        return $this->contentIdentifierSchema($schema) + [
            'file_ids' => $schema->array()->items($schema->string()->max(120))->min(SlideImage::MIN)->max(SlideImage::MAX)->required()->description('ids de las imágenes, en el orden del carrusel.'),
        ];
    }

    public function handle(Request $request, ContentManager $manager, ContentPublication $publication, DriveFolder $drive): Response
    {
        $data = $request->validate([
            'content_id' => ['nullable', 'integer', 'min:1'],
            'code' => ['nullable', 'string', 'max:40'],
            'file_ids' => ['required', 'array', 'min:'.SlideImage::MIN, 'max:'.SlideImage::MAX],
            'file_ids.*' => ['required', 'string', 'max:120', 'regex:/^[A-Za-z0-9_-]+$/', 'distinct'],
        ]);

        $content = $this->locateContent($data, $manager);

        if ($content instanceof Response) {
            return $content;
        }

        $current = $content->publication;

        if ($current && ! in_array($current->status, PublicationScheduler::SCHEDULABLE_STATUSES, true)) {
            return Response::error('Ese contenido ya está programado o publicado; no se cambia su carrusel.');
        }

        foreach ($data['file_ids'] as $id) {
            if (Publication::query()->whereJsonContains('drive_slide_ids', $id)->where('content_id', '!=', $content->id)->exists()) {
                return Response::error('Una de esas imágenes ya está puesta en otro contenido.');
            }
        }

        try {
            $paths = $drive->downloadImages($data['file_ids']);
        } catch (RuntimeException $exception) {
            return Response::error($exception->getMessage());
        }

        $record = $publication->sync($content, null);
        Storage::disk('public')->delete($record->slides ?? []);
        $record->update(['slides' => $paths, 'drive_slide_ids' => $data['file_ids']]);

        return Response::json([
            'content' => ['id' => $content->id, 'code' => $content->code, 'title' => $content->title],
            'publication' => $publication->summary($content->fresh()),
            'message' => 'Carrusel listo con '.count($paths).' imágenes. Todavía no se ha publicado.',
        ]);
    }
}

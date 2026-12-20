<?php

namespace App\Mcp\Tools;

use App\Mcp\Tools\Concerns\ResolvesContent;
use App\Models\Publication;
use App\Services\ContentManager;
use App\Services\Drive\DriveFolder;
use App\Services\Publishing\ContentPublication;
use App\Services\Publishing\PublicationScheduler;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use RuntimeException;

#[Name('attach-drive-video')]
#[Description('Pone en un contenido el video de Drive indicado (id de list-drive-videos). No publica nada: después muestra al titular el nombre del video y los textos, y usa publish-content solo cuando lo apruebe.')]
class AttachDriveVideoTool extends Tool
{
    use ResolvesContent;

    public function schema(JsonSchema $schema): array
    {
        return $this->contentIdentifierSchema($schema) + [
            'file_id' => $schema->string()->max(120)->required()->description('id del video, tomado de list-drive-videos.'),
        ];
    }

    public function handle(Request $request, ContentManager $manager, ContentPublication $publication, DriveFolder $drive): Response
    {
        $data = $request->validate([
            'content_id' => ['nullable', 'integer', 'min:1'],
            'code' => ['nullable', 'string', 'max:40'],
            'file_id' => ['required', 'string', 'max:120', 'regex:/^[A-Za-z0-9_-]+$/'],
        ]);

        $content = $this->locateContent($data, $manager);

        if ($content instanceof Response) {
            return $content;
        }

        $current = $content->publication;

        if ($current && ! in_array($current->status, PublicationScheduler::SCHEDULABLE_STATUSES, true)) {
            return Response::error('Ese contenido ya está programado o publicado; no se cambia su video.');
        }

        if (Publication::query()->where('drive_file_id', $data['file_id'])->where('content_id', '!=', $content->id)->exists()) {
            return Response::error('Ese video ya está puesto en otro contenido.');
        }

        try {
            $path = $drive->download($data['file_id']);
        } catch (RuntimeException $exception) {
            return Response::error($exception->getMessage());
        }

        $publication->sync($content, null)->update(['media_path' => $path, 'drive_file_id' => $data['file_id']]);

        return Response::json([
            'content' => ['id' => $content->id, 'code' => $content->code, 'title' => $content->title],
            'publication' => $publication->summary($content->fresh()),
            'message' => 'Video listo. Todavía no se ha publicado.',
        ]);
    }
}

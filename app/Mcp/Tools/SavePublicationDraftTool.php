<?php

namespace App\Mcp\Tools;

use App\Models\Publication;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;

#[Name('save-publication-draft')]
#[Description('Crea o actualiza una publicación como borrador ("draft") o lista para revisión ("ready"). Para actualizar envía id; solo cambia los campos enviados. Para compartir un enlace de tu sitio, envía page_url. No asigna canales ni fechas y no publica: para eso usa schedule-publication cuando el titular lo pida. No modifica publicaciones programadas o publicadas.')]
class SavePublicationDraftTool extends Tool
{
    private const EDITABLE_STATUSES = ['draft', 'ready'];

    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->min(1)->description('ID de la publicación a actualizar. Omítelo para crear una nueva.'),
            'slug' => $schema->string()->max(120)->description('Para crear: slug propuesto. Si falta se genera del título.'),
            'title' => $schema->string()->max(180)->description('Título. Obligatorio al crear.'),
            'category' => $schema->string()->enum(array_keys(Publication::CATEGORIES))->description('social_post (por defecto), site_post o content.'),
            'page_url' => $schema->string()->max(500)->description('URL HTTPS de una página existente del propio sitio para compartir en Facebook y Threads.'),
            'summary' => $schema->string()->max(600)->description('Resumen. Si falta al crear, se usa el texto o el título.'),
            'facebook_copy' => $schema->string()->max(2000)->description('Texto para Facebook (hasta 2000 caracteres).'),
            'instagram_copy' => $schema->string()->max(1800)->description('Texto para Instagram (hasta 1800 caracteres).'),
            'threads_copy' => $schema->string()->max(450)->description('Texto para Threads (hasta 450 caracteres).'),
            'youtube_title' => $schema->string()->max(100)->description('Título para YouTube (hasta 100 caracteres).'),
            'youtube_copy' => $schema->string()->max(4900)->description('Descripción para YouTube (hasta 4900 caracteres).'),
            'tiktok_copy' => $schema->string()->max(2200)->description('Texto para TikTok (hasta 2200 caracteres).'),
            'image_alt' => $schema->string()->max(255)->description('Texto alternativo de la imagen que subirá el titular.'),
            'status' => $schema->string()->enum(self::EDITABLE_STATUSES)->description('draft (por defecto) o ready (lista para revisión).'),
        ];
    }

    public function handle(Request $request): Response
    {
        $publication = $this->locate($request);

        if ($publication instanceof Response) {
            return $publication;
        }

        $rules = [
            'id' => ['nullable', 'integer', 'min:1'],
            'slug' => ['nullable', 'string', 'max:120'],
            'category' => ['nullable', Rule::in(array_keys(Publication::CATEGORIES))],
            'page_url' => ['nullable', 'url:https', 'max:500', function (string $attribute, mixed $value, callable $fail): void {
                if (! str_starts_with((string) $value, rtrim((string) config('content.site_url'), '/').'/')) {
                    $fail('page_url debe ser una página del propio sitio.');
                }
            }],
            'summary' => ['nullable', 'string', 'max:600'],
            'facebook_copy' => ['nullable', 'string', 'max:2000'],
            'instagram_copy' => ['nullable', 'string', 'max:1800'],
            'threads_copy' => ['nullable', 'string', 'max:450'],
            'youtube_title' => ['nullable', 'string', 'max:100'],
            'youtube_copy' => ['nullable', 'string', 'max:4900'],
            'tiktok_copy' => ['nullable', 'string', 'max:2200'],
            'image_alt' => ['nullable', 'string', 'max:255'],
            'status' => ['nullable', Rule::in(self::EDITABLE_STATUSES)],
        ];

        if ($publication) {
            $rules['title'] = ['sometimes', 'required', 'string', 'max:180'];
            $rules['category'] = ['sometimes', 'required', Rule::in(array_keys(Publication::CATEGORIES))];
        } else {
            $rules['title'] = ['required', 'string', 'max:180'];
        }

        $data = $request->validate($rules);

        $attributes = [];
        foreach ([
            'title', 'category', 'summary', 'page_url',
            'facebook_copy', 'instagram_copy', 'threads_copy',
            'youtube_title', 'youtube_copy', 'tiktok_copy', 'image_alt',
        ] as $field) {
            if (! array_key_exists($field, $data)) {
                continue;
            }

            $value = is_string($data[$field]) ? trim($data[$field]) : $data[$field];
            $attributes[$field] = in_array($field, ['title', 'category'], true) ? (string) $value : ($value === '' ? null : $value);
        }

        if (array_key_exists('status', $data) && filled($data['status'])) {
            $attributes['status'] = $data['status'];
        }

        if (! $publication) {
            $title = (string) $attributes['title'];
            $slug = Str::slug((string) (($data['slug'] ?? null) ?: $title));

            if ($slug === '' || Publication::query()->where('slug', $slug)->exists()) {
                return Response::error('Ya existe una publicación con ese slug o el slug no es válido. Usa get-publication para revisarla o propón otro slug.');
            }

            $pageUrl = $attributes['page_url'] ?? null;
            $summarySource = $attributes['summary']
                ?? $attributes['facebook_copy']
                ?? $attributes['instagram_copy']
                ?? $attributes['threads_copy']
                ?? $title;

            $publication = Publication::create([
                ...$attributes,
                'title' => $title,
                'slug' => $slug,
                'category' => filled($pageUrl) ? 'site_post' : ($attributes['category'] ?? 'social_post'),
                'summary' => Str::limit(trim((string) $summarySource), 590, '…'),
                'status' => $attributes['status'] ?? 'draft',
            ]);
        } else {
            if (array_key_exists('summary', $attributes) && $attributes['summary'] === null) {
                unset($attributes['summary']);
            }

            $publication->fill($attributes)->save();
        }

        return Response::json([
            'publication' => $publication->fresh()->only(['id', 'slug', 'title', 'category', 'page_url', 'status']),
            'message' => 'Guardado como '.$publication->status.'. No se asignaron canales ni fechas; el titular revisa y programa desde el administrador o pide usar schedule-publication.',
        ]);
    }

    private function locate(Request $request): Publication|Response|null
    {
        $id = $request->get('id');

        if (blank($id)) {
            return null;
        }

        $publication = Publication::query()->find($id);

        if (! $publication) {
            return Response::error('No existe esa publicación.');
        }

        if (! in_array($publication->status, self::EDITABLE_STATUSES, true)) {
            return Response::error('Esta publicación está en estado "'.$publication->statusLabel().'" y no se puede modificar desde aquí.');
        }

        return $publication;
    }
}

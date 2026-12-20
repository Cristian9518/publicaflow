<?php

namespace App\Mcp\Tools;

use App\Mcp\Tools\Concerns\ResolvesContent;
use App\Services\ContentManager;
use App\Services\Publishing\ContentPublication;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use RuntimeException;

#[Name('publish-content')]
#[Description('Publica un contenido del calendario (V01, WEB01…) en redes (Facebook, Instagram, Threads, YouTube o TikTok), ahora o a la hora indicada. Úsala solo cuando el titular lo pida expresamente en el chat. Con video: channels facebook_reel, instagram_reel, threads_video, youtube y tiktok; el MP4 se toma de Drive con attach-drive-video (comprueba has_video). Con carrusel de imágenes: channels instagram_carousel, facebook_carousel y threads_carousel; las imágenes se toman de Drive con attach-drive-images (comprueba carousel_images). Con un post ya publicado en el sitio: envía page_url y channels facebook y/o threads. Usa los copies del contenido (cámbialos antes con update-content-copies). Sin scheduled_local se publica ahora (menos de un minuto).')]
class PublishContentTool extends Tool
{
    use ResolvesContent;

    public function schema(JsonSchema $schema): array
    {
        return $this->contentIdentifierSchema($schema) + [
            'channels' => $schema->array()->items($schema->string()->enum([...ContentPublication::VIDEO_CHANNELS, ...ContentPublication::CAROUSEL_CHANNELS, ...ContentPublication::SITE_CHANNELS]))->required()->description('Redes: facebook_reel, instagram_reel, threads_video, youtube, tiktok (con video), instagram_carousel, facebook_carousel, threads_carousel (con carrusel) o facebook, threads (con page_url).'),
            'page_url' => $schema->string()->max(500)->description('Solo para facebook/threads: URL HTTPS de un post ya publicado en el sitio (de list-portfolio-publications).'),
            'scheduled_local' => $schema->string()->description('Opcional. Fecha y hora local YYYY-MM-DDTHH:mm (America/Bogota). Si se omite, se publica ahora.'),
        ];
    }

    public function handle(Request $request, ContentManager $manager, ContentPublication $publication): Response
    {
        $siteUrl = rtrim((string) config('content.site_url'), '/').'/';

        $data = $request->validate([
            'content_id' => ['nullable', 'integer', 'min:1'],
            'code' => ['nullable', 'string', 'max:40'],
            'channels' => ['required', 'array', 'min:1'],
            'channels.*' => ['string', 'in:'.implode(',', [...ContentPublication::VIDEO_CHANNELS, ...ContentPublication::CAROUSEL_CHANNELS, ...ContentPublication::SITE_CHANNELS])],
            'page_url' => ['nullable', 'url:https', 'max:500', fn (string $attribute, mixed $value, callable $fail) => str_starts_with((string) $value, $siteUrl) || $fail('page_url debe ser una página del propio sitio.')],
            'scheduled_local' => ['nullable', 'date_format:Y-m-d\TH:i'],
        ]);

        $content = $this->locateContent($data, $manager);

        if ($content instanceof Response) {
            return $content;
        }

        $timezone = config('content.timezone', 'America/Bogota');
        $at = filled($data['scheduled_local'] ?? null) ? CarbonImmutable::createFromFormat('Y-m-d\TH:i', $data['scheduled_local'], $timezone) : null;

        try {
            $when = $publication->queue($content, $data['channels'], $data['page_url'] ?? null, $at);
        } catch (RuntimeException $exception) {
            return Response::error($exception->getMessage());
        }

        return Response::json([
            'content' => ['id' => $content->id, 'code' => $content->code],
            'channels' => $data['channels'],
            'scheduled_at' => $when->toIso8601String(),
            'message' => $at
                ? 'Programado para la hora indicada. Puedes cancelarlo con cancel-publication-schedule (usa el publication_id de get-content).'
                : 'En cola para publicarse ahora (menos de un minuto). Confirma con get-content: cada red pasa a "published" con su enlace, o muestra el error. Los Reels pueden tardar unos minutos en procesarse.',
        ]);
    }
}

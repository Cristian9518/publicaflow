<?php

namespace App\Http\Controllers;

use App\Models\Publication;
use App\Services\Publishing\PublicationScheduler;
use App\Services\Publishing\ReelCover;
use App\Services\Publishing\SlideImage;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use RuntimeException;

/** Compositor de publicaciones en redes: video, carrusel o enlace de una página de tu sitio. */
class ComposerController extends Controller
{
    public const NETWORKS = [
        'facebook' => 'Facebook',
        'instagram' => 'Instagram',
        'threads' => 'Threads',
        'youtube' => 'YouTube',
        'tiktok' => 'TikTok',
    ];

    private const CHANNELS = [
        'video' => [
            'facebook' => 'facebook_reel',
            'instagram' => 'instagram_reel',
            'threads' => 'threads_video',
            'youtube' => 'youtube',
            'tiktok' => 'tiktok',
        ],
        'link' => [
            'facebook' => 'facebook',
            'threads' => 'threads',
        ],
        'carousel' => [
            'facebook' => 'facebook_carousel',
            'instagram' => 'instagram_carousel',
            'threads' => 'threads_carousel',
        ],
    ];

    public function create(Request $request): View
    {
        $timezone = config('content.timezone', 'America/Bogota');
        $date = $request->query('date');
        $day = is_string($date) && preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $date)
            ? CarbonImmutable::createFromFormat('!Y-m-d', $date, $timezone)
            : CarbonImmutable::now($timezone);

        return view('composer.form', [
            'publication' => new Publication(['status' => 'draft']),
            'defaultAt' => $day->setTime(10, 0)->format('Y-m-d\TH:i'),
        ]);
    }

    public function edit(Publication $publication): View
    {
        $publication->load('targets');
        $timezone = config('content.timezone', 'America/Bogota');

        return view('composer.form', [
            'publication' => $publication,
            'defaultAt' => ($publication->scheduled_at?->setTimezone($timezone) ?? CarbonImmutable::now($timezone)->addHour()->startOfHour())->format('Y-m-d\TH:i'),
        ]);
    }

    public function store(Request $request, PublicationScheduler $scheduler): RedirectResponse
    {
        return $this->save($request, $scheduler, null);
    }

    public function update(Request $request, Publication $publication, PublicationScheduler $scheduler): RedirectResponse
    {
        return $this->save($request, $scheduler, $publication);
    }

    private function save(Request $request, PublicationScheduler $scheduler, ?Publication $publication): RedirectResponse
    {
        $siteUrl = rtrim((string) config('content.site_url'), '/').'/';
        $timezone = config('content.timezone', 'America/Bogota');

        $data = $request->validate([
            'action' => ['required', Rule::in(['draft', 'publish_now', 'schedule'])],
            'content_type' => ['nullable', Rule::in(['video', 'reel', 'link', 'carousel'])],
            'format' => ['nullable', Rule::in(['video', 'reel', 'link', 'carousel'])],
            'networks' => ['required', 'array', 'min:1'],
            'networks.*' => ['string', Rule::in(array_keys(self::NETWORKS))],
            'text' => ['nullable', 'string', 'max:2000'],
            'text_facebook' => ['nullable', 'string', 'max:2000'],
            'text_instagram' => ['nullable', 'string', 'max:1800'],
            'text_threads' => ['nullable', 'string', 'max:450'],
            'youtube_title' => ['nullable', 'string', 'max:100'],
            'text_youtube' => ['nullable', 'string', 'max:4900'],
            'text_tiktok' => ['nullable', 'string', 'max:2200'],
            'media' => ['nullable', 'file', 'mimes:mp4', 'max:102400'],
            'cover' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:8000'],
            'slides' => ['nullable', 'array', 'max:'.SlideImage::MAX],
            'slides.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:8192'],
            'media_authorized' => [Rule::when($request->hasFile('media') || $request->hasFile('slides'), ['accepted'], ['nullable'])],
            'page_url' => ['nullable', 'url:https', 'max:500', fn (string $attribute, mixed $value, callable $fail) => str_starts_with((string) $value, $siteUrl) || $fail('El enlace debe ser una página del propio sitio.')],
            'schedule_local' => ['nullable', 'date_format:Y-m-d\TH:i', Rule::requiredIf($request->input('action') === 'schedule')],
        ], [
            'networks.required' => 'Elige al menos una red.',
            'media.mimes' => 'El video debe ser un MP4.',
            'cover.image' => 'La portada debe ser una imagen (JPG, PNG o WebP).',
            'cover.mimes' => 'La portada debe ser una imagen (JPG, PNG o WebP).',
            'cover.max' => 'La portada puede pesar hasta 8 MB.',
            'slides.max' => 'Un carrusel admite hasta '.SlideImage::MAX.' imágenes.',
            'slides.*.image' => 'Cada archivo del carrusel debe ser una imagen (JPG, PNG o WebP).',
            'slides.*.mimes' => 'Cada archivo del carrusel debe ser una imagen (JPG, PNG o WebP).',
            'slides.*.max' => 'Cada imagen puede pesar hasta 8 MB.',
            'media_authorized.accepted' => 'Confirma que tienes autorización para publicar este contenido.',
            'schedule_local.required' => 'Elige la fecha y hora para programar.',
        ]);

        $format = (string) ($data['content_type'] ?? $data['format'] ?? ($publication?->page_url ? 'link' : (count($publication?->slides ?? []) > 0 && blank($publication?->media_path) ? 'carousel' : 'video')));
        $format = $format === 'reel' ? 'video' : $format;
        $map = self::CHANNELS[$format];
        $unsupported = array_diff($data['networks'], array_keys($map));

        if ($unsupported !== []) {
            $reason = match ($format) {
                'video' => ' no admite video desde aquí: desmárcalo.',
                'carousel' => ' no admite carrusel desde aquí: desmárcalo.',
                default => ' no admite un post con enlace: desmárcalo.',
            };

            return back()->withInput()->withErrors(['networks' => implode(' y ', array_map(fn (string $network): string => self::NETWORKS[$network], $unsupported)).$reason]);
        }

        $uploadedSlides = array_values($request->file('slides') ?? []);

        if ($uploadedSlides !== [] && count($uploadedSlides) < SlideImage::MIN) {
            return back()->withInput()->withErrors(['slides' => 'Un carrusel necesita entre '.SlideImage::MIN.' y '.SlideImage::MAX.' imágenes: súbelas todas juntas.']);
        }

        if ($publication?->status === 'published') {
            return back()->with('error', 'Esta publicación ya salió y no se puede editar.');
        }

        if ($publication?->content_id && $publication->status === 'scheduled') {
            return back()->with('error', 'Esta publicación ya está programada. Su programación no se modificó.');
        }

        if ($format === 'link' && filled($publication?->page_url)) {
            // El enlace se valida de nuevo abajo con la URL configurada.
        }

        $uploadedMedia = $request->hasFile('media');
        $channels = array_values(array_map(fn (string $network): string => $map[$network], array_unique($data['networks'])));
        $text = trim((string) ($data['text'] ?? ''));
        $copy = fn (string $key): ?string => filled($data[$key] ?? null) ? trim($data[$key]) : ($text !== '' ? $text : null);

        $attributes = [
            'title' => Str::limit($text !== '' ? strtok($text, "\n") : ($data['youtube_title'] ?? 'Publicación del '.now($timezone)->format('d/m')), 80, '…'),
            'youtube_title' => filled($data['youtube_title'] ?? null) ? trim($data['youtube_title']) : null,
            'youtube_copy' => $copy('text_youtube'),
            'tiktok_copy' => $copy('text_tiktok'),
            'category' => 'social_post',
            'summary' => Str::limit($text !== '' ? $text : 'Publicación en redes', 590, '…'),
            'page_url' => $format === 'link' ? ($data['page_url'] ?? null) : null,
            'facebook_copy' => $copy('text_facebook'),
            'instagram_copy' => $copy('text_instagram'),
            'threads_copy' => filled($data['text_threads'] ?? null) ? trim($data['text_threads']) : ($text !== '' ? Str::limit($text, 440, '…') : null),
        ];

        if ($publication?->content_id) {
            unset($attributes['title'], $attributes['category'], $attributes['summary']);
        }

        if ($publication?->status === 'scheduled') {
            try {
                $scheduler->cancel($publication);
            } catch (RuntimeException $exception) {
                return back()->withInput()->with('error', $exception->getMessage());
            }
        }

        if (! $publication) {
            $publication = new Publication(['status' => 'draft', 'created_by' => $request->user()->id]);
            $publication->slug = 'publicacion-'.Str::lower(Str::random(8));
        }

        $publication->fill($attributes)->save();

        if ($publication->content_id) {
            $publication->content()->update([
                'copy_facebook' => $publication->facebook_copy,
                'copy_instagram' => $publication->instagram_copy,
            ]);
        }

        if ($uploadedMedia) {
            $publication->update(['media_path' => $request->file('media')->store('publications/media', 'public')]);
        }

        if ($format === 'video' && $request->hasFile('cover')) {
            $publication->update(['image_path' => ReelCover::store($request->file('cover'))]);
        }

        if ($uploadedSlides !== []) {
            $publication->update(['slides' => array_map(fn ($file): string => $file->store('publications/slides', 'public'), $uploadedSlides)]);
        }

        $this->syncTargets($publication, $channels);

        if ($data['action'] === 'draft') {
            return redirect()->route('composer.edit', $publication)->with('status', 'Guardado como borrador. No se publicó nada.');
        }

        $at = $data['action'] === 'schedule' ? CarbonImmutable::createFromFormat('Y-m-d\TH:i', $data['schedule_local'], $timezone) : null;

        try {
            $scheduler->schedule($publication->fresh(), $channels, $at);
        } catch (RuntimeException $exception) {
            return redirect()->route('composer.edit', $publication)->with('error', 'Se guardó como borrador, pero no se publicó: '.$exception->getMessage());
        }

        return redirect()->route('composer.edit', $publication)->with('status', $at
            ? 'Programado. El estado de cada red aparece aquí.'
            : 'En cola para publicarse ahora: en menos de un minuto verás el resultado en cada red.');
    }

    /** Los archivos subidos los retira después la limpieza de huérfanos. */
    public function destroy(Publication $publication): RedirectResponse
    {
        if ($publication->targets()->whereIn('status', ['published', 'publishing'])->exists()) {
            return redirect()->route('composer.edit', $publication)
                ->with('error', 'No se puede eliminar: ya salió o está saliendo en alguna red.');
        }

        $publication->delete();

        return redirect()->route('contents.index')->with('status', 'Publicación eliminada.');
    }

    /** @param list<string> $channels */
    private function syncTargets(Publication $publication, array $channels): void
    {
        $publication->targets()->whereNotIn('channel', $channels)->whereNotIn('status', ['published', 'publishing'])->delete();

        foreach ($channels as $channel) {
            $target = $publication->targets()->firstOrNew(['channel' => $channel]);

            if (! in_array($target->status, ['published', 'publishing'], true)) {
                $target->fill(['status' => 'pending', 'scheduled_at' => null])->save();
            }
        }
    }
}

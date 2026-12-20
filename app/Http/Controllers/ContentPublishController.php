<?php

namespace App\Http\Controllers;

use App\Models\Content;
use App\Services\Publishing\ContentPublication;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use RuntimeException;

/** «Publicar ahora» y «Programar» de un contenido del calendario. */
class ContentPublishController extends Controller
{
    public function __invoke(Request $request, Content $content, ContentPublication $publication): RedirectResponse
    {
        $siteUrl = rtrim((string) config('content.site_url'), '/').'/';

        $data = $request->validate([
            'action' => ['required', Rule::in(['publish_now', 'schedule'])],
            'publish_channels' => ['required', 'array', 'min:1'],
            'publish_channels.*' => ['string', Rule::in([...ContentPublication::VIDEO_CHANNELS, ...ContentPublication::SITE_CHANNELS])],
            'page_url' => ['nullable', 'url:https', 'max:500', fn (string $attribute, mixed $value, callable $fail) => str_starts_with((string) $value, $siteUrl) || $fail('El enlace debe ser una página del propio sitio.')],
            'media' => ['nullable', 'file', 'mimes:mp4', 'max:102400'],
            'media_authorized' => [Rule::when($request->hasFile('media'), ['accepted'], ['nullable'])],
            'schedule_local' => ['nullable', 'date_format:Y-m-d\TH:i', Rule::requiredIf($request->input('action') === 'schedule')],
        ], [
            'publish_channels.required' => 'Elige al menos una red donde publicar.',
            'media.mimes' => 'El video debe ser un MP4.',
            'media_authorized.accepted' => 'Confirma que tienes autorización para publicar este video.',
            'schedule_local.required' => 'Elige la fecha y hora para programar.',
        ]);

        $content->fill($request->only(['copy_instagram', 'copy_facebook', 'copy_tiktok']))->save();

        $timezone = config('content.timezone', 'America/Bogota');
        $at = $data['action'] === 'schedule' ? CarbonImmutable::createFromFormat('Y-m-d\TH:i', $data['schedule_local'], $timezone) : null;

        try {
            $publication->queue($content, $data['publish_channels'], $data['page_url'] ?? null, $at, $request->file('media'));
        } catch (RuntimeException $exception) {
            return $this->back($request, $content)->with('error', 'Se guardó, pero no se publicó: '.$exception->getMessage());
        }

        return $this->back($request, $content)->with('status', $at
            ? 'Programado para la fecha elegida. Lo verás en el estado de cada red.'
            : 'En cola para publicarse ahora: en menos de un minuto verás el resultado en cada red.');
    }

    private function back(Request $request, Content $content): RedirectResponse
    {
        return redirect()->to(route('contents.index', array_filter([
            'selected' => $content->id,
            'tab' => 'publicacion',
            'view' => $request->input('return_view'),
            'month' => $request->input('return_month'),
            'week' => $request->input('return_week'),
        ], fn ($value): bool => $value !== null && $value !== '')));
    }
}

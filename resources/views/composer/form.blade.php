@extends('layouts.app')

@php
    $isNew = ! $publication->exists;
    $tz = config('content.timezone');
    $channelLabels = \App\Models\Publication::CHANNELS;
    $selectedNetworks = old('networks', $publication->exists ? $publication->targets->pluck('channel')->map(fn ($channel) => \App\Models\Publication::providerFor($channel))->unique()->values()->all() : []);
    $format = old('content_type', $publication->exists ? $publication->format() : 'video');
    $format = $format === 'reel' ? 'video' : $format;
    $networkMeta = [
        'facebook' => ['label' => 'Facebook', 'video' => 'Reel en página', 'link' => 'Publicación con enlace', 'carousel' => 'Carrusel en página'],
        'instagram' => ['label' => 'Instagram', 'video' => 'Reel profesional', 'link' => 'Solo con video', 'carousel' => 'Carrusel profesional'],
        'threads' => ['label' => 'Threads', 'video' => 'Video nativo', 'link' => 'Hilo con enlace', 'carousel' => 'Carrusel nativo'],
        'youtube' => ['label' => 'YouTube', 'video' => 'Short o video', 'link' => 'Solo con video', 'carousel' => 'Solo con video'],
        'tiktok' => ['label' => 'TikTok', 'video' => 'Video vertical', 'link' => 'Solo con video', 'carousel' => 'Solo con video'],
    ];
    $commonText = $publication->exists ? ($publication->facebook_copy ?: ($publication->instagram_copy ?: $publication->threads_copy)) : '';
    $texts = [
        'text' => old('text', $commonText),
        'text_facebook' => old('text_facebook', $publication->facebook_copy && $publication->facebook_copy !== $commonText ? $publication->facebook_copy : ''),
        'text_instagram' => old('text_instagram', $publication->instagram_copy && $publication->instagram_copy !== $commonText ? $publication->instagram_copy : ''),
        'text_threads' => old('text_threads', $publication->threads_copy && $publication->threads_copy !== $commonText ? $publication->threads_copy : ''),
        'text_youtube' => old('text_youtube', $publication->youtube_copy && $publication->youtube_copy !== $commonText ? $publication->youtube_copy : ''),
        'text_tiktok' => old('text_tiktok', $publication->tiktok_copy && $publication->tiktok_copy !== $commonText ? $publication->tiktok_copy : ''),
    ];
    $hasOverrides = filled($texts['text_facebook']) || filled($texts['text_instagram']) || filled($texts['text_threads']) || filled($texts['text_youtube']) || filled($texts['text_tiktok']);
    $siteUrl = rtrim((string) config('content.site_url'), '/');
    $siteHost = parse_url($siteUrl, PHP_URL_HOST) ?: 'tu-sitio.example';
    $scheduleValue = old('schedule_local', $defaultAt);
    $scheduleParts = explode('T', (string) $scheduleValue);
    $scheduleDate = $scheduleParts[0] ?? '';
    $scheduleTime = $scheduleParts[1] ?? '';
    $isScheduled = $publication->status === 'scheduled';
    $isPublished = $publication->status === 'published';
    $hasSent = $publication->exists && $publication->targets->whereIn('status', ['published', 'publishing'])->isNotEmpty();
@endphp

@section('title', $isNew ? 'Nueva publicación' : 'Publicación')
@section('breadcrumb', 'Contenido / Publicar')

@section('content')
    <div class="page-heading page-heading--workspace">
        <div>
            <h1>{{ $isNew ? 'Nueva publicación' : 'Editar publicación' }}</h1>
        </div>
        <a class="button button--secondary" href="{{ route('contents.index') }}"><x-icon name="arrow-left" /> Volver al calendario</a>
    </div>

    <form method="post" enctype="multipart/form-data" action="{{ $isNew ? route('composer.store') : route('composer.update', $publication) }}" data-composer data-site-host="{{ $siteHost }}" data-format="{{ $format }}" novalidate>
        @csrf
        @unless($isNew) @method('PUT') @endunless
        <button type="submit" name="action" value="{{ $isScheduled ? 'schedule' : 'draft' }}" class="visually-hidden" tabindex="-1" aria-hidden="true">Guardar</button>

        <div class="composer-layout">
            <div class="composer-main">
                <section class="card composer-section" aria-labelledby="c-networks">
                    <div class="section-heading section-heading--compact">
                        <div>
                            <h2 id="c-networks">¿Qué vas a publicar y dónde?</h2>
                        </div>
                    </div>

                    <fieldset class="format-picker">
                        <legend>Tipo de publicación</legend>
                        <label class="format-option">
                            <input type="radio" name="content_type" value="video" @checked($format === 'video')>
                            <span class="format-option__icon" aria-hidden="true">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3.5" y="5" width="17" height="14" rx="3"/><path d="m10 9 5 3-5 3z"/></svg>
                            </span>
                            <span class="format-option__body">
                                <strong>Video y formatos cortos</strong>
                                <small>Facebook Reel, Instagram Reel, Threads video, YouTube Short o TikTok.</small>
                                <span class="format-option__chips">
                                    <span>Reels</span><span>Threads video</span><span>Shorts</span><span>TikTok</span>
                                </span>
                            </span>
                        </label>
                        <label class="format-option">
                            <input type="radio" name="content_type" value="carousel" @checked($format === 'carousel')>
                            <span class="format-option__icon" aria-hidden="true">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="6" y="6" width="12" height="12" rx="2"/><path d="M3.5 9v6M20.5 9v6"/><circle cx="10" cy="10.5" r="1"/><path d="m7.5 15 2.5-2.5 1.8 1.7 1.6-1.5L16 15"/></svg>
                            </span>
                            <span class="format-option__body">
                                <strong>Carrusel de imágenes</strong>
                                <small>De 2 a 10 imágenes en Facebook, Instagram o Threads.</small>
                                <span class="format-option__chips">
                                    <span>Facebook</span><span>Instagram</span><span>Threads</span>
                                </span>
                            </span>
                        </label>
                        <label class="format-option">
                            <input type="radio" name="content_type" value="link" @checked($format === 'link')>
                            <span class="format-option__icon" aria-hidden="true">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M10 13a5 5 0 0 0 7.5.5l2-2a5 5 0 0 0-7-7l-1 1"/><path d="M14 11a5 5 0 0 0-7.5-.5l-2 2a5 5 0 0 0 7 7l1-1"/></svg>
                            </span>
                            <span class="format-option__body">
                                <strong>Publicación con enlace</strong>
                                <small>Comparte una página publicada en tu sitio con texto propio.</small>
                                <span class="format-option__chips">
                                    <span>Facebook</span><span>Threads</span><span>Enlace</span>
                                </span>
                            </span>
                        </label>
                    </fieldset>

                    <div class="network-picker" role="group" aria-label="Canales de publicación">
                        @foreach($networkMeta as $key => $meta)
                            <label class="network-toggle network-toggle--{{ $key }}" data-network-toggle data-hint-video="{{ $meta['video'] }}" data-hint-link="{{ $meta['link'] }}" data-hint-carousel="{{ $meta['carousel'] }}">
                                <input type="checkbox" name="networks[]" value="{{ $key }}" data-network @checked(in_array($key, $selectedNetworks, true))>
                                <span class="network-toggle__icon"><x-social-icon :network="$key" /></span>
                                <span class="network-toggle__body">
                                    <span class="network-toggle__label">{{ $meta['label'] }}</span>
                                    <small class="network-toggle__hint" data-network-hint>{{ $format === 'link' ? $meta['link'] : ($format === 'carousel' ? $meta['carousel'] : $meta['video']) }}</small>
                                </span>
                                <span class="network-toggle__mark" aria-hidden="true">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><path d="m5 12 4 4L19 6"/></svg>
                                </span>
                            </label>
                        @endforeach
                    </div>
                    @error('networks')<p class="field-error">{{ $message }}</p>@enderror
                </section>

                <section class="card composer-section" data-text-section aria-labelledby="c-text">
                    <div class="section-heading section-heading--compact">
                        <div>
                            <h2 id="c-text">Copy para las redes sociales</h2>
                        </div>
                    </div>
                    <div class="field">
                        <label class="visually-hidden" for="c-text-main">Copy para las redes sociales</label>
                        <textarea id="c-text-main" name="text" rows="6" maxlength="2000" data-text="common" data-emoji-field placeholder="Escribe el copy…">{{ $texts['text'] }}</textarea>
                        <p class="field-hint" data-counters>Threads admite 450 caracteres; Instagram, 1.800; Facebook, 2.000; TikTok, 2.200.</p>
                        @error('text')<p class="field-error">{{ $message }}</p>@enderror
                    </div>
                    <button type="button" class="button button--ghost button--small override-toggle" data-override-toggle aria-expanded="{{ $hasOverrides ? 'true' : 'false' }}" aria-controls="c-overrides"><x-icon name="pencil" /> Personalizar por red</button>
                    <div id="c-overrides" class="composer-overrides" @if(! $hasOverrides) hidden @endif>
                        @foreach(['facebook' => 2000, 'instagram' => 1800, 'threads' => 450, 'youtube' => 4900, 'tiktok' => 2200] as $key => $max)
                            <div class="field override-field" data-override-for="{{ $key }}">
                                <label for="c-text-{{ $key }}">{{ $networkMeta[$key]['label'] }} <span>(opcional, hasta {{ number_format($max, 0, ',', '.') }})</span></label>
                                <textarea id="c-text-{{ $key }}" name="text_{{ $key }}" rows="3" maxlength="{{ $max }}" data-text="{{ $key }}" data-emoji-field>{{ $texts['text_'.$key] }}</textarea>
                                @error('text_'.$key)<p class="field-error">{{ $message }}</p>@enderror
                            </div>
                        @endforeach
                    </div>
                </section>

                <section class="card composer-section composer-section--conditional" data-youtube-fields hidden aria-labelledby="c-youtube">
                    <div class="section-heading section-heading--compact">
                        <div>
                            <h2 id="c-youtube">Título en YouTube</h2>
                        </div>
                    </div>
                    <div class="field">
                        <label for="c-youtube-title">Título en YouTube (hasta 100 caracteres)</label>
                        <input id="c-youtube-title" name="youtube_title" type="text" maxlength="100" value="{{ old('youtube_title', $publication->youtube_title) }}">
                        @error('youtube_title')<p class="field-error">{{ $message }}</p>@enderror
                    </div>
                </section>

                <section class="card composer-section" data-format-panel="video" aria-labelledby="c-video" @if($format !== 'video') hidden @endif>
                    <div class="section-heading section-heading--compact">
                        <div>
                            <h2 id="c-video">Video y portada</h2>
                        </div>
                    </div>
                    <div class="format-tips" aria-label="Recomendaciones de video">
                        <span>MP4 hasta 100 MB</span>
                        <span>9:16 para Reels, Threads y TikTok</span>
                        <span>YouTube admite horizontal o Shorts</span>
                    </div>
                    <div class="field">
                        <label for="c-media">Video MP4</label>
                        @php($existingMediaUrl = $publication->media_path ? asset('storage/'.$publication->media_path) : '')
                        <input id="c-media" name="media" type="file" accept="video/mp4" data-media data-existing-media="{{ $existingMediaUrl }}" data-existing-name="{{ $publication->media_path ? basename($publication->media_path) : '' }}">
                        @if($publication->media_path)<p class="field-hint">Video actual: {{ basename($publication->media_path) }}. Sube otro solo si quieres reemplazarlo.</p>@endif
                        @error('media')<p class="field-error">{{ $message }}</p>@enderror
                    </div>
                    @if($existingMediaUrl)
                        <video class="composer-video-preview" controls preload="metadata" src="{{ $existingMediaUrl }}"></video>
                    @endif
                    @php($existingCoverUrl = $publication->image_path ? asset('storage/'.$publication->image_path) : '')
                    <div class="field">
                        <label for="c-cover">Foto de portada <span>(opcional, JPG, PNG o WebP hasta 8 MB)</span></label>
                        <input id="c-cover" name="cover" type="file" accept="image/jpeg,image/png,image/webp" data-cover data-existing-cover="{{ $existingCoverUrl }}" data-existing-name="{{ $publication->image_path ? basename($publication->image_path) : '' }}">
                        <p class="field-hint">Idealmente vertical 9:16. Se usa en Facebook, Instagram y TikTok.</p>
                        @error('cover')<p class="field-error">{{ $message }}</p>@enderror
                    </div>
                    <label class="checkbox-row checkbox-row--panel"><input type="checkbox" name="media_authorized" value="1" @checked(old('media_authorized'))> <span>Confirmo que tengo autorización para publicar este video.</span></label>
                    @error('media_authorized')<p class="field-error">{{ $message }}</p>@enderror
                </section>

                <section class="card composer-section" data-format-panel="carousel" aria-labelledby="c-slides" @if($format !== 'carousel') hidden @endif>
                    <div class="section-heading section-heading--compact">
                        <div>
                            <h2 id="c-slides">Imágenes del carrusel</h2>
                        </div>
                    </div>
                    <div class="format-tips" aria-label="Recomendaciones del carrusel">
                        <span>De 2 a 10 imágenes</span>
                        <span>JPG, PNG o WebP</span>
                        <span>Hasta 8 MB cada una</span>
                    </div>
                    <div class="field">
                        <label class="visually-hidden" for="c-slides-input">Imágenes del carrusel</label>
                        @php($existingSlideUrls = collect($publication->slides ?? [])->filter()->map(fn ($path) => asset('storage/'.$path))->values()->all())
                        <input id="c-slides-input" name="slides[]" type="file" accept="image/jpeg,image/png,image/webp" multiple data-slides data-existing-slides="{{ count($existingSlideUrls) }}" data-existing-urls='@json($existingSlideUrls)'>
                        @if(count($existingSlideUrls) > 0)<p class="field-hint">Imágenes actuales: {{ count($existingSlideUrls) }}. Sube otras solo si quieres reemplazarlas todas.</p>@endif
                        @error('slides')<p class="field-error">{{ $message }}</p>@enderror
                        @error('slides.*')<p class="field-error">{{ $message }}</p>@enderror
                    </div>
                    @if(count($existingSlideUrls) > 0)
                        <div class="slide-thumbnails" data-existing-slides-preview>
                            @foreach($existingSlideUrls as $index => $url)
                                <img src="{{ $url }}" alt="Imagen {{ $index + 1 }} del carrusel">
                            @endforeach
                        </div>
                    @endif
                    <label class="checkbox-row checkbox-row--panel"><input type="checkbox" name="media_authorized" value="1" @checked(old('media_authorized'))> <span>Confirmo que tengo autorización para publicar estas imágenes.</span></label>
                    @error('media_authorized')<p class="field-error">{{ $message }}</p>@enderror
                </section>

                <section class="card composer-section" data-format-panel="link" aria-labelledby="c-link" @if($format !== 'link') hidden @endif>
                    <div class="section-heading section-heading--compact">
                        <div>
                            <h2 id="c-link">Publicación con enlace</h2>
                        </div>
                    </div>
                    <div class="field">
                        <label for="c-page-url">Enlace del post en {{ $siteHost }}</label>
                        <input id="c-page-url" name="page_url" type="url" maxlength="500" placeholder="{{ $siteUrl }}/…" value="{{ old('page_url', $publication->page_url) }}" data-page-url>
                        <p class="field-hint">Solo se aceptan URLs del dominio configurado en <code>CONTENT_SITE_URL</code>.</p>
                        @error('page_url')<p class="field-error">{{ $message }}</p>@enderror
                    </div>
                </section>

                <section class="card composer-section" aria-labelledby="c-when">
                    <div class="section-heading section-heading--compact">
                        <div>
                            <h2 id="c-when">Programación</h2>
                        </div>
                    </div>
                    @if($isScheduled && $publication->scheduled_at)
                        <p class="field-hint">Programada para el {{ $publication->scheduled_at->setTimezone($tz)->format('d/m/Y H:i') }}. Cambia lo que necesites y pulsa «Guardar cambios», o cancélala.</p>
                    @endif
                    <div class="schedule-fields">
                        <div class="field">
                            <label for="c-schedule-date">Fecha</label>
                            <div class="input-with-icon">
                                <span class="input-icon" aria-hidden="true"><x-icon name="calendar" /></span>
                                <input id="c-schedule-date" type="date" value="{{ $scheduleDate }}" data-schedule-date>
                            </div>
                        </div>
                        <div class="field">
                            <label for="c-schedule-time">Hora ({{ $tz }})</label>
                            <div class="input-with-icon">
                                <span class="input-icon" aria-hidden="true"><x-icon name="clock" /></span>
                                <input id="c-schedule-time" type="time" value="{{ $scheduleTime }}" data-schedule-time>
                            </div>
                        </div>
                        <input id="c-schedule" name="schedule_local" type="hidden" value="{{ $scheduleValue }}" data-schedule-value>
                        @error('schedule_local')<p class="field-error schedule-fields__error">{{ $message }}</p>@enderror
                    </div>
                </section>

                @if($publication->exists && $publication->targets->isNotEmpty())
                    <section class="card composer-section" aria-labelledby="c-status">
                        <div class="section-heading section-heading--compact">
                            <div>
                                <h2 id="c-status">Estado por red</h2>
                            </div>
                        </div>
                        <ul class="publish-status publish-status--cards">
                            @foreach($publication->targets as $target)
                                <li>
                                    <span class="chip chip--{{ $target->status }}">{{ $channelLabels[$target->channel] ?? $target->channel }} · {{ $target->statusLabel() }}</span>
                                    @if($target->scheduled_at && in_array($target->status, ['scheduled', 'publishing'], true))<span class="secondary-cell">{{ $target->scheduled_at->setTimezone($tz)->format('d/m H:i') }}</span>@endif
                                    @if($target->external_url)<a class="text-link" href="{{ $target->external_url }}" target="_blank" rel="noopener noreferrer">Ver publicación</a>@endif
                                    @if($target->last_error)<span class="field-error">{{ \Illuminate\Support\Str::limit($target->last_error, 180) }}</span>@endif
                                    @if($target->status === 'failed')<button class="button button--secondary button--small" type="submit" formaction="{{ route('publications.retry', [$publication, $target->channel]) }}" formnovalidate><x-icon name="refresh" /> Reintentar ahora</button>@endif
                                </li>
                            @endforeach
                        </ul>
                    </section>
                @endif
            </div>

            <aside class="composer-side" aria-label="Vista previa y alcance">
                <div class="card composer-preview" data-preview>
                    <div class="composer-preview__head">
                        <div class="panel-heading-with-icon">
                            <span class="panel-icon" aria-hidden="true"><x-icon name="eye" /></span>
                            <div>
                                <h2>Vista previa</h2>
                            </div>
                        </div>
                        <div class="composer-preview__tabs" role="tablist" aria-label="Red de la vista previa"></div>
                    </div>
                    <article class="composer-card" data-social-preview>
                        <header><span class="composer-card__avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr(auth()->user()->name, 0, 1)) }}</span><div><strong>{{ auth()->user()->name }}</strong><small data-preview-network>Facebook · Público</small></div></header>
                        <p class="composer-card__text" data-preview-text>Tu texto aparecerá aquí.</p>
                        <div class="composer-card__media" data-preview-media></div>
                    </article>
                    <p class="field-hint">Vista aproximada. La red publica la versión final con su diseño.</p>
                    <ul class="composer-warnings" data-warnings aria-live="polite"></ul>
                </div>

            </aside>
        </div>

        @unless($isPublished)
            <div class="form-actions form-actions--sticky composer-actions">
                <button class="button button--accent" type="submit" name="action" value="publish_now" data-confirm="¿Publicar ahora en las redes marcadas? Saldrá en menos de un minuto."><x-icon name="send" /> Publicar ahora</button>
                <button class="button button--secondary" type="submit" name="action" value="schedule"><x-icon name="calendar" /> {{ $isScheduled ? 'Guardar cambios' : 'Programar' }}</button>
                @if($isScheduled)
                    <button class="button button--secondary" type="submit" form="composer-cancel" data-confirm="¿Cancelar la programación? No se publicará.">Cancelar programación</button>
                @else
                    <button class="button button--ghost" type="submit" name="action" value="draft"><x-icon name="bookmark" /> Guardar borrador</button>
                @endif
                @if($publication->exists && ! $hasSent)
                    <button class="button button--danger" type="submit" form="delete-publication">Eliminar</button>
                @endif
            </div>
        @endunless
    </form>

    @unless($isNew)
        <form id="composer-cancel" method="post" action="{{ route('composer.cancel', $publication) }}">@csrf @method('PUT')</form>
        <form id="delete-publication" method="post" action="{{ route('composer.destroy', $publication) }}" data-confirm="¿Eliminar esta publicación del panel? No se puede deshacer.">@csrf @method('DELETE')</form>
    @endunless
@endsection

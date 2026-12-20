@php
    $tz = config('content.timezone');
    $videoChannels = ['facebook_reel', 'instagram_reel', 'threads_video', 'youtube', 'tiktok'];
    $carouselChannels = ['facebook_carousel', 'instagram_carousel', 'threads_carousel'];
@endphp
<div class="agenda-grid">
    @foreach([
        ['id' => 'agenda-heading', 'title' => 'Próximas publicaciones', 'subtitle' => 'Programadas y en curso', 'items' => $agenda, 'empty' => 'No hay nada programado', 'help' => 'Lo que programes aparecerá aquí.'],
        ['id' => 'to-schedule-heading', 'title' => 'Por programar', 'subtitle' => 'Borradores y piezas en revisión', 'items' => $toSchedule, 'empty' => 'Todo está programado o publicado', 'help' => 'Los nuevos borradores aparecerán aquí.'],
    ] as $list)
        <section class="card queue" aria-labelledby="{{ $list['id'] }}">
            <header class="queue__head">
                <div>
                    <h2 id="{{ $list['id'] }}">{{ $list['title'] }}</h2>
                    <p>{{ $list['subtitle'] }}</p>
                </div>
                <span class="queue__count">{{ count($list['items']) }}</span>
            </header>
            @forelse($list['items'] as $publication)
                @php
                    $at = $publication->scheduled_at?->setTimezone($tz)->locale('es');
                    $isCarousel = count($publication->slides ?? []) > 0 || $publication->targets->contains(fn ($target) => in_array($target->channel, $carouselChannels, true));
                    $isVideo = ! $isCarousel && (filled($publication->media_path) || $publication->targets->contains(fn ($target) => in_array($target->channel, $videoChannels, true)));
                    $formatLabel = $publication->page_url ? 'Enlace' : ($isCarousel ? 'Carrusel' : ($isVideo ? 'Video / Short' : $publication->categoryLabel()));
                @endphp
                <a class="queue__item" href="{{ route('composer.edit', $publication) }}">
                    <span class="queue__date">@if($at)<strong>{{ $at->day }}</strong>{{ $at->isoFormat('MMM') }}@else<strong>—</strong>@endif</span>
                    <span class="queue__main">
                        <span class="queue__title">{{ $publication->title }}</span>
                        <span class="queue__when">{{ $at ? ucfirst($at->isoFormat('dddd · H:mm')) : $publication->statusLabel() }} · {{ $formatLabel }}</span>
                    </span>
                    <span class="queue__nets">
                        @forelse($publication->targets as $target)
                            <x-network :channel="$target->channel" :status="$target->statusLabel()" :class="'net--is-'.$target->status" />
                        @empty
                            <span class="queue__when">Sin redes</span>
                        @endforelse
                    </span>
                </a>
            @empty
                <p class="empty-state"><strong>{{ $list['empty'] }}</strong>{{ $list['help'] }}</p>
            @endforelse
        </section>
    @endforeach
</div>

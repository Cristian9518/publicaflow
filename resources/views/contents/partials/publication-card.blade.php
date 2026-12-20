@php
    $videoChannels = ['facebook_reel', 'instagram_reel', 'threads_video', 'youtube', 'tiktok'];
    $carouselChannels = ['facebook_carousel', 'instagram_carousel', 'threads_carousel'];
    $isLink = filled($publication->page_url);
    $isCarousel = ! $isLink && (count($publication->slides ?? []) > 0 || $publication->targets->contains(fn ($target) => in_array($target->channel, $carouselChannels, true)));
    $isVideo = ! $isLink && ! $isCarousel && (filled($publication->media_path) || $publication->targets->contains(fn ($target) => in_array($target->channel, $videoChannels, true)));
    $formatClass = $isLink ? 'link' : ($isCarousel ? 'carousel' : ($isVideo ? 'video' : 'social'));
    $formatLabel = $isLink ? 'Enlace' : ($isCarousel ? 'Carrusel' : ($isVideo ? 'Video / Reel / Short' : 'Publicación'));
@endphp
<a class="content-card content-card--publication content-card--format-{{ $formatClass }} content-card--{{ $publication->status }}" href="{{ route('composer.edit', $publication) }}" aria-label="Abrir publicación: {{ $publication->title }}">
    <span class="content-card__meta">
        <span class="content-card__time">{{ $publication->scheduled_at->setTimezone(config('content.timezone'))->format('H:i') }}</span>
        <span class="content-card__state">{{ $publication->statusLabel() }}</span>
    </span>
    <strong class="content-card__title">{{ $publication->title }}</strong>
    <span class="content-card__foot">
        <span class="content-card__kind">{{ $formatLabel }}</span>
        @if($publication->targets->isNotEmpty())
            <span class="content-card__nets">
                @foreach($publication->targets as $target)
                    <x-network :channel="$target->channel" :status="$target->statusLabel()" :class="'net--is-'.$target->status" />
                @endforeach
            </span>
        @endif
    </span>
</a>

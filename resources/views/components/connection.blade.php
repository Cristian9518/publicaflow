@props(['key', 'name', 'state' => 'draft', 'stateLabel'])

@php($hasActions = isset($actions) && trim((string) $actions) !== '')

<article class="connection connection--{{ $state }} {{ $hasActions ? '' : 'connection--no-actions' }}" aria-labelledby="{{ $key }}-heading">
    <details class="connection__panel">
        <summary class="connection__row">
            <span class="connection__icon connection__icon--{{ $key }}" aria-hidden="true">{{ $icon }}</span>
            <h3 id="{{ $key }}-heading">{{ $name }}</h3>
            <span class="status-pill status-pill--{{ $state }}"><span class="status-pill__dot" aria-hidden="true"></span>{{ $stateLabel }}</span>
            <span class="connection__chevron" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="m6 9 6 6 6-6"/></svg>
            </span>
            <span class="visually-hidden">Ver detalles de {{ $name }}</span>
        </summary>
        @if(trim($slot) !== '')
            <div class="connection__body">{{ $slot }}</div>
        @endif
    </details>
    @if($hasActions)
        <footer class="connection__footer">
            <div class="connection__actions">{{ $actions }}</div>
        </footer>
    @endif
</article>

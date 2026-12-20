@props(['network' => 'other'])

@php
    $badges = [
        'facebook' => ['label' => 'Fb', 'fill' => '#1877F2', 'ink' => '#FFFFFF'],
        'instagram' => ['label' => 'Ig', 'fill' => '#A33E82', 'ink' => '#FFFFFF'],
        'threads' => ['label' => 'Th', 'fill' => '#151F29', 'ink' => '#FFFFFF'],
        'youtube' => ['label' => 'Yt', 'fill' => '#B42318', 'ink' => '#FFFFFF'],
        'tiktok' => ['label' => 'Tk', 'fill' => '#151F29', 'ink' => '#FACC15'],
    ];
    $badge = $badges[$network] ?? null;
@endphp

@if($badge)
    <svg viewBox="0 0 24 24" role="img" aria-hidden="true">
        <rect width="24" height="24" rx="6.4" fill="{{ $badge['fill'] }}"/>
        <text x="12" y="15.4" text-anchor="middle" font-family="Geist, Arial, sans-serif" font-size="8.4" font-weight="700" fill="{{ $badge['ink'] }}">{{ $badge['label'] }}</text>
    </svg>
@else
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" role="img" aria-hidden="true"><circle cx="12" cy="12" r="8.5"/><path d="M3.5 12h17M12 3.5c2.4 2.4 3.6 5.2 3.6 8.5s-1.2 6.1-3.6 8.5c-2.4-2.4-3.6-5.2-3.6-8.5s1.2-6.1 3.6-8.5z"/></svg>
@endif

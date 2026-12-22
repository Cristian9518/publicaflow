@extends('layouts.app')

@section('title', 'Contenido')
@section('breadcrumb', 'Contenido')

@section('content')
    @php
        $scheduledCount = $publicationStatusCounts['scheduled'] ?? 0;
        $publishedCount = $publicationStatusCounts['published'] ?? 0;
        $draftCount = ($publicationStatusCounts['draft'] ?? 0) + ($publicationStatusCounts['ready'] ?? 0) + ($publicationStatusCounts['approved'] ?? 0);
        $publicationLabel = $publicationTotal === 1 ? 'publicación' : 'publicaciones';
        $scheduledLabel = $scheduledCount === 1 ? 'programada' : 'programadas';
        $publishedLabel = $publishedCount === 1 ? 'publicada' : 'publicadas';
        $draftLabel = $draftCount === 1 ? 'borrador' : 'borradores';
    @endphp

    <div class="page-heading page-heading--workspace">
        <div>
            <h1>Contenido</h1>
            <p>Lo que ya salió y lo que viene.</p>
            <div class="heading-snapshot" aria-label="Resumen de publicaciones">
                <span class="snapshot-item"><strong>{{ $publicationTotal }}</strong> {{ $publicationLabel }}</span>
                <span class="snapshot-item snapshot-item--recorded"><strong>{{ $scheduledCount }}</strong> {{ $scheduledLabel }}</span>
                <span class="snapshot-item snapshot-item--published"><strong>{{ $publishedCount }}</strong> {{ $publishedLabel }}</span>
                <a class="snapshot-item snapshot-item--pending" href="#to-schedule-heading"><strong>{{ $draftCount }}</strong> {{ $draftLabel }} · ver</a>
                <span class="snapshot-item"><strong>{{ $failedTargets }}</strong> con error</span>
            </div>
        </div>
    </div>

    <section class="card content-calendar-card" aria-labelledby="calendar-heading">
        <div class="content-calendar-toolbar">
            <div class="calendar-nav">
                <a class="icon-button" href="{{ $prevUrl }}" aria-label="Período anterior">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="m15 18-6-6 6-6"/></svg>
                </a>
                <h2 class="calendar-period" id="calendar-heading">{{ $view === 'week' ? $weekLabel : $monthLabel }}</h2>
                <a class="icon-button" href="{{ $nextUrl }}" aria-label="Período siguiente">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg>
                </a>
                <a class="button button--secondary button--small" href="{{ $todayUrl }}"><x-icon name="calendar" /> Hoy</a>
            </div>
            <div class="segmented" role="group" aria-label="Vista del calendario">
                <a href="{{ $monthViewUrl }}" @if($view === 'month') aria-current="page" @endif>Mes</a>
                <a href="{{ $weekViewUrl }}" @if($view === 'week') aria-current="page" @endif>Semana</a>
                <a href="{{ $agendaViewUrl }}" @if($view === 'agenda') aria-current="page" @endif>Agenda</a>
            </div>
        </div>

        @php($base = \Illuminate\Support\Arr::except($calendarParams, ['network', 'state']))
        <div class="calendar-filters">
            <nav class="network-filter" aria-label="Filtrar por red">
                <span class="filter-label">Red</span>
                <a href="{{ route('contents.index', array_filter([...$base, 'state' => $state])) }}" class="network-filter__all" @if($network === '') aria-current="true" @endif>Todas</a>
                @foreach($networks as $key => $label)
                    <a href="{{ route('contents.index', array_filter([...$base, 'state' => $state, 'network' => $network === $key ? null : $key])) }}" class="net net--{{ $key }}" title="{{ $label }}" @if($network === $key) aria-current="true" @endif><x-social-icon :network="$key" /><span class="visually-hidden">{{ $label }}</span></a>
                @endforeach
            </nav>
            <div class="segmented" role="group" aria-label="Filtrar por estado">
                <a href="{{ route('contents.index', array_filter([...$base, 'network' => $network])) }}" @if($state === '') aria-current="page" @endif>Todo</a>
                @foreach($states as $key => $label)
                    <a href="{{ route('contents.index', array_filter([...$base, 'network' => $network, 'state' => $key])) }}" @if($state === $key) aria-current="page" @endif>{{ $label }}</a>
                @endforeach
            </div>
            <form class="calendar-search" method="get" action="{{ route('contents.index') }}">
                @foreach(\Illuminate\Support\Arr::except($calendarParams, ['q', 'series', 'status']) as $name => $value)
                    <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                @endforeach
                <label class="visually-hidden" for="content-q">Buscar</label>
                <input id="content-q" name="q" type="search" value="{{ $search }}" maxlength="100" placeholder="Buscar publicación">
            </form>
        </div>

        <div class="calendar-legend" aria-label="Tipos de publicación en el calendario">
            <span class="legend-item legend-item--video"><span class="legend-dot" aria-hidden="true"></span>Publicación con video o formatos cortos</span>
            <span class="legend-item legend-item--link"><span class="legend-dot" aria-hidden="true"></span>Publicación con enlace</span>
            <span class="legend-item legend-item--plan"><span class="legend-dot" aria-hidden="true"></span>Publicación general</span>
        </div>

        @if($view === 'month')
            <div class="calendar-month-scroll" tabindex="0" role="region" aria-label="Calendario mensual de contenido">
                <div class="calendar-grid calendar-grid--month" role="grid" aria-label="Calendario mensual de contenido">
                    @foreach($weekdays as $weekday)
                        <div class="calendar-weekday" role="columnheader">{{ $weekday }}</div>
                    @endforeach
                    @foreach($weeks as $week)
                        @foreach($week as $day)
                            <div class="calendar-day {{ $day['inPeriod'] ? '' : 'calendar-day--outside' }} {{ $day['isToday'] ? 'calendar-day--today' : '' }}" role="gridcell" @if($day['isToday']) aria-current="date" @endif>
                                <div class="calendar-day__head">
                                    <span class="calendar-day__number">{{ $day['date']->day }}</span>
                                    <span class="calendar-day__name">{{ $weekdays[$day['date']->dayOfWeekIso - 1] }}</span>
                                    @if($day['isToday'])<span class="calendar-today-label">Hoy</span>@endif
                                    <a class="calendar-day__add" href="{{ route('composer.create', ['date' => $day['date']->toDateString()]) }}" aria-label="Nueva publicación el {{ $day['date']->day }}" title="Nueva publicación este día">+</a>
                                </div>
                                @foreach($day['contents'] as $publication)
                                    @include('contents.partials.publication-card', ['publication' => $publication])
                                @endforeach
                            </div>
                        @endforeach
                    @endforeach
                </div>
            </div>
        @elseif($view === 'week')
            <div class="calendar-week-scroll" tabindex="0" role="region" aria-label="Calendario semanal de contenido">
                <div class="calendar-grid calendar-grid--week">
                    @foreach($weekDays as $index => $day)
                        <div class="calendar-day calendar-week-column {{ $day['isToday'] ? 'calendar-day--today' : '' }}" @if($day['isToday']) aria-current="date" @endif>
                            <div class="calendar-day__head">
                                <span class="calendar-week-column__name">{{ $weekdays[$index] }}</span>
                                <span class="calendar-day__number">{{ $day['date']->day }}</span>
                                @if($day['isToday'])<span class="calendar-today-label">Hoy</span>@endif
                                <a class="calendar-day__add" href="{{ route('composer.create', ['date' => $day['date']->toDateString()]) }}" aria-label="Nueva publicación el {{ $day['date']->day }}" title="Nueva publicación este día">+</a>
                            </div>
                            @forelse($day['contents'] as $publication)
                                @include('contents.partials.publication-card', ['publication' => $publication])
                            @empty
                                <span class="calendar-empty" aria-hidden="true">Sin piezas</span>
                            @endforelse
                        </div>
                    @endforeach
                </div>
            </div>
        @else
            <div class="agenda" role="list" aria-label="Agenda de contenido">
                @forelse($agendaDays as $day)
                    @php($weekdayName = $weekdays[$day['date']->dayOfWeekIso - 1])
                    <section class="agenda-day {{ $day['isToday'] ? 'agenda-day--today' : '' }}" role="listitem">
                        <header class="agenda-day__head">
                            <div class="agenda-day__date">
                                <span class="agenda-day__weekday">{{ $weekdayName }}</span>
                                <strong>{{ $day['date']->day }}</strong>
                                <span class="agenda-day__month">{{ $monthNames[$day['date']->month - 1] }}</span>
                            </div>
                            @if($day['isToday'])<span class="agenda-today-label">Hoy</span>@endif
                        </header>
                        <div class="agenda-day__items">
                            @foreach($day['contents'] as $publication)
                                @include('contents.partials.publication-card', ['publication' => $publication])
                            @endforeach
                        </div>
                    </section>
                @empty
                    <div class="empty-state">
                        <strong>Sin publicaciones en este período</strong>
                        Prueba con otro mes o limpia los filtros.
                    </div>
                @endforelse
            </div>
        @endif
    </section>

    @include('calendar.partials.agenda')
@endsection

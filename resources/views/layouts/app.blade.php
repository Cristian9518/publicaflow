<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="color-scheme" content="light">
    <meta name="theme-color" content="#151f29">
    <link rel="icon" type="image/svg+xml" href="{{ asset('brand/publicaflow-mark.svg') }}">
    <title>@yield('title', 'Panel') · {{ config('app.name') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body>
<a class="skip-link" href="#main-content">Saltar al contenido</a>
<div class="app-shell">
    <aside class="sidebar" id="app-sidebar" aria-label="Navegación principal">
        <div class="sidebar__header">
            <a class="brand-lockup" href="{{ route('contents.index') }}" aria-label="PublicaFlow, inicio">
                <img class="brand-logo" src="{{ asset('brand/publicaflow-mark.svg') }}" alt="" width="38" height="38">
                <span class="brand-name"><strong>PublicaFlow</strong><span>Gestor de contenidos</span></span>
            </a>
            <button type="button" class="icon-button sidebar__close" data-nav-close aria-label="Cerrar navegación">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18"/></svg>
            </button>
        </div>

        @php
            $navGroups = [
                'Espacio de trabajo' => [
                    ['contents.index', ['contents.*'], 'Contenido', '<rect x="3.5" y="5" width="17" height="15" rx="2"/><path d="M7.5 3v4M16.5 3v4M4 9.5h16M8 13h3M8 16.5h5"/>'],
                    ['settings.edit', ['settings.*', 'integrations.*'], 'Configuración', '<path d="M4 7h9M17 7h3M4 17h3M11 17h9"/><circle cx="15" cy="7" r="2"/><circle cx="9" cy="17" r="2"/>'],
                ],
            ];
        @endphp
        <div class="sidebar__scroll">
            @foreach($navGroups as $groupLabel => $links)
                <p class="nav-label">{{ $groupLabel }}</p>
                <nav class="side-nav" aria-label="{{ $groupLabel }}">
                    @foreach($links as [$routeName, $pattern, $label, $icon])
                        <a href="{{ route($routeName) }}" @if(request()->routeIs(...(array) $pattern)) aria-current="page" @endif>
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">{!! $icon !!}</svg>
                            <span>{{ $label }}</span>
                        </a>
                    @endforeach
                </nav>
            @endforeach

            <div class="sidebar-library" aria-label="Tipos de contenido disponibles">
                <p class="nav-label">Formatos de trabajo</p>
                <div class="sidebar-library__grid">
                    <span>Contenido</span>
                    <span>Publicaciones</span>
                    <span>Carrusel</span>
                    <span>Enlaces</span>
                    <span>Video</span>
                    <span>Reels</span>
                    <span>Shorts</span>
                </div>
            </div>
        </div>
        <div class="sidebar-bottom">
            <div class="sidebar-user">
                <a class="sidebar-user__profile" href="{{ route('settings.edit') }}" aria-label="Configuración de {{ auth()->user()->name }}">
                    <span class="sidebar-user__avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr(auth()->user()->name, 0, 1)) }}</span>
                    <span class="sidebar-user__meta">
                        <span class="sidebar-user__name">{{ auth()->user()->name }}</span>
                        <span class="sidebar-user__sub">Configuración</span>
                    </span>
                </a>
                <form class="sidebar-user__logout" method="post" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" aria-label="Cerrar sesión" title="Cerrar sesión">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M10 5H6a2 2 0 0 0-2 2v10a2 2 0 0 0 2 2h4M14 8l4 4-4 4M18 12H9"/></svg>
                    </button>
                </form>
            </div>
        </div>
    </aside>
    <button type="button" class="nav-backdrop" data-nav-backdrop aria-label="Cerrar navegación" tabindex="-1"></button>

    <div class="main-column">
        <header class="topbar">
            <div class="topbar__left">
                <button type="button" class="icon-button nav-toggle" data-nav-toggle aria-controls="app-sidebar" aria-expanded="false" aria-label="Abrir navegación">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M4 7h16M4 12h16M4 17h16"/></svg>
                </button>
                <div class="topbar-title">@yield('breadcrumb', 'Espacio de trabajo')</div>
            </div>
            <div class="topbar-right">
                <a class="button button--accent button--small topbar-cta" href="{{ route('composer.create') }}">
                    <x-icon name="plus" /> Nueva publicación
                </a>
            </div>
        </header>
        <main class="page-content" id="main-content" tabindex="-1">
            @if(session('status'))
                <div class="flash" role="status">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m5 12 4 4L19 6"/></svg>
                    <span>{{ session('status') }}</span>
                </div>
            @endif
            @if(session('error'))
                <div class="flash flash--error" role="alert">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7v5m0 4h.01"/></svg>
                    <span>{{ session('error') }}</span>
                </div>
            @endif
            @if($errors->any())
                <div class="flash flash--error" role="alert" tabindex="-1" aria-labelledby="form-errors-heading">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7v5m0 4h.01"/></svg>
                    <div><strong id="form-errors-heading">Revisa estos datos</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
                </div>
            @endif
            @yield('content')
        </main>
    </div>
</div>
</body>
</html>

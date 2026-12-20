<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="color-scheme" content="light">
    <meta name="theme-color" content="#151f29">
    <link rel="icon" type="image/svg+xml" href="{{ asset('brand/publicaflow-mark.svg') }}">
    <title>@yield('title', 'Acceso') · {{ config('app.name') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body>
<main class="public-shell">
    <section class="public-card" aria-labelledby="public-heading">
        <a class="brand-lockup" href="{{ url('/') }}" aria-label="PublicaFlow, inicio">
            <img class="brand-logo" src="{{ asset('brand/publicaflow-mark.svg') }}" alt="" width="42" height="42">
            <span class="brand-name"><strong>PublicaFlow</strong><span>Gestor de contenidos</span></span>
        </a>
        @if(session('status'))
            <div class="flash" role="status"><span>{{ session('status') }}</span></div>
        @endif
        @if($errors->any())
            <div class="flash flash--error" role="alert"><div><strong>Revisa estos datos</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div></div>
        @endif
        @yield('content')
        <div class="public-brand-footer">
            <span>Hecho por <strong>Cristian Loaiza</strong></span>
            <a href="https://soycristianloaiza.com" target="_blank" rel="noopener noreferrer">soycristianloaiza.com <x-icon name="external" /></a>
        </div>
        <div class="public-formats" aria-label="Capacidades del módulo">
            <span>Contenido</span>
            <span>Carrusel</span>
            <span>Videos</span>
            <span>Reels</span>
            <span>Shorts</span>
            <span>Enlaces</span>
        </div>
    </section>
</main>
</body>
</html>

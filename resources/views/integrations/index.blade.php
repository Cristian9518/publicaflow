@extends('layouts.app')

@section('title', 'Configuración · Integraciones')
@section('breadcrumb', 'Configuración / Integraciones')

@section('content')
    @php
        $timezone = config('content.timezone');
        $state = fn ($connection) => $connection?->status === 'active' ? 'sent' : ($connection ? 'failed' : 'draft');
        $label = fn ($connection) => $connection ? ($connection->status === 'active' ? 'Conectado' : 'Requiere reconexión') : 'Sin conectar';
        $connectedCount = collect([$facebook, $instagram, $threads, $youtube, $tiktok])->filter(fn ($connection) => $connection && $connection->status === 'active')->count();
    @endphp

    <div class="page-heading">
        <div>
            <h1>Configuración</h1>
            <p>Gestiona tu cuenta, las redes conectadas y el acceso MCP.</p>
        </div>
    </div>

    @include('settings._tabs')

    <div class="connections">
        <x-connection key="facebook" name="Facebook" :state="$state($facebook)" :state-label="$label($facebook)">
            <x-slot:icon><x-social-icon network="facebook" /></x-slot:icon>
            <x-slot:actions>
                @if($pendingPages === [] && $facebook)
                    <a class="button button--secondary button--small" href="{{ route('integrations.facebook.redirect') }}"><x-icon name="refresh" /> Reconectar</a>
                    <form method="post" action="{{ route('integrations.facebook.disconnect') }}" data-confirm="¿Eliminar de este panel el token de Facebook? Las publicaciones ya hechas no se borran.">
                        @csrf<button class="button button--ghost button--small" type="submit"><x-icon name="power" /> Desconectar</button>
                    </form>
                @elseif($pendingPages === [] && $facebookConfigured)
                    <a class="button button--small" href="{{ route('integrations.facebook.redirect') }}"><x-icon name="plug" /> Conectar</a>
                @endif
            </x-slot:actions>

            @if(! $facebookConfigured)
                <div class="requirements">
                    <p class="requirements__title">Configuración necesaria</p>
                    <p>Añade estas variables a tu <code>.env</code> privado:</p>
                    <div class="env-list"><code>FACEBOOK_APP_ID</code><code>FACEBOOK_APP_SECRET</code></div>
                    <div class="callback-row"><span>URL de retorno OAuth</span><code>{{ $redirectUri }}</code></div>
                    <p class="requirements__hint">Permisos: <code>pages_show_list</code>, <code>pages_manage_posts</code>, <code>pages_read_engagement</code>, <code>instagram_basic</code> y <code>instagram_content_publish</code>.</p>
                </div>
            @endif

            @if($pendingPages !== [])
                <form class="form-stack page-picker" method="post" action="{{ route('integrations.facebook.select') }}">
                    @csrf
                    <fieldset class="field"><legend>Elige la página</legend>
                        @foreach($pendingPages as $page)
                            <label class="checkbox-row"><input type="radio" name="page_id" value="{{ $page['id'] }}" @checked($loop->first)> <span>{{ $page['name'] }}</span></label>
                        @endforeach
                    </fieldset>
                    <div class="form-actions"><button class="button button--small" type="submit"><x-icon name="check" /> Usar esta página</button></div>
                </form>
            @elseif($facebook)
                @if($facebook->last_error)<p class="field-error">{{ $facebook->last_error }}</p>@endif
                <details class="connection__details">
                    <summary>Detalles de la conexión</summary>
                    <dl>
                        <div><dt>Token</dt><dd>{{ $facebook->expires_at ? 'Vence el '.$facebook->expires_at->setTimezone($timezone)->format('d/m/Y') : 'Sin vencimiento declarado por Meta' }}</dd></div>
                        <div><dt>Permisos</dt><dd>Ver páginas y publicar</dd></div>
                    </dl>
                </details>
            @elseif($facebookConfigured)
                <div class="requirements requirements--soft">
                    <p>Pulsa <strong>Conectar</strong> para autorizar tu página.</p>
                </div>
            @endif
        </x-connection>

        <x-connection key="instagram" name="Instagram" :state="$state($instagram)" :state-label="$label($instagram)">
            <x-slot:icon><x-social-icon network="instagram" /></x-slot:icon>

            @if($instagram)
                @if($instagram->last_error)<p class="field-error">{{ $instagram->last_error }}</p>@endif
                <div class="requirements requirements--soft">
                    <p>Se autoriza desde Facebook.</p>
                </div>
            @else
                <div class="requirements requirements--soft">
                    <p>Se autoriza desde Facebook.</p>
                </div>
            @endif
        </x-connection>

        <x-connection key="threads" name="Threads" :state="$state($threads)" :state-label="$label($threads)">
            <x-slot:icon><x-social-icon network="threads" /></x-slot:icon>
            <x-slot:actions>
                @if($threadsConfigured && $threads)
                    <a class="button button--secondary button--small" href="{{ route('integrations.threads.redirect') }}"><x-icon name="refresh" /> Reconectar</a>
                    <form method="post" action="{{ route('integrations.threads.disconnect') }}" data-confirm="¿Eliminar de este panel el token de Threads? Las publicaciones ya hechas no se borran.">
                        @csrf<button class="button button--ghost button--small" type="submit"><x-icon name="power" /> Desconectar</button>
                    </form>
                @elseif($threadsConfigured)
                    <a class="button button--small" href="{{ route('integrations.threads.redirect') }}"><x-icon name="plug" /> Conectar</a>
                @endif
            </x-slot:actions>

            @if(! $threadsConfigured)
                <div class="requirements">
                    <p class="requirements__title">Configuración necesaria</p>
                    <p>Añade estas variables a tu <code>.env</code> privado:</p>
                    <div class="env-list"><code>THREADS_APP_ID</code><code>THREADS_APP_SECRET</code></div>
                    <div class="callback-row"><span>URL de retorno OAuth</span><code>{{ $threadsRedirectUri }}</code></div>
                    <p class="requirements__hint">Permisos: <code>threads_basic</code> y <code>threads_content_publish</code>.</p>
                </div>
            @elseif($threads)
                @if($threads->last_error)<p class="field-error">{{ $threads->last_error }}</p>@endif
                <details class="connection__details">
                    <summary>Detalles de la conexión</summary>
                    <dl>
                        <div><dt>Token</dt><dd>{{ $threads->expires_at ? 'Vence el '.$threads->expires_at->setTimezone($timezone)->format('d/m/Y').' y se renueva solo' : 'Sin vencimiento declarado' }}</dd></div>
                        <div><dt>Publica</dt><dd>Hilos con enlace y videos nativos (media_type=VIDEO)</dd></div>
                    </dl>
                </details>
            @else
                <div class="requirements requirements--soft">
                    <p>Pulsa <strong>Conectar</strong> para autorizar tu cuenta.</p>
                </div>
            @endif
        </x-connection>

        <x-connection key="youtube" name="YouTube" :state="$state($youtube)" :state-label="$label($youtube)">
            <x-slot:icon><x-social-icon network="youtube" /></x-slot:icon>
            <x-slot:actions>
                @if($youtubeConfigured && $youtube)
                    <a class="button button--secondary button--small" href="{{ route('integrations.youtube.redirect') }}"><x-icon name="refresh" /> Reconectar</a>
                    <form method="post" action="{{ route('integrations.youtube.disconnect') }}" data-confirm="¿Eliminar de este panel el permiso de YouTube? Los videos ya publicados no se borran.">
                        @csrf<button class="button button--ghost button--small" type="submit"><x-icon name="power" /> Desconectar</button>
                    </form>
                @elseif($youtubeConfigured)
                    <a class="button button--small" href="{{ route('integrations.youtube.redirect') }}"><x-icon name="plug" /> Conectar</a>
                @endif
            </x-slot:actions>

            @if(! $youtubeConfigured)
                <div class="requirements">
                    <p class="requirements__title">Configuración necesaria</p>
                    <p>Añade estas variables a tu <code>.env</code> privado:</p>
                    <div class="env-list"><code>GOOGLE_CLIENT_ID</code><code>GOOGLE_CLIENT_SECRET</code></div>
                    <div class="callback-row"><span>URL de retorno OAuth</span><code>{{ $youtubeRedirectUri }}</code></div>
                    <p class="requirements__hint">Permisos: <code>youtube.upload</code> y <code>youtube.readonly</code>.</p>
                </div>
            @elseif($youtube)
                @if($youtube->last_error)<p class="field-error">{{ $youtube->last_error }}</p>@endif
                <details class="connection__details">
                    <summary>Detalles de la conexión</summary>
                    <dl>
                        <div><dt>Visibilidad</dt><dd>Los videos se publican como públicos y «no es para niños»</dd></div>
                    </dl>
                </details>
            @else
                <div class="requirements requirements--soft">
                    <p>Pulsa <strong>Conectar</strong> para autorizar tu cuenta.</p>
                </div>
            @endif
        </x-connection>

        <x-connection key="tiktok" name="TikTok" :state="$state($tiktok)" :state-label="$label($tiktok)">
            <x-slot:icon><x-social-icon network="tiktok" /></x-slot:icon>
            <x-slot:actions>
                @if($zernioConfigured && $tiktok)
                    <a class="button button--secondary button--small" href="{{ route('integrations.tiktok.redirect') }}"><x-icon name="refresh" /> Reconectar</a>
                    <form method="post" action="{{ route('integrations.tiktok.disconnect') }}" data-confirm="¿Desconectar TikTok de este panel? La cuenta seguirá conectada en Zernio y los videos ya publicados no se borran.">
                        @csrf<button class="button button--ghost button--small" type="submit"><x-icon name="power" /> Desconectar</button>
                    </form>
                @elseif($zernioConfigured)
                    <a class="button button--small" href="{{ route('integrations.tiktok.redirect') }}"><x-icon name="plug" /> Conectar</a>
                @endif
            </x-slot:actions>

            @if(! $zernioConfigured)
                <div class="requirements">
                    <p class="requirements__title">Configuración necesaria</p>
                    <p>Añade estas variables a tu <code>.env</code> privado:</p>
                    <div class="env-list"><code>ZERNIO_API_KEY</code><code>ZERNIO_PROFILE_ID</code></div>
                    <p class="requirements__hint">Zernio gestiona la autorización con la API oficial de TikTok; no necesitas credenciales directas de TikTok.</p>
                </div>
            @elseif($tiktok)
                @if($tiktok->last_error)<p class="field-error">{{ $tiktok->last_error }}</p>@endif
                <details class="connection__details">
                    <summary>Detalles de la conexión</summary>
                    <dl>
                        <div><dt>Conexión</dt><dd>Zernio con la API oficial de TikTok</dd></div>
                        <div><dt>Privacidad</dt><dd>Video público al publicarse</dd></div>
                    </dl>
                </details>
            @else
                <div class="requirements requirements--soft">
                    <p>Pulsa <strong>Conectar</strong> para autorizar tu cuenta en Zernio.</p>
                </div>
            @endif
        </x-connection>
    </div>
@endsection

@extends('layouts.app')

@section('title', 'Configuración · MCP')
@section('breadcrumb', 'Configuración / MCP')

@section('content')
    <div class="page-heading">
        <div>
            <h1>Configuración</h1>
            <p>Gestiona tu cuenta, las redes conectadas y el acceso MCP.</p>
        </div>
        <span class="badge badge--{{ $enabled ? 'active' : 'draft' }}">MCP · {{ $enabled ? 'Token activo' : 'Sin token activo' }}</span>
    </div>

    @include('settings._tabs')

    <div class="mcp-layout">
        <div class="mcp-main">
            <section class="card form-stack" aria-labelledby="mcp-oauth-heading">
                <div class="section-heading section-heading--compact">
                    <div>
                        <h2 id="mcp-oauth-heading">ChatGPT y Claude</h2>
                        <p>Conector remoto con OAuth. Añade esta URL como servidor MCP y autoriza con tu cuenta.</p>
                    </div>
                </div>
                <div class="field">
                    <label for="mcp-oauth-url">URL para ChatGPT o Claude (OAuth)</label>
                    <input id="mcp-oauth-url" value="{{ $oauthUrl }}" readonly class="mono-input">
                </div>
                <div class="mcp-apps">
                    <h3>Aplicaciones conectadas</h3>
                    @forelse($oauthApps as $app)
                        <div class="feed-row">
                            <div>
                                <strong>{{ $app['name'] }}</strong>
                                <span class="secondary-cell">{{ $app['user'] }} · conectada el {{ $app['connected_at']->setTimezone($timezone)->format('d/m/Y') }} · último uso {{ $app['last_used_at']->setTimezone($timezone)->diffForHumans() }} · vence {{ $app['expires_at']->setTimezone($timezone)->format('d/m/Y') }}</span>
                            </div>
                            <form method="post" action="{{ route('settings.mcp.oauth.revoke', $app['client_id']) }}" data-confirm="¿Revocar el acceso de esta aplicación? Dejará de poder usar el gestor.">
                                @csrf @method('DELETE')
                                <button class="button button--danger button--small" type="submit">Revocar</button>
                            </form>
                        </div>
                    @empty
                        <p class="field-hint">Ninguna aplicación conectada.</p>
                    @endforelse
                </div>
            </section>

            <section class="card form-stack" aria-labelledby="mcp-token-heading">
                <div class="section-heading section-heading--compact">
                    <div>
                        <h2 id="mcp-token-heading">Token para clientes MCP</h2>
                        <p>Para Claude Desktop u otros clientes con encabezado Authorization: Bearer. El token se muestra una sola vez.</p>
                    </div>
                </div>
                @if(session('mcp_new_token'))
                    <div class="callout"><strong>Token nuevo: cópialo ahora</strong>Se muestra una sola vez. Guárdalo en un lugar privado y no lo subas a Git.</div>
                    <div class="field">
                        <label for="mcp-token">Token de acceso</label>
                        <input id="mcp-token" value="{{ session('mcp_new_token') }}" readonly autocomplete="off" spellcheck="false" class="mono-input">
                    </div>
                @endif
                <div class="field">
                    <label for="mcp-url">URL del servidor MCP con token</label>
                    <input id="mcp-url" value="{{ $url }}" readonly class="mono-input">
                </div>
                <div class="form-actions">
                    <form method="post" action="{{ route('settings.mcp.generate') }}" data-confirm="Generar un token revocará el token anterior. ¿Continuar?">
                        @csrf<button class="button button--accent" type="submit">{{ $enabled ? 'Generar nuevo token' : 'Generar token' }}</button>
                    </form>
                    @if($enabled)
                        <form method="post" action="{{ route('settings.mcp.revoke') }}" data-confirm="¿Revocar el token y desconectar los clientes MCP?">
                            @csrf @method('DELETE')<button class="button button--secondary" type="submit">Revocar token</button>
                        </form>
                    @endif
                </div>
                <div class="panel-divider"></div>
                <div class="integration-block">
                    <h3>Claude Desktop con mcp-remote</h3>
                    <p class="field-hint">Guarda el token en una variable privada y añade esta configuración a tu cliente MCP:</p>
                    <pre><code>{{ json_encode(['mcpServers' => ['gestor-contenidos' => ['command' => 'npx', 'args' => ['-y', 'mcp-remote', $url, '--header', 'Authorization: Bearer '. (session('mcp_new_token') ?: 'TU_TOKEN')]]]], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) }}</code></pre>
                    <p class="field-hint">No guardes el token en repositorios ni en archivos compartidos.</p>
                </div>
            </section>
        </div>

        <aside class="card mcp-tools-card" aria-labelledby="mcp-tools-heading">
            <div class="section-heading section-heading--compact">
                <div>
                    <h2 id="mcp-tools-heading">Herramientas disponibles</h2>
                    <p>Las publicaciones solo se programan cuando el titular lo pide.</p>
                </div>
            </div>
            <ul class="mcp-tool-list">
                @foreach($tools as $tool)
                    <li><code>{{ $tool['name'] }}</code><span>{{ $tool['description'] }}</span></li>
                @endforeach
            </ul>
        </aside>
    </div>
@endsection

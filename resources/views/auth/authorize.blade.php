@extends('layouts.public')

@section('title', 'Autorizar aplicación')

@section('content')
    <h1 id="public-heading">Autorizar {{ $client->name }}</h1>
    <p>Esta aplicación pide acceso al gestor de contenidos con la cuenta <strong>{{ $user->email }}</strong>.</p>

    @if(count($scopes) > 0)
        <ul class="helper-list" aria-label="Permisos solicitados">
            @foreach($scopes as $scope)
                <li><strong>{{ $scope->description ?? $scope->id }}</strong></li>
            @endforeach
        </ul>
    @endif

    <p class="field-hint">Podrá consultar el calendario, preparar borradores y programar publicaciones solo cuando lo pidas en el chat. Puedes revocar el acceso en cualquier momento desde Configuración → MCP.</p>

    <div class="form-actions">
        <form method="post" action="{{ route('passport.authorizations.approve') }}">
            @csrf
            <input type="hidden" name="state" value="">
            <input type="hidden" name="client_id" value="{{ $client->id }}">
            <input type="hidden" name="auth_token" value="{{ $authToken }}">
            <button class="button button--accent" type="submit">Autorizar</button>
        </form>
        <form method="post" action="{{ route('passport.authorizations.deny') }}">
            @csrf
            @method('DELETE')
            <input type="hidden" name="state" value="">
            <input type="hidden" name="client_id" value="{{ $client->id }}">
            <input type="hidden" name="auth_token" value="{{ $authToken }}">
            <button class="button button--ghost" type="submit">Cancelar</button>
        </form>
    </div>
    <div class="public-footnote">Solo se redirigirá a {{ request()->query('redirect_uri', $client->redirect_uris[0] ?? '') }} si autorizas.</div>
@endsection

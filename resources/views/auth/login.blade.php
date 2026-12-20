@extends('layouts.public')

@section('title', 'Iniciar sesión')

@section('content')
    <p class="eyebrow">Acceso privado</p>
    <h1 id="public-heading">Inicia sesión</h1>
    <p class="public-card__lead">Entra a tu panel para planificar, preparar y publicar contenido en tus redes.</p>
    <form class="form-stack" method="post" action="{{ route('login.store') }}" aria-labelledby="public-heading">
        @csrf
        <div class="field">
            <label for="email">Correo electrónico</label>
            <input id="email" name="email" type="email" value="{{ old('email') }}" autocomplete="username" autocapitalize="none" spellcheck="false" required autofocus aria-invalid="{{ $errors->has('email') ? 'true' : 'false' }}" @if($errors->has('email')) aria-describedby="email-error" @endif>
            @error('email')<p class="field-error" id="email-error">{{ $message }}</p>@enderror
        </div>
        <div class="field">
            <label for="password">Contraseña</label>
            <div class="password-input">
                <input id="password" name="password" type="password" autocomplete="current-password" required>
                <button type="button" class="password-toggle" data-password-toggle="password" aria-label="Mostrar contraseña" aria-pressed="false">
                    <span class="password-toggle__show" aria-hidden="true"><x-icon name="eye" /></span>
                    <span class="password-toggle__hide" aria-hidden="true" hidden><x-icon name="eye-off" /></span>
                </button>
            </div>
        </div>
        <div class="checkbox-row">
            <input id="remember" name="remember" type="checkbox" value="1">
            <label for="remember">Mantener sesión iniciada en este dispositivo</label>
        </div>
        <button class="button button--accent button--full" type="submit">Entrar al panel <x-icon name="arrow-right" /></button>
    </form>
@endsection

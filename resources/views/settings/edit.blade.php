@extends('layouts.app')

@section('title', 'Configuración · Cuenta')
@section('breadcrumb', 'Configuración / Cuenta')

@section('content')
    <div class="page-heading">
        <div>
            <h1>Configuración</h1>
            <p>Gestiona tu cuenta, las redes conectadas y el acceso MCP.</p>
        </div>
    </div>

    @include('settings._tabs')

    <div class="settings-grid">
        <form class="card form-stack" method="post" action="{{ route('settings.profile') }}" aria-labelledby="profile-heading">
            @csrf
            @method('PUT')
            <div class="section-heading section-heading--compact">
                <div>
                    <h2 id="profile-heading">Perfil</h2>
                </div>
                <span class="badge badge--active">Administrador</span>
            </div>
            <div class="settings-profile">
                <span class="settings-profile__avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr($user->name, 0, 1)) }}</span>
                <div>
                    <strong>{{ $user->name }}</strong>
                    <span>{{ $user->email }}</span>
                </div>
            </div>
            <div class="field">
                <label for="name">Nombre</label>
                <input id="name" name="name" type="text" value="{{ old('name', $user->name) }}" maxlength="120" required autocomplete="name" aria-invalid="{{ $errors->has('name') ? 'true' : 'false' }}" @if($errors->has('name')) aria-describedby="name-error" @endif>
                @error('name')<p class="field-error" id="name-error">{{ $message }}</p>@enderror
            </div>
            <div class="field">
                <label for="email">Correo electrónico</label>
                <input id="email" name="email" type="email" value="{{ old('email', $user->email) }}" maxlength="190" required autocomplete="email" autocapitalize="none" spellcheck="false" aria-invalid="{{ $errors->has('email') ? 'true' : 'false' }}" @if($errors->has('email')) aria-describedby="email-error" @endif>
                @error('email')<p class="field-error" id="email-error">{{ $message }}</p>@enderror
            </div>
            <div class="form-actions">
                <button class="button button--accent" type="submit"><x-icon name="check" /> Guardar perfil</button>
            </div>
        </form>

        <form class="card form-stack" method="post" action="{{ route('settings.password') }}" aria-labelledby="password-heading">
            @csrf
            @method('PUT')
            <div class="section-heading section-heading--compact">
                <div>
                    <h2 id="password-heading">Contraseña</h2>
                </div>
            </div>
            <div class="field">
                <label for="current_password">Contraseña actual</label>
                <div class="password-input">
                    <input id="current_password" name="current_password" type="password" required autocomplete="current-password" aria-invalid="{{ $errors->has('current_password') ? 'true' : 'false' }}" @if($errors->has('current_password')) aria-describedby="current-password-error" @endif>
                    <button type="button" class="password-toggle" data-password-toggle="current_password" aria-label="Mostrar contraseña" aria-pressed="false">
                        <span class="password-toggle__show" aria-hidden="true"><x-icon name="eye" /></span>
                        <span class="password-toggle__hide" aria-hidden="true" hidden><x-icon name="eye-off" /></span>
                    </button>
                </div>
                @error('current_password')<p class="field-error" id="current-password-error">{{ $message }}</p>@enderror
            </div>
            <div class="field">
                <label for="new_password">Nueva contraseña</label>
                <div class="password-input">
                    <input id="new_password" name="password" type="password" required minlength="8" autocomplete="new-password" aria-invalid="{{ $errors->has('password') ? 'true' : 'false' }}" @if($errors->has('password')) aria-describedby="password-error" @endif>
                    <button type="button" class="password-toggle" data-password-toggle="new_password" aria-label="Mostrar contraseña" aria-pressed="false">
                        <span class="password-toggle__show" aria-hidden="true"><x-icon name="eye" /></span>
                        <span class="password-toggle__hide" aria-hidden="true" hidden><x-icon name="eye-off" /></span>
                    </button>
                </div>
                @error('password')<p class="field-error" id="password-error">{{ $message }}</p>@enderror
            </div>
            <div class="field">
                <label for="new_password_confirmation">Confirmar contraseña</label>
                <div class="password-input">
                    <input id="new_password_confirmation" name="password_confirmation" type="password" required minlength="8" autocomplete="new-password">
                    <button type="button" class="password-toggle" data-password-toggle="new_password_confirmation" aria-label="Mostrar contraseña" aria-pressed="false">
                        <span class="password-toggle__show" aria-hidden="true"><x-icon name="eye" /></span>
                        <span class="password-toggle__hide" aria-hidden="true" hidden><x-icon name="eye-off" /></span>
                    </button>
                </div>
            </div>
            <p class="field-hint">Mínimo 8 caracteres.</p>
            <div class="form-actions">
                <button class="button button--secondary" type="submit"><x-icon name="power" /> Actualizar contraseña</button>
            </div>
        </form>
    </div>
@endsection

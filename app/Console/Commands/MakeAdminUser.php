<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;

class MakeAdminUser extends Command
{
    protected $signature = 'content:make-admin {--name=} {--email=} {--force}';

    protected $description = 'Crea una cuenta administrativa sin exponer contraseñas en argumentos.';

    public function handle(): int
    {
        $name = $this->option('name') ?: $this->ask('Nombre');
        $email = strtolower(trim((string) ($this->option('email') ?: $this->ask('Correo'))));

        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->error('Ingresa un correo válido.');

            return self::FAILURE;
        }

        $existing = User::where('email', $email)->first();

        if ($existing && ! $this->option('force')) {
            $this->error('La cuenta ya existe. Usa --force solo si quieres reemplazar su contraseña y dar acceso de administrador.');

            return self::FAILURE;
        }

        $password = $this->secret('Contraseña (mínimo 14 caracteres)');
        $confirmation = $this->secret('Confirma la contraseña');

        if (! is_string($password) || strlen($password) < 14 || $password !== $confirmation) {
            $this->error('Las contraseñas deben coincidir y tener al menos 14 caracteres.');

            return self::FAILURE;
        }

        $user = $existing ?? new User;
        $user->name = $name;
        $user->email = $email;
        $user->password = Hash::make($password);
        $user->is_admin = true;
        $user->email_verified_at = now();
        $user->save();

        $this->info('Cuenta administrativa guardada. No se muestra la contraseña.');

        return self::SUCCESS;
    }
}

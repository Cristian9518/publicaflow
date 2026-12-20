<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class SettingsTest extends TestCase
{
    use RefreshDatabase;

    private function admin(array $overrides = []): User
    {
        return User::factory()->create(['is_admin' => true, 'password' => 'actual-segura-1', ...$overrides]);
    }

    public function test_settings_requires_an_authenticated_admin(): void
    {
        $this->get(route('settings.edit'))->assertRedirect(route('login'));

        $operator = User::factory()->create(['is_admin' => false]);
        $this->actingAs($operator)->get(route('settings.edit'))->assertForbidden();
    }

    public function test_settings_page_shows_profile_and_password_without_the_old_control_note(): void
    {
        $admin = $this->admin(['name' => 'Cristian Loaiza', 'email' => 'cristian@example.test']);

        $this->actingAs($admin)->get(route('settings.edit'))
            ->assertOk()
            ->assertSee('Configuración')
            ->assertSee('Perfil')
            ->assertSee('Contraseña')
            ->assertSee('Cristian Loaiza')
            ->assertSee('cristian@example.test')
            ->assertSee('Guardar perfil')
            ->assertSee('Actualizar contraseña')
            ->assertSee('data-password-toggle="current_password"', false)
            ->assertSee('data-password-toggle="new_password"', false)
            ->assertSee('data-password-toggle="new_password_confirmation"', false);

        $this->actingAs($admin)->get(route('contents.index'))
            ->assertOk()
            ->assertDontSee('Publicación controlada')
            ->assertDontSee('Nada se publica hasta que lo pides')
            ->assertSee('Configuración')
            ->assertSee('Nueva publicación');
    }

    public function test_settings_sections_share_one_configuration_navigation(): void
    {
        $admin = $this->admin();

        foreach ([route('settings.edit'), route('integrations.index'), route('settings.mcp')] as $url) {
            $response = $this->actingAs($admin)->get($url)->assertOk();
            $response->assertSee('aria-label="Secciones de configuración"', false)
                ->assertSee('Cuenta')
                ->assertSee('Integraciones')
                ->assertSee('MCP')
                ->assertDontSee('aria-label="Cuenta"', false);
        }
    }

    public function test_admin_can_update_name_and_email(): void
    {
        $admin = $this->admin(['name' => 'Nombre anterior', 'email' => 'anterior@example.test']);

        $this->actingAs($admin)->put(route('settings.profile'), [
            'name' => 'Cristian Loaiza',
            'email' => 'Nuevo@Example.test',
        ])->assertRedirect()->assertSessionHas('status', 'Perfil actualizado.');

        $admin->refresh();
        $this->assertSame('Cristian Loaiza', $admin->name);
        $this->assertSame('nuevo@example.test', $admin->email);
        $this->assertTrue(Hash::check('actual-segura-1', $admin->password));
    }

    public function test_profile_rejects_an_email_used_by_another_account(): void
    {
        User::factory()->create(['email' => 'ocupado@example.test']);
        $admin = $this->admin(['email' => 'propio@example.test']);

        $this->actingAs($admin)->put(route('settings.profile'), [
            'name' => 'Cristian',
            'email' => 'ocupado@example.test',
        ])->assertSessionHasErrors('email');

        $this->assertSame('propio@example.test', $admin->fresh()->email);
    }

    public function test_password_update_requires_the_current_password_and_confirmation(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->put(route('settings.password'), [
            'current_password' => 'incorrecta',
            'password' => 'nueva-segura-123',
            'password_confirmation' => 'nueva-segura-123',
        ])->assertSessionHasErrors('current_password');
        $this->assertTrue(Hash::check('actual-segura-1', $admin->fresh()->password));

        $this->actingAs($admin)->put(route('settings.password'), [
            'current_password' => 'actual-segura-1',
            'password' => 'nueva-segura-123',
            'password_confirmation' => 'no-coincide-123',
        ])->assertSessionHasErrors('password');

        $this->actingAs($admin)->put(route('settings.password'), [
            'current_password' => 'actual-segura-1',
            'password' => 'nueva-segura-123',
            'password_confirmation' => 'nueva-segura-123',
        ])->assertRedirect()->assertSessionHas('status', 'Contraseña actualizada.');

        $this->assertTrue(Hash::check('nueva-segura-123', $admin->fresh()->password));
    }

    public function test_non_admin_login_is_rejected_without_revealing_account_access(): void
    {
        $operator = User::factory()->create(['is_admin' => false, 'password' => 'actual-segura-1']);

        $this->post(route('login.store'), [
            'email' => $operator->email,
            'password' => 'actual-segura-1',
        ])->assertSessionHasErrors(['email' => 'No pudimos verificar esas credenciales.']);

        $this->assertGuest();
    }

    public function test_login_page_shows_brand_site_and_password_toggle_without_account_setup_message(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertSee('PublicaFlow')
            ->assertSee('Cristian Loaiza')
            ->assertSee('Gestor de contenidos')
            ->assertSee('Hecho por')
            ->assertSee('https://soycristianloaiza.com', false)
            ->assertSee('soycristianloaiza.com')
            ->assertSee('data-password-toggle="password"', false)
            ->assertSee('Mostrar contraseña')
            ->assertSee('aria-label="Mostrar contraseña"', false)
            ->assertDontSee('content:make-admin')
            ->assertDontSee('No hay registro público');
    }
}

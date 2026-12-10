<?php

namespace Tests\Feature;

use App\Models\RegistroAuditoria;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class AccesoCuentaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        if (! Route::has('auth.login')) {
            Route::middleware('web')->group(base_path('routes/auth.php'));
        }
    }

    public function test_login_returns_effective_permissions_and_logout_ends_session(): void
    {
        $usuario = Usuario::factory()->create(['permisos' => ['pagos.gestionar']]);

        $respuesta = $this->postJson('/api/login', ['email' => $usuario->email, 'password' => 'password']);

        $respuesta->assertOk()->assertJsonPath('user.id', $usuario->id)
            ->assertJsonFragment(['capabilities' => ['payments.view', 'payments.manage']])
            ->assertJsonStructure(['csrf_token']);
        $this->assertAuthenticatedAs($usuario);
        $this->assertArrayNotHasKey('password', $respuesta->json('user'));

        $this->postJson('/api/logout')->assertOk()->assertJsonStructure(['csrf_token']);
        $this->assertGuest();
        $this->getJson('/api/me')->assertUnauthorized();
    }

    public function test_invalid_and_disabled_accounts_cannot_authenticate(): void
    {
        $usuario = Usuario::factory()->create(['activo' => false]);

        $this->postJson('/api/login', ['email' => $usuario->email, 'password' => 'password'])
            ->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->assertGuest();
    }

    public function test_login_attempts_are_rate_limited(): void
    {
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson('/api/login', ['email' => 'blocked@example.test', 'password' => 'wrong'])
                ->assertUnprocessable();
        }

        $this->postJson('/api/login', ['email' => 'blocked@example.test', 'password' => 'wrong'])
            ->assertTooManyRequests();
    }

    public function test_disabling_an_account_revokes_an_existing_session(): void
    {
        $usuario = Usuario::factory()->create();
        $this->actingAs($usuario);
        $usuario->update(['activo' => false]);

        $this->getJson('/api/me')->assertUnauthorized();
        $this->assertGuest();
    }

    public function test_resident_can_only_access_assigned_properties(): void
    {
        $residente = Usuario::factory()->create([
            'permisos' => ['comunidad.consultar', 'finanzas.consultar'],
            'ids_inmuebles' => [4, 7],
        ]);

        $this->assertTrue($residente->puedeAccederAlInmueble(4));
        $this->assertFalse($residente->puedeAccederAlInmueble(5));
        $this->assertFalse($residente->tienePermiso('finanzas.gestionar'));
        $this->actingAs($residente)->getJson('/api/users')->assertForbidden();

        $auxiliar = Usuario::factory()->create(['permisos' => ['comunidad.gestionar']]);
        $this->assertTrue($auxiliar->puedeAccederAlInmueble(5));
        $this->assertFalse($auxiliar->tienePermiso('finanzas.gestionar'));
    }

    public function test_administrator_invites_an_assistant_but_cannot_assign_elevated_roles(): void
    {
        $administrator = Usuario::factory()->administrator()->create();
        $payload = [
            'nombre' => 'Asistente de prueba',
            'email' => 'assistant@example.test',
            'rol' => 'assistant',
            'permisos' => ['comunidad.gestionar', 'pagos.gestionar'],
            'ids_inmuebles' => [],
        ];

        $this->actingAs($administrator)->postJson('/api/users', $payload)->assertCreated();
        $created = Usuario::query()->where('email', $payload['email'])->firstOrFail();
        $this->assertTrue($created->activacion_pendiente);

        $this->postJson('/api/users', [...$payload, 'email' => 'admin@example.test', 'rol' => 'admin'])->assertForbidden();
    }

    public function test_delegated_user_cannot_grant_permissions_beyond_their_own(): void
    {
        $auxiliar = Usuario::factory()->create(['permisos' => ['usuarios.gestionar', 'comunidad.consultar']]);

        $this->actingAs($auxiliar)->postJson('/api/users', [
            'nombre' => 'Otra cuenta',
            'email' => 'other@example.test',
            'permisos' => ['finanzas.gestionar'],
        ])->assertForbidden();
    }

    public function test_administrator_cannot_modify_superuser_and_self_access_changes_are_rejected(): void
    {
        $superusuario = Usuario::factory()->superuser()->create();
        $administrator = Usuario::factory()->administrator()->create();

        $this->actingAs($administrator)->putJson('/api/users/'.$superusuario->id, [
            'nombre' => 'Cambio no autorizado', 'email' => $superusuario->email,
        ])->assertForbidden();

        $this->putJson('/api/users/'.$administrator->id, [
            'nombre' => $administrator->nombre, 'email' => $administrator->email, 'rol' => 'superuser',
        ])->assertUnprocessable()->assertJsonValidationErrors('role');

        $this->actingAs($superusuario)->putJson('/api/users/'.$superusuario->id, [
            'nombre' => $superusuario->nombre, 'email' => $superusuario->email, 'activo' => false,
        ])->assertUnprocessable()->assertJsonValidationErrors('active');
    }

    public function test_account_management_cannot_replace_a_password(): void
    {
        $administrator = Usuario::factory()->administrator()->create();

        $this->actingAs($administrator)->putJson('/api/users/'.$administrator->id, [
            'nombre' => $administrator->nombre,
            'email' => $administrator->email,
            'password' => 'ClaveNuevaSegura123',
        ])->assertUnprocessable()->assertJsonValidationErrors('password');

        $administrator->refresh();
        $this->assertFalse(Hash::check('ClaveNuevaSegura123', $administrator->password));
        $this->assertTrue(Hash::check('password', $administrator->password));
        $this->assertSame('admin', $administrator->rol);
    }

    public function test_only_the_superuser_can_edit_general_settings_even_with_legacy_grants(): void
    {
        $ajustes = ['condominium_name' => 'Residencias Los Cedros', 'rif' => 'J-12345678-9', 'units_count' => 3];
        foreach (['admin', 'assistant', 'resident'] as $rol) {
            $cuentaBancaria = Usuario::factory()->create(['rol' => $rol, 'permisos' => ['configuracion.gestionar']]);
            $this->assertFalse($cuentaBancaria->tienePermiso('configuracion.gestionar'));
            $this->actingAs($cuentaBancaria)->putJson('/api/settings', $ajustes)->assertForbidden();
        }

        $superusuario = Usuario::factory()->superuser()->create();
        $this->actingAs($superusuario)->putJson('/api/settings', [...$ajustes, 'units_count' => 0])
            ->assertUnprocessable()->assertJsonValidationErrors('units_count');
        $this->putJson('/api/settings', $ajustes)->assertOk()->assertJsonPath('units_count', 3);
        $this->getJson('/api/workspace')->assertOk()->assertJsonPath('settings.condominium_name', $ajustes['condominium_name']);
        $this->get('/login')->assertOk()->assertSee($ajustes['condominium_name'])->assertDontSee($ajustes['rif']);
        $this->get('/acceso')->assertOk()->assertSee($ajustes['condominium_name']);
        $this->getJson('/api/users')->assertOk()->assertJsonPath('permissions', array_values(array_diff(array_keys(\App\Services\VocabularioApi::PERMISOS), ['settings.manage'])));
        $this->postJson('/api/users', ['nombre' => 'Auxiliar', 'email' => 'aux@example.test', 'permisos' => ['configuracion.gestionar']])
            ->assertUnprocessable()->assertJsonValidationErrors('permissions.0');
    }

    public function test_only_a_superuser_can_assign_the_superuser_role(): void
    {
        $superusuario = Usuario::factory()->superuser()->create();
        $admin = Usuario::factory()->administrator()->create();
        $auxiliar = Usuario::factory()->create(['permisos' => ['usuarios.gestionar']]);
        $invitation = ['nombre' => 'Cuenta principal', 'email' => 'principal@example.test', 'rol' => 'superuser'];
        foreach ([$admin, $auxiliar] as $responsable) {
            $this->actingAs($responsable)->postJson('/api/users', $invitation)->assertForbidden();
            $this->getJson('/api/users')->assertJsonMissing(['id' => $superusuario->id, 'rol' => 'superuser']);
            $this->postJson('/api/users/'.$superusuario->id.'/invite')->assertForbidden();
        }
        $this->actingAs($admin)->putJson('/api/users/'.$auxiliar->id, ['nombre' => $auxiliar->nombre, 'rol' => 'superuser'])->assertForbidden();
        $this->actingAs($superusuario)->postJson('/api/users', $invitation)->assertCreated()->assertJsonPath('user.activation_pending', true);
        $this->putJson('/api/users/'.$admin->id, ['nombre' => $admin->nombre, 'rol' => 'superuser'])
            ->assertOk()->assertJsonPath('user.role', 'superuser');
    }

    public function test_unknown_permissions_and_short_passwords_are_rejected(): void
    {
        $superusuario = Usuario::factory()->superuser()->create();

        $this->actingAs($superusuario)->postJson('/api/users', [
            'nombre' => 'Cuenta inválida',
            'email' => 'invalid@example.test',
            'password' => '123',
            'permisos' => ['anything.manage'],
        ])->assertUnprocessable()->assertJsonValidationErrors(['password', 'permissions.0']);
    }

    public function test_existing_account_with_null_scope_can_update_profile_without_changing_access(): void
    {
        $administrator = Usuario::factory()->administrator()->create(['permisos' => null, 'ids_inmuebles' => null]);
        $this->actingAs($administrator)->putJson('/api/users/'.$administrator->id, [
            'nombre' => 'Administradora actualizada', 'email' => $administrator->email,
        ])->assertOk();
        $this->assertSame('admin', $administrator->refresh()->rol);
        $audit = RegistroAuditoria::latest()->first();
        $this->assertSame('update', $audit->accion);
        $this->assertArrayNotHasKey('password', $audit->detalles);
    }
}

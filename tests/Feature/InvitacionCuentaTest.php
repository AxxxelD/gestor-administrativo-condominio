<?php

namespace Tests\Feature;

use App\Models\Inmueble;
use App\Models\ReportePago;
use App\Models\Usuario;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class InvitacionCuentaTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_existing_assistant_can_privately_change_their_own_password_without_email(): void
    {
        $auxiliar = Usuario::factory()->create();
        $other = Usuario::factory()->create();
        $oldLink = Password::createToken($auxiliar);
        $change = ['password' => 'Nueva clave personal', 'password_confirmation' => 'Nueva clave personal',
            'current_password' => 'incorrecta', 'usuario_id' => $other->id];
        $this->postJson('/api/access/change-password', $change)->assertUnauthorized();
        $this->actingAs($auxiliar)->postJson('/api/access/change-password', $change)->assertUnprocessable()->assertJsonValidationErrors('current_password');
        $this->postJson('/api/access/change-password', [...$change, 'current_password' => 'password'])->assertOk();
        $this->assertGuest();
        $this->assertFalse(Password::tokenExists($auxiliar, $oldLink));
        $this->postJson('/api/login', ['email' => $auxiliar->email, 'password' => 'password'])->assertUnprocessable();
        $this->postJson('/api/login', ['email' => $auxiliar->email, 'password' => $change['password']])->assertOk();
        $this->assertTrue(Hash::check('password', $other->refresh()->password));
    }

    public function test_resident_selects_email_and_only_mailbox_holder_can_activate_bound_account(): void
    {
        Notification::fake();
        config(['mail.default' => 'smtp']);
        $admin = Usuario::factory()->administrator()->create();
        $inmueble = Inmueble::factory()->create();
        $invite = $this->actingAs($admin)->postJson('/api/users', ['nombre' => 'Residente', 'rol' => 'resident', 'ids_inmuebles' => [$inmueble->id]])
            ->assertCreated()->assertJsonMissingPath('user.invitation_hash');
        $residente = Usuario::findOrFail($invite->json('user.id'));
        parse_str(parse_url($invite->json('invitation_url'), PHP_URL_FRAGMENT), $fragment);
        $this->assertNull($residente->email);
        $this->assertSame(hash('sha256', $fragment['invitacion']), $residente->huella_invitacion);
        $this->postJson('/api/logout');
        $claim = ['invitation' => $fragment['invitacion'], 'email' => 'vecina@example.test', 'rol' => 'admin', 'ids_inmuebles' => []];
        $this->postJson('/api/access/claim', $claim)->assertOk();
        $this->postJson('/api/access/claim', $claim)->assertUnprocessable();
        $residente->refresh();
        $this->assertTrue($residente->activacion_pendiente);
        $notification = Notification::sent($residente, ResetPassword::class)->sole();
        $this->assertStringContainsString('/acceso#token=', $notification->toMail($residente)->actionUrl);
        $credentials = ['email' => $residente->email, 'token' => $notification->token, 'password' => 'Mi-clave-privada', 'password_confirmation' => 'Mi-clave-privada'];
        $this->postJson('/api/access/password', [...$credentials, 'token' => str_repeat('a', 64)])->assertUnprocessable();
        $this->postJson('/api/access/password', $credentials)->assertOk();
        $this->postJson('/api/access/password', $credentials)->assertUnprocessable();
        $this->postJson('/api/login', $credentials)->assertOk()->assertJsonPath('user.role', 'resident')->assertJsonPath('user.property_ids', [$inmueble->id]);
        $this->assertNotNull($residente->refresh()->email_verified_at);
        $this->actingAs($admin)->postJson('/api/users/'.$residente->id.'/invite')->assertConflict();
        $this->putJson('/api/users/'.$residente->id, ['nombre' => $residente->nombre, 'email' => 'otra@example.test'])->assertUnprocessable();
    }

    public function test_resident_invitation_can_be_rotated_expires_and_survives_unavailable_mail(): void
    {
        $admin = Usuario::factory()->administrator()->create();
        $datos = ['nombre' => 'Vecino', 'rol' => 'resident', 'ids_inmuebles' => [Inmueble::factory()->create()->id]];
        $this->actingAs($admin)->postJson('/api/users', $datos + ['email' => 'admin@example.test'])->assertUnprocessable();
        $invite = $this->postJson('/api/users', $datos)->assertCreated();
        $renewed = $this->postJson('/api/users/'.$invite->json('user.id').'/invite')->assertOk();
        parse_str(parse_url($invite->json('invitation_url'), PHP_URL_FRAGMENT), $old);
        parse_str(parse_url($renewed->json('invitation_url'), PHP_URL_FRAGMENT), $fresh);
        $body = ['email' => 'vecino@example.test', 'invitation' => $fresh['invitacion']];
        $this->postJson('/api/access/claim', [...$body, 'invitation' => $old['invitacion']])->assertUnprocessable();
        config(['mail.default' => 'failover']);
        $this->postJson('/api/access/claim', $body)->assertServiceUnavailable();
        $this->assertDatabaseHas('usuarios', ['huella_invitacion' => hash('sha256', $fresh['invitacion']), 'email' => null]);
        $this->travel(73)->hours();
        $this->postJson('/api/access/claim', $body)->assertUnprocessable();
    }

    public function test_assistant_receives_private_activation_and_can_recover_after_expiration(): void
    {
        Notification::fake();
        config(['mail.default' => 'smtp']);
        $datos = ['nombre' => 'Auxiliar', 'rol' => 'assistant', 'email' => 'asistente@example.test'];
        $this->actingAs(Usuario::factory()->administrator()->create())->postJson('/api/users', $datos + ['password' => 'Elegida-por-otro'])->assertUnprocessable();
        $invite = $this->postJson('/api/users', $datos)->assertCreated()->assertJsonMissingPath('invitation_url');
        $auxiliar = Usuario::findOrFail($invite->json('user.id'));
        $first = Notification::sent($auxiliar, ResetPassword::class)->sole();
        $this->postJson('/api/logout');
        $this->travel(61)->minutes();
        $body = ['email' => $auxiliar->email, 'token' => $first->token, 'password' => 'Solo-mi-asistente', 'password_confirmation' => 'Solo-mi-asistente'];
        $this->postJson('/api/access/password', $body)->assertUnprocessable();
        $this->postJson('/api/access/recover', ['email' => $auxiliar->email])->assertOk();
        $last = Notification::sent($auxiliar, ResetPassword::class)->last();
        $this->postJson('/api/access/password', [...$body, 'token' => $last->token])->assertOk();
        $this->assertTrue(Hash::check($body['password'], $auxiliar->refresh()->password));
    }

    public function test_only_reviewed_expired_proofs_are_retired_and_financial_history_survives(): void
    {
        Storage::fake('local');
        $this->travelTo(now()->setDate(2026, 1, 31)->setTime(12, 0));
        $reviewed = ReportePago::factory()->create();
        $pending = ReportePago::factory()->create();
        foreach ([$reviewed, $pending] as $report) {
            Storage::disk('local')->put($report->ruta_comprobante, 'captura');
        }
        $this->actingAs(Usuario::factory()->administrator()->create())->postJson('/api/payment-submissions/'.$reviewed->id.'/review',
            ['estado' => 'rejected', 'motivo' => 'Cuenta incorrecta'])->assertOk();
        $this->travelTo(now()->setDate(2026, 4, 30)->setTime(11, 59));
        $this->artisan('payments:prune-proofs')->assertSuccessful();
        Storage::disk('local')->assertExists($reviewed->ruta_comprobante);
        $this->travel(1)->minute();
        $this->get('/api/payment-submissions/'.$reviewed->id.'/proof')->assertStatus(410);
        $this->artisan('payments:prune-proofs')->assertSuccessful();
        $this->artisan('payments:prune-proofs')->assertSuccessful();
        Storage::disk('local')->assertMissing($reviewed->ruta_comprobante);
        Storage::disk('local')->assertExists($pending->ruta_comprobante);
        $this->assertDatabaseHas('reportes_pago', ['id' => $reviewed->id, 'motivo' => 'Cuenta incorrecta', 'importe_centavos_usd' => $reviewed->importe_centavos_usd]);
        $this->assertFalse($reviewed->refresh()->proof_available);
        $this->assertNotNull($reviewed->fecha_eliminacion_comprobante);
    }
}

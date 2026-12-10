<?php

namespace Tests\Feature;

use App\Models\Cargo;
use App\Models\CuentaBancaria;
use App\Models\Envio;
use App\Models\Inmueble;
use App\Models\Ocupacion;
use App\Models\PartidaPeriodo;
use App\Models\Persona;
use App\Models\PlantillaGasto;
use App\Models\TasaCambio;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

class PanelTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_resident_workspace_and_documents_are_scoped_to_their_property(): void
    {
        $mine = Inmueble::factory()->create();
        $other = Inmueble::factory()->create();
        $residente = Usuario::factory()->create(['permisos' => ['comunidad.consultar', 'finanzas.consultar', 'reportes.consultar'], 'ids_inmuebles' => [$mine->id]]);
        $persona = Persona::factory()->create(['nombre' => 'Persona privada']);
        Ocupacion::factory()->create(['inmueble_id' => $other->id, 'persona_id' => $persona->id]);
        $respuesta = $this->actingAs($residente)->getJson('/api/workspace')->assertOk();
        $respuesta->assertJsonCount(1, 'properties')
            ->assertJsonPath('properties.0.id', $mine->id)
            ->assertJsonPath('properties.0.responsible_name', null)
            ->assertJsonCount(0, 'people');
        $paymentsAssistant = Usuario::factory()->create(['permisos' => ['pagos.gestionar'], 'ids_inmuebles' => [$other->id]]);
        $this->actingAs($paymentsAssistant)->getJson('/api/workspace')->assertOk()
            ->assertJsonPath('properties.0.id', $other->id)
            ->assertJsonPath('properties.0.responsible_name', 'Persona privada')
            ->assertJsonCount(0, 'people');
        $this->actingAs($residente);
        $this->getJson('/api/properties/'.$other->id.'/statement')->assertForbidden();
        $this->get('/documents/properties/'.$other->id)->assertForbidden();
        $this->postJson('/api/periods', ['mes' => '2026-01', 'reserva_puntos_basicos' => 1000])->assertForbidden();
    }

    public function test_recurring_load_and_issue_are_idempotent_and_produce_pdf(): void
    {
        $admin = Usuario::factory()->create(['rol' => 'admin']);
        Inmueble::factory()->count(90)->create();
        $plantilla = PlantillaGasto::create(['descripcion' => 'Jardinero', 'categoria' => 'sector_fixed', 'importe_centavos_usd' => 90000, 'recurrente' => true, 'activo' => true, 'es_provision' => false]);
        $this->actingAs($admin);
        $periodo = $this->postJson('/api/periods', ['mes' => now()->format('Y-m'), 'reserva_puntos_basicos' => 1000])->assertCreated()->json('id');
        $this->postJson('/api/periods/'.$periodo.'/load-recurring')->assertOk();
        $this->postJson('/api/periods/'.$periodo.'/load-recurring')->assertOk();
        $this->assertDatabaseCount('partidas_periodo', 1);
        $this->assertDatabaseHas('partidas_periodo', ['plantilla_gasto_id' => $plantilla->id]);
        $this->postJson('/api/periods/'.$periodo.'/issue')->assertOk();
        $this->postJson('/api/periods/'.$periodo.'/issue')->assertOk();
        $this->assertDatabaseCount('cargos', 90);
        $item = PartidaPeriodo::first();
        $this->deleteJson('/api/items/'.$item->id)->assertUnprocessable();
        $cargo = Cargo::first();
        $this->assertNotNull($cargo->copia_documento);
        $respuesta = $this->get('/documents/charges/'.$cargo->id)->assertOk();
        $this->assertStringStartsWith('%PDF', $respuesta->getContent());
    }

    public function test_log_mailer_creates_private_previews_without_queuing_real_email(): void
    {
        config(['mail.default' => 'log']);
        Queue::fake();
        $admin = Usuario::factory()->create(['rol' => 'admin']);
        $inmueble = Inmueble::factory()->create();
        $owner = Persona::factory()->create(['email' => 'persona@example.test']);
        Ocupacion::factory()->create(['inmueble_id' => $inmueble->id, 'persona_id' => $owner->id, 'vinculo' => 'owner', 'fecha_inicio' => today()->toDateString(), 'fecha_fin' => null]);
        $this->actingAs($admin)->postJson('/api/communications', ['asunto' => 'Comunicado', 'cuerpo' => 'Prueba local', 'clase' => 'announcement', 'ids_inmuebles' => [$inmueble->id]])->assertOk()->assertJsonCount(1, 'deliveries');
        $envio = Envio::first();
        $this->assertSame('preview', $envio->estado);
        $this->get('/api/deliveries/'.$envio->id.'/preview')->assertOk()->assertSee('Prueba local');
        Queue::assertNothingPushed();
    }

    public function test_manual_rate_permission_and_input_validation(): void
    {
        $residente = Usuario::factory()->create(['permisos' => ['finanzas.consultar']]);
        $this->actingAs($residente)->postJson('/api/rates', ['fecha' => today()->toDateString(), 'rate' => '100', 'motivo' => 'Consulta BCV'])->assertForbidden();
        $admin = Usuario::factory()->create(['rol' => 'admin']);
        $this->actingAs($admin)->postJson('/api/rates', ['fecha' => today()->toDateString(), 'rate' => '100.123456', 'motivo' => 'Consulta BCV'])->assertOk()->assertJsonPath('rate_micros', 100123456);
        $this->postJson('/api/rates', ['fecha' => today()->toDateString(), 'rate' => '0', 'motivo' => 'Consulta BCV'])->assertUnprocessable();
    }

    public function test_scoped_communications_user_cannot_read_other_users_deliveries(): void
    {
        $admin = Usuario::factory()->create(['rol' => 'admin']);
        $auxiliar = Usuario::factory()->create(['permisos' => ['comunicaciones.gestionar']]);
        $envio = Envio::create(['destinatario' => 'privado@example.test', 'asunto' => 'Privado', 'cuerpo' => 'Datos privados', 'clase' => 'announcement', 'estado' => 'preview', 'creado_por' => $admin->id]);
        $this->actingAs($auxiliar)->getJson('/api/workspace')->assertOk()->assertJsonCount(0, 'deliveries');
        $this->get('/api/deliveries/'.$envio->id.'/preview')->assertForbidden();
    }

    public function test_transfer_api_preserves_verified_rate_after_later_rate_edits(): void
    {
        $admin = Usuario::factory()->create(['rol' => 'admin']);
        $inmueble = Inmueble::factory()->create();
        $cuenta = CuentaBancaria::factory()->create(['saldo_inicial_centimos_bs' => 500000]);
        $date = today()->toDateString();
        $rate = TasaCambio::create(['fecha' => $date, 'tasa_millonesimas' => 100000000, 'fuente' => 'BCV verificado', 'fecha_referencia' => $date]);
        $this->actingAs($admin);
        $transfer = ['cuenta_bancaria_id' => $cuenta->id, 'fecha_pago' => $date, 'amount_bs' => '1000.00', 'rate' => '100', 'clave_idempotencia' => (string) Str::uuid()];
        $pago = $this->postJson('/api/payments', $transfer + ['referencia' => 'PRUEBA-123', 'splits' => [['inmueble_id' => $inmueble->id, 'amount_usd' => '10.00']]])
            ->assertCreated()->assertJsonPath('rate_source', 'BCV verificado')->assertJsonPath('rate_reference_date', $date)->json('id');
        $transfer['clave_idempotencia'] = (string) Str::uuid();
        $this->postJson('/api/expenses', $transfer + ['referencia' => 'EGRESO-123', 'descripcion' => 'Servicio', 'fondo' => 'operating'])
            ->assertCreated()->assertJsonPath('reference', 'EGRESO-123')->assertJsonPath('rate_reference_date', $date);
        $rate->update(['tasa_millonesimas' => 200000000]);
        $this->assertDatabaseHas('pagos', ['id' => $pago, 'tasa_millonesimas' => 100000000, 'importe_centavos_usd' => 1000]);
    }
}

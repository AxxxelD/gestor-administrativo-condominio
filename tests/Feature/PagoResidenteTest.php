<?php

namespace Tests\Feature;

use App\Jobs\SendCondominiumEmail;
use App\Models\Cargo;
use App\Models\CuentaBancaria;
use App\Models\Envio;
use App\Models\Inmueble;
use App\Models\PeriodoFinanciero;
use App\Models\ReportePago;
use App\Models\TasaCambio;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class PagoResidenteTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_payment_is_only_credited_on_review_at_the_original_rate_and_receipt_is_private(): void
    {
        Storage::fake('local');
        $inmueble = Inmueble::factory()->create();
        Cargo::factory()->create(['inmueble_id' => $inmueble->id, 'capital_centavos_usd' => 3200]);
        $residente = Usuario::factory()->create(['rol' => 'resident', 'permisos' => ['finanzas.gestionar'], 'ids_inmuebles' => [$inmueble->id]]);
        $reviewer = Usuario::factory()->create(['permisos' => ['pagos.gestionar'], 'ids_inmuebles' => [$inmueble->id]]);
        $other = Usuario::factory()->create(['rol' => 'resident', 'ids_inmuebles' => [Inmueble::factory()->create()->id]]);
        $date = today()->subWeek()->toDateString();
        Http::fake(['ve.dolarapi.com/*' => Http::response(['fecha' => $date, 'promedio' => 100])]);
        $transfer = ['inmueble_id' => $inmueble->id, 'cuenta_bancaria_id' => CuentaBancaria::factory()->create()->id, 'fecha_pago' => $date,
            'amount_bs' => '4200.00', 'referencia' => 'TX-123', 'tasa_millonesimas' => 1, 'importe_centavos_usd' => 999999];
        $this->actingAs($residente)->getJson('/api/workspace')->assertForbidden();
        $this->postJson('/api/payment-submissions', $transfer)->assertUnprocessable()->assertJsonValidationErrors('proof');
        $this->postJson('/api/payment-submissions', $transfer + ['proof' => UploadedFile::fake()->image('captura.png')])
            ->assertCreated()->assertJsonPath('status', 'pending')->assertJsonMissingPath('proof_path');
        $report = ReportePago::sole();
        $proof = '/api/payment-submissions/'.$report->id.'/proof';
        $review = '/api/payment-submissions/'.$report->id.'/review';
        $this->assertDatabaseCount('pagos', 0);
        $this->getJson('/api/resident')->assertOk()
            ->assertJsonPath('properties.0.responsible_name', null)
            ->assertJsonPath('properties.0.debt_usd_cents', 3200)
            ->assertJsonCount(0, 'properties.0.credits');
        $this->get($proof)->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->postJson($review, ['estado' => 'approved'])->assertForbidden();
        $this->postJson('/api/payment-submissions', $transfer + ['proof' => UploadedFile::fake()->image('duplicada.jpg')])->assertUnprocessable();
        $this->assertCount(1, Storage::disk('local')->allFiles('payment-proofs'));
        $this->actingAs($other)->get($proof)->assertForbidden();
        $this->getJson('/api/resident')->assertJsonCount(0, 'submissions');
        $this->get('/documents/properties/'.$inmueble->id)->assertForbidden();

        TasaCambio::where('fecha', $date)->update(['tasa_millonesimas' => 200000000]);
        $this->actingAs($reviewer)->getJson('/api/workspace')->assertJsonPath('submissions.0.id', $report->id);
        $this->get($proof)->assertOk();
        $this->postJson($review, ['estado' => 'approved'])->assertOk();
        $this->postJson($review, ['estado' => 'approved'])->assertConflict();
        $this->assertDatabaseCount('pagos', 1);
        $this->assertDatabaseCount('envios', 1);
        $this->assertDatabaseHas('envios', ['destinatario' => $residente->email, 'clase' => 'payment_report']);
        $state = $this->actingAs($residente)->getJson('/api/resident')->assertJsonPath('submissions.0.status', 'approved')
            ->assertJsonPath('properties.0.debt_usd_cents', 0)->assertJsonPath('properties.0.credit_usd_cents', 1000)
            ->assertJsonPath('properties.0.credits.0.amount_usd_cents', 4200)->assertJsonPath('properties.0.credits.0.rate_micros', 100000000);
        $this->get($state->json('properties.0.statement_url'))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $receipt = $state->json('properties.0.credits.0.receipt_url');
        $this->get($receipt)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->actingAs($other)->get($receipt)->assertForbidden();
    }

    public function test_rejection_requires_a_reason_and_preserves_the_balance_and_evidence(): void
    {
        Storage::fake('local');
        $report = ReportePago::factory()->create();
        Storage::disk('local')->put($report->ruta_comprobante, 'captura');
        $path = '/api/payment-submissions/'.$report->id.'/review';
        $outside = Usuario::factory()->create(['permisos' => ['pagos.gestionar']]);
        $this->actingAs($outside)->postJson($path, ['estado' => 'approved'])->assertForbidden();
        $this->getJson('/api/workspace')->assertJsonCount(0, 'submissions');
        $this->get('/api/payment-submissions/'.$report->id.'/proof')->assertForbidden();
        $reviewer = Usuario::factory()->administrator()->create();
        $this->actingAs($reviewer)->postJson($path, ['estado' => 'rejected'])->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->postJson($path, ['estado' => 'rejected', 'motivo' => 'El banco devolvió la transferencia.'])->assertOk();
        $residente = Usuario::findOrFail($report->reportado_por);
        $this->actingAs($residente)->getJson('/api/resident')->assertJsonPath('submissions.0.reason', 'El banco devolvió la transferencia.')
            ->assertJsonPath('submissions.0.status', 'rejected')->assertJsonCount(0, 'properties.0.credits');
        $this->assertDatabaseCount('pagos', 0);
        $this->assertDatabaseHas('envios', ['destinatario' => $residente->email, 'credito_inmueble_id' => null]);
        Storage::disk('local')->assertExists($report->ruta_comprobante);
    }

    public function test_resident_assignment_and_access_to_published_advances_only(): void
    {
        $inmueble = Inmueble::factory()->create();
        $datos = ['rol' => 'resident', 'permisos' => ['finanzas.gestionar'], 'nombre' => 'Vecina'];
        $this->actingAs(Usuario::factory()->administrator()->create())->postJson('/api/users', $datos)->assertUnprocessable()->assertJsonValidationErrors('property_ids');
        $id = $this->postJson('/api/users', $datos + ['ids_inmuebles' => [$inmueble->id]])->assertCreated()->assertJsonCount(0, 'user.capabilities')->json('user.id');
        $periodo = PeriodoFinanciero::factory()->create(['estado' => 'issued']);
        $cargo = Cargo::factory()->create(['inmueble_id' => $inmueble->id, 'periodo_financiero_id' => $periodo->id]);
        $other = Cargo::factory()->create(['periodo_financiero_id' => $periodo->id]);
        $draft = PeriodoFinanciero::factory()->create(['mes' => '2026-10']);
        $unpublished = Cargo::factory()->create(['inmueble_id' => $inmueble->id, 'periodo_financiero_id' => $draft->id]);
        $residente = Usuario::findOrFail($id);
        $this->actingAs($residente)->getJson('/api/resident')->assertUnauthorized();
        $residente->forceFill(['activacion_pendiente' => false, 'email' => 'vecina@example.test', 'email_verified_at' => now()])->save();
        $this->actingAs($residente)->get('/documents/charges/'.$cargo->id)->assertOk();
        $this->get('/documents/charges/'.$other->id)->assertForbidden();
        $this->get('/documents/charges/'.$unpublished->id)->assertForbidden();
    }

    public function test_direct_split_payment_sends_the_residents_own_receipt_only_once(): void
    {
        config(['mail.default' => 'receipt_test', 'mail.mailers.receipt_test' => ['transport' => 'array']]);
        Queue::fake();
        $inmueble = Inmueble::factory()->create();
        $other = Inmueble::factory()->create();
        $residente = Usuario::factory()->create(['rol' => 'resident', 'ids_inmuebles' => [$inmueble->id]]);
        $date = today()->toDateString();
        $transfer = [
            'cuenta_bancaria_id' => CuentaBancaria::factory()->create()->id, 'fecha_pago' => $date,
            'amount_bs' => '500.00', 'rate' => '100', 'referencia' => 'TX-SPLIT', 'clave_idempotencia' => (string) Str::uuid(),
            'splits' => [['inmueble_id' => $inmueble->id, 'amount_usd' => '2.00'], ['inmueble_id' => $other->id, 'amount_usd' => '3.00']],
        ];
        $this->actingAs(Usuario::factory()->administrator()->create())->postJson('/api/payments', $transfer)->assertCreated();
        $this->postJson('/api/payments', $transfer)->assertCreated();
        $envio = Envio::sole();
        $this->assertSame($residente->email, $envio->destinatario);
        (new SendCondominiumEmail($envio->id))->handle();
        $email = Mail::mailer()->getSymfonyTransport()->messages()->sole()->getOriginalMessage();
        $this->assertCount(1, $email->getAttachments());
        $this->assertStringStartsWith('%PDF', $email->getAttachments()[0]->getBody());
        $this->assertStringContainsString('USD 2.00', $email->getHtmlBody());
        $this->assertStringNotContainsString($other->codigo, $email->getHtmlBody());
        $this->actingAs($residente)->getJson('/api/resident')->assertJsonPath('properties.0.credits.0.amount_usd_cents', 200);
    }
}

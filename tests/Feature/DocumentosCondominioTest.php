<?php

namespace Tests\Feature;

use App\Jobs\SendCondominiumEmail;
use App\Models\Cargo;
use App\Models\CreditoInmueble;
use App\Models\Envio;
use App\Models\Inmueble;
use App\Models\Pago;
use App\Models\PeriodoFinanciero;
use App\Models\Usuario;
use Dompdf\Dompdf;
use Dompdf\Frame;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class DocumentosCondominioTest extends TestCase
{
    use LazilyRefreshDatabase;

    private string $renderedPageText = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->resolving('dompdf', function (Dompdf $pdf): void {
            $this->renderedPageText = '';
            $pdf->setCallbacks([['event' => 'begin_page_render', 'f' => function (Frame $page): void {
                $this->renderedPageText .= $page->get_node()->textContent;
            }]]);
        });
    }

    public function test_all_five_downloads_use_current_settings_when_regenerated(): void
    {
        $this->actingAs(Usuario::factory()->superuser()->create());
        $old = ['condominium_name' => 'Residencia Anterior', 'rif' => 'J-10101010-1', 'contact_email' => 'anterior@example.test',
            'bank_instructions' => 'Cuenta anterior', 'notes' => 'Nota anterior', 'units_count' => 90];
        $periodo = PeriodoFinanciero::factory()->create(['estado' => 'issued', 'units_count' => 90]);
        $cargo = Cargo::factory()->for($periodo, 'period')->create(['clase' => 'period', 'copia_documento' => [
            'settings' => $old, 'owners' => 'Titular original', 'codigo' => 'TH-009', 'balance_usd_cents' => 12345,
        ]]);
        $pago = Pago::factory()->create();
        $credito = CreditoInmueble::factory()->for($pago, 'payment')->create();
        $routes = [
            'charge' => $cargo, 'payment' => $pago, 'receipt' => $credito,
            'statement' => $cargo->property, 'solvency' => Inmueble::factory()->create(),
        ];
        $new = ['condominium_name' => 'Residencias Los Cedros', 'rif' => 'J-20202020-2', 'contact_email' => 'cedros@example.test',
            'bank_instructions' => 'Depositar en cuenta nueva', 'notes' => 'Nota vigente', 'units_count' => 12];
        foreach ([$old, $new] as $ajustes) {
            $this->putJson('/api/settings', $ajustes)->assertOk();
            foreach ($routes as $kind => $model) {
                $respuesta = $this->get(route('documents.'.$kind, $model))->assertOk()->assertHeader('Content-Type', 'application/pdf');
                $this->assertStringStartsWith('%PDF-', $respuesta->getContent());
                $this->assertStringContainsString('ID #'.str_pad((string) $model->id, 6, '0', STR_PAD_LEFT), $this->renderedPageText, $kind);
                foreach (['condominium_name', 'rif', 'contact_email'] as $field) {
                    $this->assertStringContainsString($ajustes[$field], $this->renderedPageText, $kind);
                    if ($ajustes === $new) {
                        $this->assertStringNotContainsString($old[$field], $this->renderedPageText, $kind);
                    }
                }
                if ($kind === 'charge') {
                    foreach ([$ajustes['bank_instructions'], $ajustes['notes'], 'Titular original', 'TH-009', '123,45', '1/90'] as $text) {
                        $this->assertStringContainsString($text, $this->renderedPageText);
                    }
                }
            }
        }

        $this->putJson('/api/settings', ['condominium_name' => $new['condominium_name'], 'rif' => null, 'contact_email' => null, 'bank_instructions' => null, 'notes' => null])->assertOk();
        $this->get(route('documents.charge', $cargo))->assertOk();
        foreach (['rif', 'contact_email', 'bank_instructions', 'notes'] as $field) {
            $this->assertStringNotContainsString($new[$field], $this->renderedPageText);
            $this->assertStringNotContainsString($old[$field], $this->renderedPageText);
        }
    }

    public function test_settings_refresh_respects_visibility_and_updates_queued_messages_and_attachments(): void
    {
        $usuario = Usuario::factory()->superuser()->create();
        $cargo = Cargo::factory()->create(['copia_documento' => ['settings' => ['condominium_name' => 'Nombre anterior']]]);
        $body = "Estimado vecino:\n\nAdjuntamos el aviso de cobro correspondiente a enero de 2026. El pago se realiza en bolívares a la tasa BCV del día de la transferencia.\n\nAdministración · Nombre anterior";
        $envio = Envio::create(['destinatario' => 'vecino@example.test', 'asunto' => 'Aviso', 'cuerpo' => $body,
            'clase' => 'notice', 'cargo_id' => $cargo->id, 'estado' => 'queued', 'creado_por' => $usuario->id]);
        $this->getJson('/api/condominium')->assertOk()->assertExactJson(['condominium_name' => 'Condominio']);
        $ajustes = ['condominium_name' => 'Conjunto Los Pinos', 'bank_instructions' => 'Cuenta vigente'];
        $this->actingAs($usuario)->putJson('/api/settings', $ajustes)->assertOk();
        $this->getJson('/api/condominium')->assertOk()->assertJson($ajustes);
        $this->get('/login')->assertOk()->assertSee($ajustes['condominium_name']);
        $this->get('/api/deliveries/'.$envio->id.'/preview')->assertOk()->assertSee($ajustes['condominium_name'])->assertDontSee('Nombre anterior');
        $accessMail = (new ResetPassword('token-de-prueba'))->toMail($usuario)->render();
        $this->assertStringContainsString($ajustes['condominium_name'], (string) $accessMail);
        config(['mail.default' => 'outbox', 'mail.mailers.outbox' => ['transport' => 'array']]);
        (new SendCondominiumEmail($envio->id))->handle();
        $email = Mail::mailer()->getSymfonyTransport()->messages()->sole()->getOriginalMessage();
        $this->assertStringContainsString($ajustes['condominium_name'], $email->getHtmlBody());
        $this->assertStringNotContainsString('Nombre anterior', $email->getHtmlBody());
        $this->assertStringStartsWith('%PDF-', $email->getAttachments()[0]->getBody());
        $this->assertStringContainsString($ajustes['condominium_name'], $this->renderedPageText);
        $this->assertStringContainsString($ajustes['bank_instructions'], $this->renderedPageText);

        $this->actingAs(Usuario::factory()->create(['rol' => 'resident']))->getJson('/api/condominium')->assertOk()->assertExactJson($ajustes);
        $this->getJson('/api/resident')->assertOk()->assertJsonPath('settings', $ajustes);
    }
}

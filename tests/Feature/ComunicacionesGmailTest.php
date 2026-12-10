<?php

namespace Tests\Feature;

use App\Jobs\SendCondominiumEmail;
use App\Models\Configuracion;
use App\Models\CreditoInmueble;
use App\Models\Envio;
use App\Models\Inmueble;
use App\Models\Ocupacion;
use App\Models\Pago;
use App\Models\Persona;
use App\Models\Usuario;
use App\Services\ServicioGmail;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ComunicacionesGmailTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_only_superuser_can_manage_gmail_and_tokens_are_never_exposed(): void
    {
        config([
            'mail.default' => 'log',
            'services.gmail.client_id' => 'client-id-123',
            'services.gmail.client_secret' => 'client-secret-456',
        ]);

        foreach (['admin', 'assistant', 'resident'] as $rol) {
            $cuentaBancaria = Usuario::factory()->create(['rol' => $rol]);
            $this->actingAs($cuentaBancaria)->get('/gmail/connect')->assertForbidden();
            $this->get('/gmail/callback')->assertForbidden();
            $this->deleteJson('/api/gmail')->assertForbidden();
            $this->postJson('/api/gmail/test')->assertForbidden();
            if ($rol !== 'resident') {
                $this->getJson('/api/workspace')->assertOk()->assertJsonPath('gmail', null);
            }
        }

        $superusuario = Usuario::factory()->superuser()->create();
        $redirect = $this->actingAs($superusuario)->get('/gmail/connect');
        $redirect->assertRedirect();
        $location = (string) $redirect->headers->get('Location');
        $this->assertStringStartsWith('https://accounts.google.com/o/oauth2/v2/auth?', $location);
        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);
        $this->assertSame('offline', $query['access_type']);
        $this->assertStringContainsString('gmail.send', $query['scope']);

        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response([
                'access_token' => 'ya29.initial-token',
                'refresh_token' => '1//refresh-secret-token',
                'expires_in' => 3600,
            ]),
            'https://www.googleapis.com/oauth2/v3/userinfo' => Http::response([
                'email' => 'Condominio.Oficial@gmail.com',
            ]),
        ]);

        $this->get('/gmail/callback?code=auth-code-xyz&state=estado-invalido')->assertRedirect('/');
        $this->assertFalse(app(ServicioGmail::class)->estaConectado());

        $redirect = $this->get('/gmail/connect');
        parse_str((string) parse_url((string) $redirect->headers->get('Location'), PHP_URL_QUERY), $query);
        $this->get('/gmail/callback?code=auth-code-xyz&state='.$query['state'])->assertRedirect('/');

        $stored = Configuracion::where('clave_configuracion', ServicioGmail::SETTING_KEY)->firstOrFail()->valor;
        $this->assertSame('condominio.oficial@gmail.com', $stored['email']);
        $this->assertNotSame('1//refresh-secret-token', $stored['refresh_token']);
        $this->assertSame('condominio.oficial@gmail.com', Configuracion::values()['contact_email']);

        $workspace = $this->getJson('/api/workspace')->assertOk()
            ->assertJsonPath('mail_mode', 'gmail')
            ->assertJsonPath('gmail.connected', true)
            ->assertJsonPath('gmail.email', 'condominio.oficial@gmail.com')
            ->assertJsonMissingPath('gmail.refresh_token')
            ->assertJsonMissingPath('gmail.access_token');
        $this->assertStringNotContainsString('1//refresh-secret-token', $workspace->getContent());
        $this->assertStringNotContainsString('client-secret-456', $workspace->getContent());
        $this->getJson('/api/condominium')->assertOk()->assertJsonMissing(['refresh_token']);
    }

    public function test_gmail_api_sends_test_receipt_and_recovery_emails_with_reply_to_and_token_refresh(): void
    {
        config([
            'mail.default' => 'log',
            'services.gmail.client_id' => 'client-id-123',
            'services.gmail.client_secret' => 'client-secret-456',
        ]);

        $superusuario = Usuario::factory()->superuser()->create(['email' => 'super@example.test']);
        $this->actingAs($superusuario)->putJson('/api/settings', [
            'condominium_name' => 'Terrazas del Atlántico',
            'contact_email' => 'respuestas@terrazas.org',
        ])->assertOk();

        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::sequence()
                ->push([
                    'access_token' => 'ya29.expired-soon',
                    'refresh_token' => '1//permanent-refresh',
                    'expires_in' => 60,
                ])
                ->push([
                    'access_token' => 'ya29.refreshed-token',
                    'expires_in' => 3600,
                ]),
            'https://www.googleapis.com/oauth2/v3/userinfo' => Http::response([
                'email' => 'envios.terrazas@gmail.com',
            ]),
            'https://gmail.googleapis.com/gmail/v1/users/me/messages/send' => Http::response([
                'id' => 'gmail-msg-001',
            ]),
            'https://oauth2.googleapis.com/revoke' => Http::response([], 200),
        ]);

        $redirect = $this->get('/gmail/connect');
        parse_str((string) parse_url((string) $redirect->headers->get('Location'), PHP_URL_QUERY), $query);
        $this->get('/gmail/callback?code=code-1&state='.$query['state'])->assertRedirect('/');

        $this->assertSame('respuestas@terrazas.org', Configuracion::values()['contact_email']);

        $this->travel(2)->minutes();

        $this->postJson('/api/gmail/test', ['destinatario' => 'destino@example.test'])
            ->assertOk()
            ->assertJsonPath('message', 'Correo de prueba enviado a destino@example.test. Revisa la bandeja de entrada.');

        $pago = Pago::factory()->create();
        $credito = CreditoInmueble::factory()->for($pago, 'payment')->create();
        $receiptDelivery = Envio::create([
            'destinatario' => 'vecino@example.test',
            'asunto' => 'Recibo de pago · '.$credito->property->code,
            'cuerpo' => 'Recibo acreditado.',
            'clase' => 'payment_report',
            'credito_inmueble_id' => $credito->id,
            'estado' => 'queued',
            'creado_por' => $superusuario->id,
        ]);
        (new SendCondominiumEmail($receiptDelivery->id))->handle();
        $this->assertSame('sent', $receiptDelivery->refresh()->estado);

        $rejectedDelivery = Envio::create([
            'destinatario' => 'vecino@example.test',
            'asunto' => 'Pago rechazado · REF-99',
            'cuerpo' => 'Referencia no localizada.',
            'clase' => 'payment_report',
            'credito_inmueble_id' => null,
            'estado' => 'preview',
            'creado_por' => $superusuario->id,
        ]);
        $this->get('/api/deliveries/'.$rejectedDelivery->id.'/preview')
            ->assertOk()
            ->assertSee('Reporte de pago')
            ->assertDontSee('El recibo de pago en formato PDF se adjunta a este correo.')
            ->assertSee('respuestas@terrazas.org');

        $this->postJson('/api/access/recover', ['email' => $superusuario->email])->assertOk();

        $sentRequests = Http::recorded(fn (HttpClientRequest $request): bool => $request->url() === 'https://gmail.googleapis.com/gmail/v1/users/me/messages/send');
        $this->assertCount(3, $sentRequests);

        foreach ($sentRequests as [$request]) {
            $this->assertSame('Bearer ya29.refreshed-token', $request->header('Authorization')[0]);
            $raw = (string) base64_decode(strtr((string) $request['raw'], '-_', '+/'));
            $this->assertStringContainsString('envios.terrazas@gmail.com', $raw);
            $this->assertStringContainsString('Reply-To:', $raw);
            $this->assertStringContainsString('respuestas@terrazas.org', $raw);
        }

        $receiptRequest = $sentRequests->values()[1][0];
        $decodedReceipt = (string) base64_decode(strtr((string) $receiptRequest['raw'], '-_', '+/'));
        $this->assertStringContainsString('application/pdf', $decodedReceipt);
        $decodedHtml = quoted_printable_decode($decodedReceipt);
        $this->assertStringContainsString('Recibo de pago', $decodedHtml);
        $this->assertStringContainsString('El recibo de pago en formato PDF se adjunta a este correo.', $decodedHtml);

        $this->actingAs($superusuario)->deleteJson('/api/gmail')
            ->assertOk()
            ->assertJsonPath('gmail.connected', false)
            ->assertJsonPath('mail_mode', 'log');
    }

    public function test_superuser_saves_encrypted_google_credentials_from_the_guide(): void
    {
        config([
            'mail.default' => 'log',
            'services.gmail.client_id' => null,
            'services.gmail.client_secret' => null,
        ]);
        $payload = ['client_id' => '123-abc.apps.googleusercontent.com', 'client_secret' => 'GOCSPX-secreto'];

        $this->actingAs(Usuario::factory()->administrator()->create())->putJson('/api/gmail/credentials', $payload)->assertForbidden();

        $superusuario = Usuario::factory()->superuser()->create();
        $this->actingAs($superusuario)->getJson('/api/workspace')->assertOk()->assertJsonPath('gmail.configured', false);
        $this->putJson('/api/gmail/credentials', ['client_id' => $payload['client_id']])
            ->assertUnprocessable()->assertJsonValidationErrors('client_secret');

        $respuesta = $this->putJson('/api/gmail/credentials', $payload)->assertOk()
            ->assertJsonPath('gmail.configured', true)
            ->assertJsonPath('gmail.credentials_source', 'database');
        $this->assertStringNotContainsString('GOCSPX-secreto', $respuesta->getContent());

        $stored = Configuracion::where('clave_configuracion', ServicioGmail::CREDENTIALS_KEY)->firstOrFail()->valor;
        $this->assertNotSame('GOCSPX-secreto', $stored['client_secret']);

        $this->putJson('/api/gmail/credentials', ['client_id' => '999-nuevo.apps.googleusercontent.com'])->assertOk();
        $credentials = app(ServicioGmail::class)->credentials();
        $this->assertSame('999-nuevo.apps.googleusercontent.com', $credentials['client_id']);
        $this->assertSame('GOCSPX-secreto', $credentials['client_secret']);

        $location = (string) $this->get('/gmail/connect')->headers->get('Location');
        $this->assertStringContainsString('client_id=999-nuevo.apps.googleusercontent.com', $location);
        $this->assertStringNotContainsString('GOCSPX-secreto', $location);
    }

    public function test_communications_include_active_portal_residents_without_duplicates_and_superuser_can_exit_demo_mode(): void
    {
        config(['mail.default' => 'log']);
        $superusuario = Usuario::factory()->superuser()->create();
        Configuracion::updateOrCreate(['clave_configuracion' => 'demo'], ['valor' => true]);

        $inmueble = Inmueble::factory()->create();
        $owner = Persona::factory()->create(['email' => 'compartido@example.test']);
        Ocupacion::factory()->create([
            'inmueble_id' => $inmueble->id,
            'persona_id' => $owner->id,
            'vinculo' => 'owner',
            'fecha_inicio' => today()->toDateString(),
            'fecha_fin' => null,
        ]);
        Usuario::factory()->create([
            'rol' => 'resident',
            'email' => 'COMPARTIDO@example.test',
            'activo' => true,
            'activacion_pendiente' => false,
            'ids_inmuebles' => [$inmueble->id],
        ]);
        Usuario::factory()->create([
            'rol' => 'resident',
            'email' => 'portal.exclusivo@example.test',
            'activo' => true,
            'activacion_pendiente' => false,
            'ids_inmuebles' => [$inmueble->id],
        ]);
        Usuario::factory()->create([
            'rol' => 'resident',
            'email' => 'pendiente@example.test',
            'activo' => true,
            'activacion_pendiente' => true,
            'ids_inmuebles' => [$inmueble->id],
        ]);

        $this->actingAs($superusuario)->postJson('/api/communications', [
            'asunto' => 'Asamblea general',
            'cuerpo' => 'Convocatoria oficial.',
            'clase' => 'announcement',
            'ids_inmuebles' => [$inmueble->id],
        ])->assertOk()->assertJsonCount(2, 'deliveries');

        $recipients = Envio::pluck('destinatario')->map(fn (string $email): string => strtolower($email))->all();
        $this->assertEqualsCanonicalizing(['compartido@example.test', 'portal.exclusivo@example.test'], $recipients);

        $this->assertTrue(Configuracion::values()['demo']);
        $this->putJson('/api/settings', [
            'condominium_name' => 'Condominio Operativo',
            'demo' => false,
        ])->assertOk()->assertJsonPath('demo', false);
        $this->assertFalse(Configuracion::values()['demo']);
    }
}

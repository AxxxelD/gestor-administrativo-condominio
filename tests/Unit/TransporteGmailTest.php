<?php

namespace Tests\Unit;

use App\Models\Envio;
use App\Services\ServicioGmail;
use App\Services\ServicioRespaldo;
use App\Services\TransporteGmail;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Mockery;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Tests\TestCase;

class TransporteGmailTest extends TestCase
{
    public function test_builds_google_oauth_url_with_offline_send_scope_and_account_selector(): void
    {
        config([
            'services.gmail.client_id' => 'google-client-id.apps.googleusercontent.com',
            'services.gmail.client_secret' => 'google-secret',
            'services.gmail.redirect' => 'http://127.0.0.1:8000/gmail/callback',
        ]);

        $service = new ServicioGmail;
        $this->assertTrue($service->tieneConfiguracion());
        $url = $service->urlAutorizacion('estado-seguro-123');

        $this->assertStringStartsWith('https://accounts.google.com/o/oauth2/v2/auth?', $url);
        parse_str((string) parse_url($url, PHP_URL_QUERY), $params);
        $this->assertSame('google-client-id.apps.googleusercontent.com', $params['client_id']);
        $this->assertSame('http://127.0.0.1:8000/gmail/callback', $params['redirect_uri']);
        $this->assertSame('code', $params['response_type']);
        $this->assertSame('offline', $params['access_type']);
        $this->assertSame('consent select_account', $params['prompt']);
        $this->assertSame('estado-seguro-123', $params['state']);
        $this->assertStringContainsString('https://www.googleapis.com/auth/gmail.send', $params['scope']);
        $this->assertStringContainsString('https://www.googleapis.com/auth/userinfo.email', $params['scope']);
    }

    public function test_gmail_transport_serializes_full_mime_message_with_reply_to_and_pdf_attachment(): void
    {
        $capturedRaw = '';
        $gmail = Mockery::mock(ServicioGmail::class);
        $gmail->shouldReceive('enviarMensajeOriginal')
            ->once()
            ->withArgs(function (string $raw) use (&$capturedRaw): bool {
                $capturedRaw = $raw;

                return true;
            });

        $transport = new TransporteGmail($gmail);
        $this->assertSame('gmail+api://gmail.googleapis.com', (string) $transport);

        $email = (new Email)
            ->from(new Address('envios@gmail.com', 'Terrazas del Atlántico'))
            ->replyTo(new Address('contacto@terrazas.org', 'Terrazas del Atlántico'))
            ->to('vecino@example.test')
            ->subject('Recibo de pago · TH-01')
            ->html('<p>Abono acreditado</p>')
            ->attach('%PDF-1.4 contenido', 'recibo-1.pdf', 'application/pdf');

        $transport->send($email);

        $this->assertStringContainsString('From: Terrazas del =?utf-8?Q?Atl=C3=A1ntico?= <envios@gmail.com>', $capturedRaw);
        $this->assertStringContainsString('Reply-To: Terrazas del =?utf-8?Q?Atl=C3=A1ntico?= <contacto@terrazas.org>', $capturedRaw);
        $this->assertStringContainsString('application/pdf', $capturedRaw);
        $this->assertStringContainsString('recibo-1.pdf', $capturedRaw);
    }

    public function test_delivery_email_view_distinguishes_receipt_pdf_from_rejected_payment_and_shows_contact_email(): void
    {
        $receiptHtml = view('correos.envio', [
            'delivery' => new Envio([
                'asunto' => 'Recibo de pago · TH-01',
                'cuerpo' => 'Se acreditaron USD 45.00.',
                'clase' => 'payment_report',
                'credito_inmueble_id' => 15,
            ]),
            'nombreCondominio' => 'Terrazas del Atlántico',
            'contactEmail' => 'administracion@terrazas.org',
        ])->render();

        $this->assertStringContainsString('Recibo de pago', $receiptHtml);
        $this->assertStringContainsString('El recibo de pago en formato PDF se adjunta a este correo.', $receiptHtml);
        $this->assertStringContainsString('Contacto y respuestas: administracion@terrazas.org', $receiptHtml);

        $rejectedHtml = view('correos.envio', [
            'delivery' => new Envio([
                'asunto' => 'Pago rechazado · REF-01',
                'cuerpo' => 'Referencia bancaria no encontrada.',
                'clase' => 'payment_report',
                'credito_inmueble_id' => null,
            ]),
            'nombreCondominio' => 'Terrazas del Atlántico',
            'contactEmail' => '',
        ])->render();

        $this->assertStringContainsString('Reporte de pago', $rejectedHtml);
        $this->assertStringNotContainsString('El recibo de pago en formato PDF se adjunta a este correo.', $rejectedHtml);
        $this->assertStringNotContainsString('Contacto y respuestas:', $rejectedHtml);

        $testHtml = view('correos.envio', [
            'delivery' => new Envio([
                'asunto' => 'Prueba de correo',
                'cuerpo' => 'Verificación de envío.',
                'clase' => 'test',
            ]),
            'nombreCondominio' => 'Terrazas del Atlántico',
            'contactEmail' => 'administracion@terrazas.org',
        ])->render();

        $this->assertStringContainsString('Prueba de conexión', $testHtml);
    }

    public function test_trust_proxies_accepts_tailscale_funnel_loopback_https_and_rejects_untrusted_public_spoofing(): void
    {
        $middleware = app(TrustProxies::class);

        $funnelRequest = Request::create('http://127.0.0.1:8000/gmail/callback', 'GET', [], [], [], [
            'REMOTE_ADDR' => '127.0.0.1',
            'HTTP_HOST' => '127.0.0.1:8000',
            'HTTP_X_FORWARDED_FOR' => '190.75.10.25',
            'HTTP_X_FORWARDED_HOST' => 'condominio.tail1234.ts.net',
            'HTTP_X_FORWARDED_PROTO' => 'https',
            'HTTP_X_FORWARDED_PORT' => '443',
        ]);

        $middleware->handle($funnelRequest, function (Request $req): void {
            $this->assertTrue($req->isSecure());
            $this->assertSame('condominio.tail1234.ts.net', $req->getHost());
            $this->assertSame('190.75.10.25', $req->ip());
            $this->assertSame('https://condominio.tail1234.ts.net/gmail/callback', $req->fullUrl());
        });

        $spoofedRequest = Request::create('http://condominio.tail1234.ts.net/api/login', 'POST', [], [], [], [
            'REMOTE_ADDR' => '203.0.113.50',
            'HTTP_X_FORWARDED_FOR' => '1.2.3.4',
            'HTTP_X_FORWARDED_HOST' => 'sitio-falso.evil.test',
            'HTTP_X_FORWARDED_PROTO' => 'https',
        ]);

        $middleware->handle($spoofedRequest, function (Request $req): void {
            $this->assertFalse($req->isSecure());
            $this->assertSame('203.0.113.50', $req->ip());
            $this->assertSame('condominio.tail1234.ts.net', $req->getHost());
        });
    }

    public function test_database_backup_service_resolves_custom_folder_and_mysqldump_binary(): void
    {
        $respaldos = new ServicioRespaldo;
        config(['services.backups.path' => 'C:/Respaldos/Condominio/']);
        $this->assertSame('C:/Respaldos/Condominio', $respaldos->resolverDirectorio());
        $this->assertSame('D:/CopiaExterna', $respaldos->resolverDirectorio('D:/CopiaExterna/'));

        config(['services.backups.mysqldump_binary' => 'C:/MySQL/bin/mysqldump.exe']);
        $this->assertSame('C:/MySQL/bin/mysqldump.exe', $respaldos->localizarMysqldump());
    }
}

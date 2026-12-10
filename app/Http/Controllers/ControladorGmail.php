<?php

namespace App\Http\Controllers;

use App\Models\Configuracion;
use App\Models\Envio;
use App\Models\RegistroAuditoria;
use App\Services\ServicioGmail;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

class ControladorGmail extends Controller
{
    public function guardarCredenciales(Request $request, ServicioGmail $gmail): JsonResponse
    {
        $hasExisting = $gmail->tieneConfiguracion();
        $datos = $request->validate([
            'client_id' => ['required', 'string', 'max:255'],
            'client_secret' => [$hasExisting ? 'nullable' : 'required', 'string', 'max:255'],
        ]);

        try {
            $gmail->saveCredentials($datos['client_id'], $datos['client_secret'] ?? null);
        } catch (TransportExceptionInterface $exception) {
            throw ValidationException::withMessages([
                'client_id' => $exception->getMessage(),
            ]);
        }

        return response()->json([
            'message' => 'Credenciales de Google Cloud guardadas de forma cifrada. Ya puedes pulsar «Conectar cuenta de Gmail».',
            'gmail' => $gmail->status(),
            'mail_mode' => $gmail->transporteActivo(),
        ]);
    }

    public function redirigir(Request $request, ServicioGmail $gmail): RedirectResponse
    {
        if (! $gmail->tieneConfiguracion()) {
            $request->session()->put('gmail_flash', [
                'tipo' => 'error',
                'message' => 'Completa primero la guía de Google Cloud (Client ID y Client Secret) antes de conectar Gmail.',
            ]);

            return redirect()->route('home');
        }

        $state = Str::random(40);
        $redirectUri = $gmail->redirectUri();
        $request->session()->put('gmail_oauth_state', [
            'token' => $state,
            'redirect_uri' => $redirectUri,
            'expires_at' => now()->addMinutes(15)->timestamp,
        ]);

        return redirect()->away($gmail->urlAutorizacion($state, $redirectUri));
    }

    public function completarAutorizacion(Request $request, ServicioGmail $gmail): RedirectResponse
    {
        $stored = $request->session()->pull('gmail_oauth_state');
        if ($request->filled('error')) {
            $request->session()->put('gmail_flash', [
                'tipo' => 'error',
                'message' => 'La autorización en Google fue cancelada o rechazada.',
            ]);

            return redirect()->route('home');
        }

        $expectedToken = is_array($stored) ? (string) ($stored['token'] ?? '') : '';
        $redirectUri = is_array($stored) && ! empty($stored['redirect_uri']) ? (string) $stored['redirect_uri'] : null;
        $expiresAt = is_array($stored) ? (int) ($stored['expires_at'] ?? 0) : 0;
        $receivedState = (string) $request->query('state', '');
        $code = (string) $request->query('code', '');

        if ($expectedToken === '' || $expiresAt < now()->timestamp || ! hash_equals($expectedToken, $receivedState) || $code === '') {
            $request->session()->put('gmail_flash', [
                'tipo' => 'error',
                'message' => 'La sesión de autorización con Google venció o no es válida. Intenta conectar nuevamente.',
            ]);

            return redirect()->route('home');
        }

        try {
            $email = $gmail->conectarConCodigo($code, $request->user()->id, $redirectUri);
            $request->session()->put('gmail_flash', [
                'tipo' => 'notice',
                'message' => 'Cuenta de Gmail conectada ('.$email.'). El envío de correos reales está activo.',
            ]);
        } catch (TransportExceptionInterface $exception) {
            $request->session()->put('gmail_flash', [
                'tipo' => 'error',
                'message' => $exception->getMessage(),
            ]);
        }

        return redirect()->route('home');
    }

    public function desconectar(ServicioGmail $gmail): JsonResponse
    {
        $gmail->disconnect();

        return response()->json([
            'message' => 'Cuenta de Gmail desconectada.',
            'gmail' => $gmail->status(),
            'mail_mode' => $gmail->transporteActivo(),
        ]);
    }

    public function probar(Request $request, ServicioGmail $gmail): JsonResponse
    {
        if ($gmail->usaVistaPrevia()) {
            throw ValidationException::withMessages([
                'destinatario' => 'Conecta primero una cuenta de Gmail o configura un servicio de correo para enviar una prueba real.',
            ]);
        }

        $datos = $request->validate([
            'destinatario' => ['nullable', 'email', 'max:255'],
        ]);

        $ajustes = Configuracion::values();
        $destinatario = $datos['destinatario']
            ?? ($ajustes['contact_email'] !== '' ? $ajustes['contact_email'] : null)
            ?? $gmail->correoConectado()
            ?? $request->user()->email;

        if (! is_string($destinatario) || trim($destinatario) === '') {
            throw ValidationException::withMessages([
                'destinatario' => 'Indica una dirección de correo para recibir el mensaje de prueba.',
            ]);
        }

        $sender = $gmail->correoConectado() ?? (string) config('mail.from.address');
        $replyTo = $ajustes['contact_email'] !== '' ? $ajustes['contact_email'] : $sender;
        $envio = new Envio([
            'destinatario' => $destinatario,
            'asunto' => 'Prueba de correo · '.$ajustes['condominium_name'],
            'cuerpo' => "Este es un mensaje de verificación enviado desde el sistema del condominio.\n\nCuenta emisora: {$sender}\nCorreo de contacto y respuestas: {$replyTo}",
            'clase' => 'test',
        ]);

        try {
            Mail::mailer($gmail->transporteActivo())->send('correos.envio', ['delivery' => $envio], function ($message) use ($envio): void {
                $message->to($envio->destinatario)->subject($envio->asunto);
            });
        } catch (TransportExceptionInterface $exception) {
            throw ValidationException::withMessages([
                'destinatario' => $exception->getMessage(),
            ]);
        }

        RegistroAuditoria::record('gmail_test', $request->user(), ['destinatario' => $destinatario]);

        return response()->json([
            'message' => 'Correo de prueba enviado a '.$destinatario.'. Revisa la bandeja de entrada.',
        ]);
    }
}

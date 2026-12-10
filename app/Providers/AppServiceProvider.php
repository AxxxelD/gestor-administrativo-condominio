<?php

namespace App\Providers;

use App\Models\Configuracion;
use App\Models\Usuario;
use App\Services\ServicioGmail;
use App\Services\TransporteGmail;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\DevCommands;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\View\View as BladeView;
use Symfony\Component\Mime\Address;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Registra los servicios de la aplicación.
     */
    public function register(): void
    {
        //
    }

    /**
     * Inicializa los servicios de la aplicación.
     */
    public function boot(): void
    {
        $trustedProxies = config('app.trusted_proxies');
        if (is_string($trustedProxies) && trim($trustedProxies) !== '') {
            TrustProxies::at(trim($trustedProxies));
        }

        Mail::extend('gmail', fn (): TransporteGmail => new TransporteGmail($this->app->make(ServicioGmail::class)));

        View::composer('app', function (BladeView $view): void {
            $view->with('nombreCondominio', Configuracion::nombreCondominio());
        });

        View::composer('correos.envio', function (BladeView $view): void {
            $datos = $view->getData();
            if (array_key_exists('nombreCondominio', $datos) && array_key_exists('contactEmail', $datos)) {
                return;
            }
            $valores = Configuracion::values();
            $view->with('nombreCondominio', $datos['nombreCondominio'] ?? $valores['condominium_name'])
                ->with('contactEmail', $datos['contactEmail'] ?? $valores['contact_email']);
        });

        Event::listen(MessageSending::class, function (MessageSending $event): void {
            $valores = Configuracion::values();
            $name = (string) $valores['condominium_name'];
            $contactEmail = trim((string) ($valores['contact_email'] ?? ''));
            $gmail = $this->app->make(ServicioGmail::class);
            $mailer = (string) ($event->data['mailer'] ?? $gmail->transporteActivo());
            $correoConectado = $mailer === 'gmail' ? $gmail->correoConectado() : null;
            $existingFrom = $event->message->getFrom()[0] ?? null;
            $currentAddress = $existingFrom?->getAddress() ?? (string) config('mail.from.address');

            if ($correoConectado !== null && $correoConectado !== '') {
                $fromAddress = $correoConectado;
            } elseif ($currentAddress === 'hello@example.com' && $contactEmail !== '') {
                $fromAddress = $contactEmail;
            } else {
                $fromAddress = $currentAddress;
            }

            if ($fromAddress !== '') {
                $event->message->from(new Address($fromAddress, $name));
            }

            if ($contactEmail !== '') {
                $event->message->replyTo(new Address($contactEmail, $name));
            }
        });

        ResetPassword::toMailUsing(function (Usuario $usuario, string $token): MailMessage {
            $subject = $usuario->activacion_pendiente ? 'Activa tu cuenta del condominio' : 'Recupera tu acceso al condominio';
            $url = url('/acceso').'#'.http_build_query(['token' => $token, 'email' => $usuario->email]);
            $valores = Configuracion::values();

            return (new MailMessage)
                ->mailer($this->app->make(ServicioGmail::class)->transporteActivo())
                ->subject($subject)
                ->greeting('Hola, '.$usuario->nombre)
                ->markdown('correos.acceso', [
                    'nombreCondominio' => $valores['condominium_name'],
                    'contactEmail' => $valores['contact_email'],
                ])
                ->line('Abre el enlace para confirmar tu correo y elegir una contraseña privada.')
                ->action('Elegir mi contraseña', $url)
                ->line('El enlace es de un solo uso y vence en '.config('auth.passwords.users.expire').' minutos. Si no solicitaste el acceso, puedes ignorar este correo.');
        });

        if ($this->app->runningInConsole()) {
            DevCommands::withoutDefaultCommands();
            DevCommands::register('node iniciar-desarrollo.mjs', 'condominio');
        }
    }
}

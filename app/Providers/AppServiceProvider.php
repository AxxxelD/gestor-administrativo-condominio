<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\DevCommands;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\ServiceProvider;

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
        ResetPassword::toMailUsing(function (User $user, string $token): MailMessage {
            $subject = $user->activation_pending ? 'Activa tu cuenta del condominio' : 'Recupera tu acceso al condominio';
            $url = rtrim(config('app.url'), '/').'/acceso#'.http_build_query(['token' => $token, 'email' => $user->email]);

            return (new MailMessage)->subject($subject)->greeting('Hola, '.$user->name)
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

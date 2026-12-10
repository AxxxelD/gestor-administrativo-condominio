<?php

namespace App\Services;

use App\Models\Usuario;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

class ServicioInvitaciones
{
    public function __construct(private ServicioGmail $gmail) {}

    /** @return array{message: string, invitation_url?: string} */
    public function invite(Usuario $usuario): array
    {
        if (! $usuario->activo) {
            return ['message' => 'Cuenta guardada. Habilítala para emitir la invitación.'];
        }
        if ($usuario->rol === 'resident') {
            if ($usuario->email !== null) {
                Password::deleteToken($usuario);
            }
            $token = Str::random(64);
            $usuario->forceFill(['email' => null, 'huella_invitacion' => hash('sha256', $token), 'vencimiento_invitacion' => now()->addHours(72)])->save();

            return ['message' => 'Entrega este enlace por un canal privado al residente identificado de este TH. Vence en 72 horas.',
                'invitation_url' => url('/acceso').'#'.http_build_query(['invitacion' => $token])];
        }
        if (! $this->correoDisponible()) {
            return ['message' => 'Cuenta pendiente. Configura el envío de correo y pulsa Reenviar invitación.'];
        }
        $this->enviarEnlace($usuario->email);

        return ['message' => 'Revisa el correo asignado para definir la contraseña. El enlace vence en una hora.'];
    }

    public function correoDisponible(): bool
    {
        return $this->enviaDeFormaPrivada($this->gmail->transporteActivo());
    }

    /** @param list<string> $parents */
    private function enviaDeFormaPrivada(string $name, array $parents = []): bool
    {
        $mailer = config('mail.mailers.'.$name, []);
        if (in_array($name, $parents, true) || in_array($mailer['transport'] ?? null, [null, 'log', 'array'], true)) {
            return false;
        }
        foreach ($mailer['mailers'] ?? [] as $child) {
            if (! $this->enviaDeFormaPrivada($child, [...$parents, $name])) {
                return false;
            }
        }

        return true;
    }

    public function enviarEnlace(string $email): void
    {
        try {
            Password::sendResetLink(['email' => $email, 'activo' => true]);
        } catch (TransportExceptionInterface) {
            throw ValidationException::withMessages(['email' => 'El servicio de correo no pudo entregar el enlace. Intenta más tarde.']);
        }
    }
}

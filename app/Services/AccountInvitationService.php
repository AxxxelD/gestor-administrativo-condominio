<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Illuminate\Validation\ValidationException;

class AccountInvitationService
{
    /** @return array{message: string, invitation_url?: string} */
    public function invite(User $user): array
    {
        if (! $user->active) {
            return ['message' => 'Cuenta guardada. Habilítala para emitir la invitación.'];
        }
        if ($user->role === 'resident') {
            if ($user->email !== null) {
                Password::deleteToken($user);
            }
            $token = Str::random(64);
            $user->forceFill(['email' => null, 'invitation_hash' => hash('sha256', $token), 'invitation_expires_at' => now()->addHours(72)])->save();

            return ['message' => 'Entrega este enlace por un canal privado al residente identificado de este TH. Vence en 72 horas.',
                'invitation_url' => rtrim(config('app.url'), '/').'/acceso#'.http_build_query(['invitacion' => $token])];
        }
        if (! $this->mailAvailable()) {
            return ['message' => 'Cuenta pendiente. Configura el envío de correo y pulsa Reenviar invitación.'];
        }
        $this->sendLink($user->email);

        return ['message' => 'Revisa el correo asignado para definir la contraseña. El enlace vence en una hora.'];
    }

    public function mailAvailable(): bool
    {
        return $this->deliversPrivately(config('mail.default'));
    }

    /** @param list<string> $parents */
    private function deliversPrivately(string $name, array $parents = []): bool
    {
        $mailer = config('mail.mailers.'.$name, []);
        if (in_array($name, $parents, true) || in_array($mailer['transport'] ?? null, [null, 'log', 'array'], true)) {
            return false;
        }
        foreach ($mailer['mailers'] ?? [] as $child) {
            if (! $this->deliversPrivately($child, [...$parents, $name])) {
                return false;
            }
        }

        return true;
    }

    public function sendLink(string $email): void
    {
        try {
            Password::sendResetLink(['email' => $email, 'active' => true]);
        } catch (TransportExceptionInterface) {
            throw ValidationException::withMessages(['email' => 'El servicio de correo no pudo entregar el enlace. Intenta más tarde.']);
        }
    }
}

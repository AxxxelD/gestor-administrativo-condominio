<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\AccountInvitationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AccountAccessController extends Controller
{
    public function claim(Request $request, AccountInvitationService $invitations): JsonResponse
    {
        $data = $request->validate(['invitation' => ['required', 'string', 'size:64'], 'email' => ['required', 'email', 'max:255']]);
        $email = Str::lower($data['email']);
        DB::transaction(function () use ($data, $email, $invitations): void {
            $user = User::where('invitation_hash', hash('sha256', $data['invitation']))->where('role', 'resident')
                ->where('active', true)->where('activation_pending', true)->where('invitation_expires_at', '>', now())->lockForUpdate()->first();
            if (! $user) {
                throw ValidationException::withMessages(['invitation' => 'La invitación venció o ya se utilizó. Solicita una nueva a la administración.']);
            }
            abort_unless($invitations->mailAvailable(), 503, 'La administración debe configurar el correo para confirmar tu dirección. Conserva tu invitación.');
            validator(['email' => $email], ['email' => 'unique:users,email'])->validate();
            $user->forceFill(['email' => $email, 'invitation_hash' => null, 'invitation_expires_at' => null])->save();
            $invitations->sendLink($email);
        });

        return response()->json(['message' => 'Revisa tu correo para confirmar la dirección y elegir tu contraseña.']);
    }

    public function recover(Request $request, AccountInvitationService $invitations): JsonResponse
    {
        $data = $request->validate(['email' => ['required', 'email', 'max:255']]);
        abort_unless($invitations->mailAvailable(), 503, 'La recuperación requiere que la administración configure el envío de correo.');
        $invitations->sendLink(Str::lower($data['email']));

        return response()->json(['message' => 'Si tu cuenta está habilitada, recibirás un enlace en tu correo.']);
    }

    public function password(Request $request): JsonResponse
    {
        $data = $request->validate(['email' => ['required', 'email', 'max:255'], 'token' => ['required', 'string', 'size:64'],
            'password' => ['required', 'string', 'min:12', 'max:72', 'confirmed']]);
        $data['email'] = Str::lower($data['email']);
        DB::transaction(function () use ($data): void {
            User::where('email', $data['email'])->lockForUpdate()->first();
            $status = Password::reset($data + ['active' => true], function (User $user, string $password): void {
                $user->forceFill(['password' => $password, 'activation_pending' => false, 'email_verified_at' => now(),
                    'invitation_hash' => null, 'invitation_expires_at' => null, 'remember_token' => Str::random(60)])->save();
                if (config('session.driver') === 'database') {
                    DB::connection(config('session.connection'))->table(config('session.table'))->where('user_id', $user->id)->delete();
                }
            });
            if ($status !== Password::PASSWORD_RESET) {
                throw ValidationException::withMessages(['token' => 'El enlace venció o ya fue utilizado. Solicita otro desde el inicio de sesión.']);
            }
        });

        return response()->json(['message' => 'Tu contraseña está guardada. Ya puedes iniciar sesión.']);
    }
}

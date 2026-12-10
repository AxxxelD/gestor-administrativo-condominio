<?php

namespace App\Http\Controllers;

use App\Models\Usuario;
use App\Services\ServicioInvitaciones;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ControladorAccesoCuenta extends Controller
{
    private const NEW_PASSWORD = ['required', 'string', 'min:12', 'max:72', 'confirmed'];

    public function activar(Request $request, ServicioInvitaciones $invitaciones): JsonResponse
    {
        $datos = $request->validate(['invitation' => ['required', 'string', 'size:64'], 'email' => ['required', 'email', 'max:255']]);
        $email = Str::lower($datos['email']);
        DB::transaction(function () use ($datos, $email, $invitaciones): void {
            $usuario = Usuario::where('huella_invitacion', hash('sha256', $datos['invitation']))->where('rol', 'resident')
                ->where('activo', true)->where('activacion_pendiente', true)->where('vencimiento_invitacion', '>', now())->lockForUpdate()->first();
            if (! $usuario) {
                throw ValidationException::withMessages(['invitation' => 'La invitación venció o ya se utilizó. Solicita una nueva a la administración.']);
            }
            abort_unless($invitaciones->correoDisponible(), 503, 'La administración debe configurar el correo para confirmar tu dirección. Conserva tu invitación.');
            validator(['email' => $email], ['email' => 'unique:usuarios,email'])->validate();
            $usuario->forceFill(['email' => $email, 'huella_invitacion' => null, 'vencimiento_invitacion' => null])->save();
            $invitaciones->enviarEnlace($email);
        });

        return response()->json(['message' => 'Revisa tu correo para confirmar la dirección y elegir tu contraseña.']);
    }

    public function recuperar(Request $request, ServicioInvitaciones $invitaciones): JsonResponse
    {
        $datos = $request->validate(['email' => ['required', 'email', 'max:255']]);
        abort_unless($invitaciones->correoDisponible(), 503, 'La recuperación requiere que la administración configure el envío de correo.');
        $invitaciones->enviarEnlace(Str::lower($datos['email']));

        return response()->json(['message' => 'Si tu cuenta está habilitada, recibirás un enlace en tu correo.']);
    }

    public function establecerClave(Request $request): JsonResponse
    {
        $datos = $request->validate(['email' => ['required', 'email', 'max:255'], 'token' => ['required', 'string', 'size:64'],
            'password' => self::NEW_PASSWORD]);
        $datos['email'] = Str::lower($datos['email']);
        DB::transaction(function () use ($datos): void {
            Usuario::where('email', $datos['email'])->lockForUpdate()->first();
            $status = Password::reset($datos + ['activo' => true], function (Usuario $usuario, string $password): void {
                $usuario->forceFill(['activacion_pendiente' => false, 'email_verified_at' => now(),
                    'huella_invitacion' => null, 'vencimiento_invitacion' => null]);
                $this->reemplazarClave($usuario, $password);
            });
            if ($status !== Password::PASSWORD_RESET) {
                throw ValidationException::withMessages(['token' => 'El enlace venció o ya fue utilizado. Solicita otro desde el inicio de sesión.']);
            }
        });

        return response()->json(['message' => 'Tu contraseña está guardada. Ya puedes iniciar sesión.']);
    }

    public function cambiarClave(Request $request): JsonResponse
    {
        $datos = $request->validate(['current_password' => ['required', 'string'], 'password' => [...self::NEW_PASSWORD, 'different:current_password']]);
        DB::transaction(function () use ($request, $datos): void {
            $usuario = Usuario::lockForUpdate()->findOrFail($request->user()->id);
            if (! Hash::check($datos['current_password'], $usuario->password)) {
                throw ValidationException::withMessages(['current_password' => 'La contraseña actual es incorrecta.']);
            }
            $this->reemplazarClave($usuario, $datos['password']);
            Password::deleteToken($usuario);
        });
        Auth::guard('web')->logoutCurrentDevice();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json(['message' => 'Contraseña actualizada. Inicia sesión con tu nueva contraseña.', 'csrf_token' => csrf_token()]);
    }

    private function reemplazarClave(Usuario $usuario, #[\SensitiveParameter] string $password): void
    {
        if (config('hashing.driver') === 'bcrypt' && strlen($password) > 72) {
            throw ValidationException::withMessages(['password' => 'La contraseña supera los 72 bytes permitidos. Usa menos caracteres.']);
        }
        $usuario->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();
        if (config('session.driver') === 'database') {
            DB::connection(config('session.connection'))->table(config('session.table'))->where('user_id', $usuario->id)->delete();
        }
    }
}

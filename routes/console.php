<?php

use App\Models\Configuracion;
use App\Models\RegistroAuditoria;
use App\Models\ReportePago;
use App\Models\Usuario;
use App\Services\ServicioRespaldo;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('payments:prune-proofs', function (): int {
    $disk = Storage::disk('local');
    $failed = 0;
    $expired = ReportePago::whereIn('estado', ['approved', 'rejected'])->whereNull('fecha_eliminacion_comprobante')->where('vencimiento_comprobante', '<=', now());
    foreach ($expired->lazyById() as $reporte) {
        if (! $disk->delete($reporte->ruta_comprobante)) {
            $this->error('No se pudo retirar la captura del reporte '.$reporte->id);
            $failed++;

            continue;
        }
        $reporte->update(['fecha_eliminacion_comprobante' => now()]);
    }

    return $failed ? 1 : 0;
})->purpose('Retirar las capturas tres meses después de la decisión del pago');

Artisan::command('condominio:superusuario {email} {--nombre=} {--condominio=} {--clave=} {--regenerar-clave}', function (): int {
    $email = Str::lower(trim((string) $this->argument('email')));
    $nombreIndicado = $this->option('nombre');
    $nombreCondominio = $this->option('condominio');
    $claveIndicada = $this->option('clave');
    $regenerate = (bool) $this->option('regenerar-clave');

    $validation = Validator::make(
        [
            'email' => $email,
            'password' => $claveIndicada,
            'condominium' => $nombreCondominio,
        ],
        [
            'email' => ['required', 'email', 'max:255'],
            'password' => ['nullable', 'string', 'min:12', 'max:72'],
            'condominium' => ['nullable', 'string', 'max:150'],
        ],
    );

    if ($validation->fails()) {
        foreach ($validation->errors()->all() as $error) {
            $this->error($error);
        }

        return 1;
    }

    if (is_string($claveIndicada) && config('hashing.driver') === 'bcrypt' && strlen($claveIndicada) > 72) {
        $this->error('La contraseña supera los 72 bytes permitidos. Usa menos caracteres.');

        return 1;
    }

    $generatedPassword = null;
    $created = false;

    $usuario = DB::transaction(function () use ($email, $nombreIndicado, $nombreCondominio, $claveIndicada, $regenerate, &$generatedPassword, &$created): Usuario {
        $existing = Usuario::where('email', $email)->lockForUpdate()->first();
        $created = $existing === null;
        $needsPassword = is_string($claveIndicada) && $claveIndicada !== ''
            || $regenerate
            || $existing === null
            || $existing->activacion_pendiente;

        if ($needsPassword) {
            $generatedPassword = is_string($claveIndicada) && $claveIndicada !== ''
                ? null
                : Str::random(20);
        }

        $plainPassword = is_string($claveIndicada) && $claveIndicada !== ''
            ? $claveIndicada
            : $generatedPassword;

        $name = is_string($nombreIndicado) && trim($nombreIndicado) !== ''
            ? trim($nombreIndicado)
            : ($existing?->nombre ?: 'Superusuario');

        $usuario = $existing ?? new Usuario(['email' => $email]);
        $attributes = [
            'nombre' => $name,
            'email' => $email,
            'rol' => 'superuser',
            'activo' => true,
            'activacion_pendiente' => false,
            'email_verified_at' => $existing?->email_verified_at ?? now(),
            'huella_invitacion' => null,
            'vencimiento_invitacion' => null,
        ];
        if ($plainPassword !== null) {
            $attributes['password'] = $plainPassword;
            $attributes['remember_token'] = Str::random(60);
        }

        $usuario->forceFill($attributes)->save();
        RegistroAuditoria::record($created ? 'create' : 'update', $usuario, ['rol' => 'superuser', 'activo' => true, 'fuente' => 'console']);

        if (is_string($nombreCondominio) && trim($nombreCondominio) !== '') {
            $nameSetting = Configuracion::updateOrCreate(['clave_configuracion' => 'condominium_name'], ['valor' => trim($nombreCondominio)]);
            $demoSetting = Configuracion::updateOrCreate(['clave_configuracion' => 'demo'], ['valor' => false]);
            RegistroAuditoria::record('settings', $nameSetting, ['clave_configuracion' => 'condominium_name']);
            RegistroAuditoria::record('settings', $demoSetting, ['clave_configuracion' => 'demo']);
        }

        return $usuario;
    });

    $this->info(($created ? 'Superusuario creado: ' : 'Superusuario actualizado: ').$usuario->email.' ('.$usuario->nombre.')');
    if ($generatedPassword !== null) {
        $this->warn('Contraseña inicial generada (guárdala en un lugar privado): '.$generatedPassword);
    }

    return 0;
})->purpose('Crear o habilitar una cuenta de superusuario para producción sin datos de demostración');

Artisan::command('condominio:respaldar {--carpeta=} {--retencion=}', function (ServicioRespaldo $respaldos): int {
    $folder = $this->option('carpeta');
    $retention = $this->option('retencion');
    $diasRetencion = is_numeric($retention) ? (int) $retention : null;

    try {
        $result = $respaldos->crearRespaldo(is_string($folder) ? $folder : null, $diasRetencion);
    } catch (Throwable $exception) {
        $this->error('Error al generar el respaldo: '.$exception->getMessage());

        return 1;
    }

    $tamanoKb = number_format($result['size_bytes'] / 1024, 1, ',', '.');
    $this->info("Respaldo completado: {$result['path']} ({$tamanoKb} KB, {$result['files_included']} comprobantes adjuntos, {$result['pruned']} respaldos antiguos retirados).");

    return 0;
})->purpose('Generar respaldo comprimido de MySQL y comprobantes con limpieza automática');

Schedule::command('payments:prune-proofs')->everyFiveMinutes()->withoutOverlapping(15);
Schedule::command('condominio:respaldar')->dailyAt('02:30')->withoutOverlapping(30);

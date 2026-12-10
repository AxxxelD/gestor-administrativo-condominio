<?php

namespace App\Jobs;

use App\Http\Controllers\ControladorDocumentos;
use App\Models\Cargo;
use App\Models\Configuracion;
use App\Models\CreditoInmueble;
use App\Models\Envio;
use App\Services\ServicioGmail;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;

class SendCondominiumEmail implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 60;

    public function __construct(public int $deliveryId) {}

    /**
     * Ejecuta el trabajo de envío de correo.
     */
    public function handle(?ServicioGmail $gmail = null): void
    {
        $gmail ??= app(ServicioGmail::class);
        $claimed = Envio::whereKey($this->deliveryId)->whereIn('estado', ['queued', 'failed'])->update(['estado' => 'sending']);
        if (! $claimed) {
            return;
        }
        $envio = Envio::findOrFail($this->deliveryId);
        if ($gmail->usaVistaPrevia()) {
            $envio->update(['estado' => 'preview']);

            return;
        }
        try {
            $pdf = null;
            $nombreArchivo = 'aviso-'.$envio->cargo_id.'.pdf';
            if ($envio->cargo_id) {
                $pdf = Pdf::loadView('documentos.aviso', ControladorDocumentos::datosDelCargo(Cargo::findOrFail($envio->cargo_id)))->setPaper('a4')->output();
            } elseif ($envio->credito_inmueble_id) {
                $credito = CreditoInmueble::with('property', 'payment')->findOrFail($envio->credito_inmueble_id);
                $pdf = Pdf::loadView('documentos.recibo', ['credit' => $credito, 'settings' => Configuracion::values()])->setPaper('a4')->output();
                $nombreArchivo = 'recibo-'.$credito->id.'.pdf';
            }
            Mail::mailer($gmail->transporteActivo())->send('correos.envio', ['delivery' => $envio], function ($message) use ($envio, $pdf, $nombreArchivo): void {
                $message->to($envio->destinatario)->subject($envio->asunto);
                if ($pdf !== null) {
                    $message->attachData($pdf, $nombreArchivo, ['mime' => 'application/pdf']);
                }
            });
            $envio->update(['estado' => 'sent', 'fecha_envio' => now(), 'error' => null]);
        } catch (\Throwable $exception) {
            $envio->update(['estado' => 'failed', 'error' => 'El proveedor no confirmó el envío. Revisa la configuración y el registro del servidor.']);
            throw $exception;
        }
    }
}

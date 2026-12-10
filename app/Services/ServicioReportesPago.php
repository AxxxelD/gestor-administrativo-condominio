<?php

namespace App\Services;

use App\Jobs\SendCondominiumEmail;
use App\Models\CreditoInmueble;
use App\Models\Envio;
use App\Models\Pago;
use App\Models\Persona;
use App\Models\Usuario;

class ServicioReportesPago
{
    public function __construct(private ServicioGmail $gmail) {}

    public function notificarInmuebles(Pago $pago, int $idResponsable): void
    {
        foreach ($pago->credits as $credito) {
            $ocupantes = $credito->property->occupancies()->whereIn('vinculo', ['owner', 'tenant'])
                ->whereDate('fecha_inicio', '<=', today())->where(fn ($query) => $query->whereNull('fecha_fin')->orWhereDate('fecha_fin', '>=', today()))->pluck('persona_id');
            $emails = Persona::whereIn('id', $ocupantes)->whereNotNull('email')->pluck('email')
                ->merge(Usuario::where('rol', 'resident')->where('activo', true)->where('activacion_pendiente', false)->whereJsonContains('ids_inmuebles', (int) $credito->inmueble_id)->pluck('email'));
            foreach ($emails->filter()->unique(fn (string $email): string => strtolower($email)) as $email) {
                $this->receipt($email, $credito, $idResponsable);
            }
        }
    }

    public function receipt(string $email, CreditoInmueble $credito, int $idResponsable): void
    {
        $pago = $credito->payment;
        $this->send($email, 'Recibo de pago · '.$credito->property->codigo,
            'Se acreditaron USD '.Dinero::format($credito->importe_centavos_usd).' a '.$credito->property->codigo.' por la transferencia del '.$pago->fecha_pago->format('d/m/Y').' con referencia '.$pago->referencia.'. Encontrarás el recibo adjunto.',
            $idResponsable, $credito);
    }

    public function send(string $email, string $subject, string $body, int $idResponsable, ?CreditoInmueble $credito = null): void
    {
        $preview = $this->gmail->usaVistaPrevia();
        $envio = Envio::create(['destinatario' => $email, 'asunto' => $subject, 'cuerpo' => $body,
            'clase' => 'payment_report', 'credito_inmueble_id' => $credito?->id, 'creado_por' => $idResponsable, 'estado' => $preview ? 'preview' : 'queued']);
        if (! $preview) {
            SendCondominiumEmail::dispatch($envio->id)->afterCommit();
        }
    }
}

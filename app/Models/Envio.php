<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Envio extends Model
{
    protected $table = 'envios';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['fecha_envio' => 'datetime'];
    }

    public function cuerpoMensaje(): string
    {
        if ($this->clase !== 'notice') {
            return $this->cuerpo;
        }

        // Los avisos preparados con la plantilla anterior ya incluían la firma del condominio.
        $oldTemplate = '~\A(Estimado vecino:\R\RAdjuntamos el aviso de cobro correspondiente a [^\r\n]+\. El pago se realiza en bolívares a la tasa BCV del día de la transferencia\.)\R\RAdministración (?:· [^\r\n]+|del Sector C)\z~u';

        return preg_replace($oldTemplate, '$1', $this->cuerpo) ?? $this->cuerpo;
    }
}

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const COLUMNAS = [
        'configuraciones' => [
            'key' => 'clave_configuracion',
            'value' => 'valor',
        ],
        'inmuebles' => [
            'active' => 'activo',
            'code' => 'codigo',
            'occupancy_status' => 'estado_ocupacion',
            'opening_date' => 'fecha_apertura',
        ],
        'ocupaciones' => [
            'property_id' => 'inmueble_id',
            'person_id' => 'persona_id',
            'relationship' => 'vinculo',
            'starts_on' => 'fecha_inicio',
            'ends_on' => 'fecha_fin',
            'payment_responsible' => 'responsable_pago',
        ],
        'personas' => [
            'name' => 'nombre',
            'identity_number' => 'numero_identidad',
            'phone' => 'telefono',
        ],
        'creditos_inmueble' => [
            'kind' => 'clase',
            'status' => 'estado',
            'property_id' => 'inmueble_id',
            'payment_id' => 'pago_id',
            'amount_usd_cents' => 'importe_centavos_usd',
            'credited_on' => 'fecha_abono',
            'created_by' => 'creado_por',
        ],
        'cargos' => [
            'kind' => 'clase',
            'description' => 'descripcion',
            'property_id' => 'inmueble_id',
            'financial_period_id' => 'periodo_financiero_id',
            'charged_on' => 'fecha_cargo',
            'due_on' => 'fecha_vencimiento',
            'principal_usd_cents' => 'capital_centavos_usd',
            'reserve_usd_cents' => 'reserva_centavos_usd',
            'provision_usd_cents' => 'provision_centavos_usd',
            'created_by' => 'creado_por',
            'document_snapshot' => 'copia_documento',
        ],
        'pagos' => [
            'status' => 'estado',
            'reference' => 'referencia',
            'bank_account_id' => 'cuenta_bancaria_id',
            'paid_on' => 'fecha_pago',
            'amount_bs_cents' => 'importe_centimos_bs',
            'rate_micros' => 'tasa_millonesimas',
            'amount_usd_cents' => 'importe_centavos_usd',
            'idempotency_key' => 'clave_idempotencia',
            'request_hash' => 'huella_solicitud',
            'created_by' => 'creado_por',
            'voided_by' => 'anulado_por',
            'voided_at' => 'fecha_anulacion',
            'void_reason' => 'motivo_anulacion',
            'rate_source' => 'fuente_tasa',
            'rate_reference_date' => 'fecha_referencia_tasa',
        ],
        'reportes_pago' => [
            'status' => 'estado',
            'reference' => 'referencia',
            'reason' => 'motivo',
            'submitted_by' => 'reportado_por',
            'property_id' => 'inmueble_id',
            'bank_account_id' => 'cuenta_bancaria_id',
            'paid_on' => 'fecha_pago',
            'amount_bs_cents' => 'importe_centimos_bs',
            'rate_micros' => 'tasa_millonesimas',
            'rate_source' => 'fuente_tasa',
            'rate_reference_date' => 'fecha_referencia_tasa',
            'amount_usd_cents' => 'importe_centavos_usd',
            'proof_path' => 'ruta_comprobante',
            'reviewed_by' => 'revisado_por',
            'reviewed_at' => 'fecha_revision',
            'payment_id' => 'pago_id',
            'proof_expires_at' => 'vencimiento_comprobante',
            'proof_deleted_at' => 'fecha_eliminacion_comprobante',
        ],
        'aplicaciones_credito' => [
            'property_credit_id' => 'credito_inmueble_id',
            'charge_id' => 'cargo_id',
            'principal_usd_cents' => 'capital_centavos_usd',
            'reserve_usd_cents' => 'reserva_centavos_usd',
            'provision_usd_cents' => 'provision_centavos_usd',
            'applied_on' => 'fecha_aplicacion',
            'voided_at' => 'fecha_anulacion',
        ],
        'periodos_financieros' => [
            'month' => 'mes',
            'status' => 'estado',
            'reserve_basis_points' => 'reserva_puntos_basicos',
            'due_on' => 'fecha_vencimiento',
            'net_usd_cents' => 'neto_centavos_usd',
            'reserve_usd_cents' => 'reserva_centavos_usd',
            'total_usd_cents' => 'total_centavos_usd',
            'unit_charge_usd_cents' => 'cuota_unitaria_centavos_usd',
            'rounding_adjustment_usd_cents' => 'ajuste_redondeo_centavos_usd',
            'items_snapshot' => 'copia_partidas',
            'issued_at' => 'fecha_emision',
            'issued_by' => 'emitido_por',
        ],
        'partidas_periodo' => [
            'category' => 'categoria',
            'description' => 'descripcion',
            'financial_period_id' => 'periodo_financiero_id',
            'amount_usd_cents' => 'importe_centavos_usd',
            'is_provision' => 'es_provision',
            'expense_template_id' => 'plantilla_gasto_id',
            'attachment_path' => 'ruta_adjunto',
            'attachment_name' => 'nombre_adjunto',
            'service_date' => 'fecha_servicio',
        ],
        'cuentas_bancarias' => [
            'name' => 'nombre',
            'active' => 'activo',
            'opening_balance_bs_cents' => 'saldo_inicial_centimos_bs',
            'opening_date' => 'fecha_apertura',
        ],
        'gastos' => [
            'status' => 'estado',
            'description' => 'descripcion',
            'fund' => 'fondo',
            'reference' => 'referencia',
            'bank_account_id' => 'cuenta_bancaria_id',
            'period_item_id' => 'partida_periodo_id',
            'paid_on' => 'fecha_pago',
            'amount_bs_cents' => 'importe_centimos_bs',
            'rate_micros' => 'tasa_millonesimas',
            'amount_usd_cents' => 'importe_centavos_usd',
            'idempotency_key' => 'clave_idempotencia',
            'request_hash' => 'huella_solicitud',
            'created_by' => 'creado_por',
            'voided_by' => 'anulado_por',
            'voided_at' => 'fecha_anulacion',
            'void_reason' => 'motivo_anulacion',
            'rate_source' => 'fuente_tasa',
            'rate_reference_date' => 'fecha_referencia_tasa',
        ],
        'plantillas_gasto' => [
            'active' => 'activo',
            'description' => 'descripcion',
            'category' => 'categoria',
            'recurring' => 'recurrente',
            'amount_usd_cents' => 'importe_centavos_usd',
            'is_provision' => 'es_provision',
        ],
        'aperturas_fondo' => [
            'type' => 'tipo',
            'date' => 'fecha',
            'amount_usd_cents' => 'importe_centavos_usd',
            'actor_id' => 'responsable_id',
        ],
        'usos_fondo' => [
            'type' => 'tipo',
            'financial_period_id' => 'periodo_financiero_id',
            'period_item_id' => 'partida_periodo_id',
            'amount_usd_cents' => 'importe_centavos_usd',
            'used_on' => 'fecha_uso',
            'actor_id' => 'responsable_id',
        ],
        'tasas_cambio' => [
            'date' => 'fecha',
            'source' => 'fuente',
            'reason' => 'motivo',
            'rate_micros' => 'tasa_millonesimas',
            'reference_date' => 'fecha_referencia',
            'fetched_at' => 'fecha_consulta',
            'created_by' => 'creado_por',
        ],
        'envios' => [
            'subject' => 'asunto',
            'body' => 'cuerpo',
            'kind' => 'clase',
            'status' => 'estado',
            'recipient' => 'destinatario',
            'charge_id' => 'cargo_id',
            'sent_at' => 'fecha_envio',
            'created_by' => 'creado_por',
            'property_credit_id' => 'credito_inmueble_id',
        ],
        'registros_auditoria' => [
            'user_id' => 'usuario_id',
            'action' => 'accion',
            'entity' => 'entidad',
            'details' => 'detalles',
            'entity_id' => 'entidad_id',
        ],
        'usuarios' => [
            'name' => 'nombre',
            'active' => 'activo',
            'role' => 'rol',
            'permissions' => 'permisos',
            'property_ids' => 'ids_inmuebles',
            'manages_administrators' => 'gestiona_administradores',
            'activation_pending' => 'activacion_pendiente',
            'invitation_hash' => 'huella_invitacion',
            'invitation_expires_at' => 'vencimiento_invitacion',
        ],
    ];

    public function up(): void
    {
        $this->renombrar(false);
    }

    public function down(): void
    {
        $this->renombrar(true);
    }

    private function renombrar(bool $revertir): void
    {
        foreach (self::COLUMNAS as $tabla => $columnas) {
            $existentes = Schema::getColumnListing($tabla);
            foreach (($revertir ? array_flip($columnas) : $columnas) as $origen => $destino) {
                $tieneOrigen = in_array($origen, $existentes, true);
                $tieneDestino = in_array($destino, $existentes, true);
                if ($tieneOrigen === $tieneDestino) {
                    throw new RuntimeException("Esquema inesperado en {$tabla}: {$origen}, {$destino}.");
                }
                if ($tieneOrigen) {
                    Schema::table($tabla, function (Blueprint $estructura) use ($origen, $destino): void {
                        $estructura->renameColumn($origen, $destino);
                    });
                }
            }
        }
    }
};

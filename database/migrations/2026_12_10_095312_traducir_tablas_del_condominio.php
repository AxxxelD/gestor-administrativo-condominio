<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLAS = [
        'properties' => 'inmuebles',
        'occupancies' => 'ocupaciones',
        'people' => 'personas',
        'property_credits' => 'creditos_inmueble',
        'charges' => 'cargos',
        'payments' => 'pagos',
        'payment_submissions' => 'reportes_pago',
        'allocations' => 'aplicaciones_credito',
        'financial_periods' => 'periodos_financieros',
        'period_items' => 'partidas_periodo',
        'bank_accounts' => 'cuentas_bancarias',
        'expenses' => 'gastos',
        'expense_templates' => 'plantillas_gasto',
        'fund_openings' => 'aperturas_fondo',
        'fund_uses' => 'usos_fondo',
        'exchange_rates' => 'tasas_cambio',
        'deliveries' => 'envios',
        'audit_logs' => 'registros_auditoria',
        'settings' => 'configuraciones',
        'users' => 'usuarios',
    ];

    public function up(): void
    {
        $this->renombrar(self::TABLAS);
    }

    public function down(): void
    {
        $this->renombrar(array_flip(self::TABLAS));
    }

    /** @param array<string, string> $tablas */
    private function renombrar(array $tablas): void
    {
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            $gramatica = DB::connection()->getQueryGrammar();
            $pares = [];
            foreach ($tablas as $origen => $destino) {
                $pares[] = $gramatica->wrapTable($origen).' TO '.$gramatica->wrapTable($destino);
            }
            DB::statement('RENAME TABLE '.implode(', ', $pares));

            return;
        }

        DB::transaction(function () use ($tablas): void {
            foreach ($tablas as $origen => $destino) {
                Schema::rename($origen, $destino);
            }
        });
    }
};

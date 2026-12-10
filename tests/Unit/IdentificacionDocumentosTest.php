<?php

namespace Tests\Unit;

use App\Models\Cargo;
use App\Models\CreditoInmueble;
use App\Models\Inmueble;
use App\Models\Pago;
use App\Models\PeriodoFinanciero;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Tests\TestCase;

class IdentificacionDocumentosTest extends TestCase
{
    public function test_all_five_documents_render_their_database_identification_number(): void
    {
        $settings = [
            'condominium_name' => 'Terrazas del Atlántico · Sector C',
            'rif' => 'J-29497590-9',
            'contact_email' => 'condominio@terrazas.org',
            'bank_instructions' => 'Cuenta corriente Banesco',
            'notes' => 'Conserve su comprobante.',
            'demo' => false,
        ];

        $inmuebleEstado = (new Inmueble)->forceFill(['id' => 88, 'codigo' => 'TH-088']);
        $inmuebleSolvencia = (new Inmueble)->forceFill(['id' => 95, 'codigo' => 'TH-095']);

        $periodo = (new PeriodoFinanciero)->forceFill([
            'id' => 5,
            'mes' => '2026-12',
            'units_count' => 90,
            'neto_centavos_usd' => 90000,
            'reserva_puntos_basicos' => 1000,
            'reserva_centavos_usd' => 9000,
            'total_centavos_usd' => 99000,
            'ajuste_redondeo_centavos_usd' => 0,
        ]);

        $cargo = (new Cargo)->forceFill([
            'id' => 14,
            'fecha_cargo' => '2026-12-01',
            'capital_centavos_usd' => 1000,
            'reserva_centavos_usd' => 100,
        ]);

        $pago = (new Pago)->forceFill([
            'id' => 27,
            'fecha_pago' => '2026-12-05',
            'referencia' => 'REF-987654',
            'estado' => 'posted',
            'tasa_millonesimas' => 52500000,
            'fuente_tasa' => 'BCV',
            'fecha_referencia_tasa' => '2026-12-05',
            'importe_centimos_bs' => 577500,
            'importe_centavos_usd' => 1100,
        ]);

        $credito = (new CreditoInmueble)->forceFill([
            'id' => 39,
            'fecha_abono' => '2026-12-05',
            'importe_centavos_usd' => 1100,
        ]);
        $credito->setRelation('property', $inmuebleEstado);
        $credito->setRelation('payment', $pago);
        $pago->setRelation('credits', collect([$credito]));

        $views = [
            'documentos.aviso' => [
                'expected' => 'ID #000014',
                'meta' => '#000014',
                'data' => [
                    'charge' => $cargo,
                    'period' => $periodo,
                    'items' => [],
                    'settings' => $settings,
                    'codigo' => '088',
                    'owners' => 'María Pérez',
                    'balance' => 1100,
                ],
            ],
            'documentos.pago' => [
                'expected' => 'ID #000027',
                'meta' => '#000027',
                'data' => [
                    'payment' => $pago,
                    'settings' => $settings,
                ],
            ],
            'documentos.recibo' => [
                'expected' => 'ID #000039',
                'meta' => '#000039',
                'data' => [
                    'credit' => $credito,
                    'settings' => $settings,
                ],
            ],
            'documentos.estado_cuenta' => [
                'expected' => 'ID #000088',
                'meta' => '#000088',
                'data' => [
                    'property' => $inmuebleEstado,
                    'settings' => $settings,
                    'state' => [
                        'debt_usd_cents' => 0,
                        'credit_usd_cents' => 0,
                        'charges' => collect(),
                        'credits' => collect(),
                    ],
                ],
            ],
            'documentos.solvencia' => [
                'expected' => 'ID #000095',
                'meta' => '#000095',
                'data' => [
                    'property' => $inmuebleSolvencia,
                    'settings' => $settings,
                    'issuer' => 'Administración Principal',
                    'issuedAt' => CarbonImmutable::parse('2026-12-10 10:00:00', 'America/Caracas'),
                ],
            ],
        ];

        foreach ($views as $viewName => $case) {
            $html = view($viewName, $case['data'])->render();
            $this->assertStringContainsString($case['expected'], $html, $viewName);
            $this->assertStringContainsString($case['meta'], $html, $viewName);

            $pdfBytes = Pdf::loadHTML($html)->setPaper('a4')->output();
            $this->assertStringStartsWith('%PDF-', $pdfBytes, $viewName);
        }
    }
}

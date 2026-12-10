<?php

namespace Tests\Feature;

use App\Services\ServicioTasasCambio;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class TasaCambioTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_current_rate_is_stored_with_precision_and_reused(): void
    {
        $this->travelTo(now()->setDate(2026, 11, 13)->setTime(12, 0));
        Http::fake(['ve.dolarapi.com/*' => Http::response(['promedio' => 100.123456, 'fechaActualizacion' => '2026-11-13T00:00:00-04:00'])]);
        $service = app(ServicioTasasCambio::class);
        $rate = $service->lookup('2026-11-13');
        $this->assertSame(100123456, $rate->tasa_millonesimas);
        $this->assertSame($rate->id, $service->lookup('2026-11-13')->id);
        Http::assertSentCount(1);
    }

    public function test_unavailable_historical_rate_never_uses_todays_bcv_page(): void
    {
        $this->travelTo(now()->setDate(2026, 11, 13));
        Http::fake(['*' => Http::response([], 503)]);
        try {
            app(ServicioTasasCambio::class)->lookup('2026-11-11');
            $this->fail('Debe indicar que falta una tasa histórica verificada.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('rate', $exception->errors());
        }
        Http::assertNotSent(fn ($request) => str_contains($request->url(), 'bcv.org.ve'));
        $this->assertDatabaseCount('tasas_cambio', 0);
    }

    public function test_weekend_search_retains_the_actual_reference_date(): void
    {
        $this->travelTo(now()->setDate(2026, 11, 16));
        Http::fake([
            '*/2026/11/15' => Http::response([], 404),
            '*/2026/11/14' => Http::response([], 404),
            '*/2026/11/13' => Http::response(['promedio' => 100, 'fecha' => '2026-11-13']),
        ]);
        $rate = app(ServicioTasasCambio::class)->lookup('2026-11-15');
        $this->assertSame('2026-11-15', $rate->fecha);
        $this->assertSame('2026-11-13', $rate->fecha_referencia);
    }

    public function test_current_bcv_fallback_requires_matching_effective_date(): void
    {
        $this->travelTo(now()->setDate(2026, 11, 13)->setTime(12, 0));
        Http::fake([
            've.dolarapi.com/*' => Http::response([], 503),
            'www.bcv.org.ve/*' => Http::response('<div id="dolar"><strong>100,123456</strong></div><span class="date-display-single" content="2026-11-13T00:00:00-04:00"></span>'),
        ]);
        $rate = app(ServicioTasasCambio::class)->lookup('2026-11-13');
        $this->assertSame(100123456, $rate->tasa_millonesimas);
        $this->assertSame('BCV · sitio oficial', $rate->fuente);
    }

    public function test_weekday_without_publication_uses_the_closest_verified_day_within_five_days(): void
    {
        $this->travelTo(now()->setDate(2026, 11, 20));
        Http::fake([
            '*/2026/11/12' => Http::response(['fecha' => '2026-11-12', 'promedio' => 210]),
            '*' => Http::response([], 404),
        ]);
        $rate = app(ServicioTasasCambio::class)->lookup('2026-11-17');
        $this->assertSame('2026-11-12', $rate->fecha_referencia);
        $this->assertSame('2026-11-17', $rate->fecha);
        Http::assertSentCount(6);
    }
}

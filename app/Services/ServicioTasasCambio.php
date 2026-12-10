<?php

namespace App\Services;

use App\Models\TasaCambio;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

class ServicioTasasCambio
{
    public function lookup(string $date): TasaCambio
    {
        $saved = TasaCambio::where('fecha', $date)->first();
        if ($saved) {
            return $saved;
        }

        $requested = CarbonImmutable::parse($date, 'America/Caracas')->startOfDay();
        $hoy = CarbonImmutable::today('America/Caracas');
        if ($requested->greaterThan($hoy)) {
            throw ValidationException::withMessages(['fecha' => 'La fecha de la tasa no puede ser futura.']);
        }

        $searchPrevious = false;
        try {
            $path = $requested->equalTo($hoy)
                ? 'dolares/oficial'
                : 'historicos/dolares/oficial/'.$requested->format('Y/m/d');
            $respuesta = $this->client()->acceptJson()->connectTimeout(3)->timeout(10)->get('https://ve.dolarapi.com/v1/'.$path);
            $searchPrevious = $respuesta->notFound();
            if ($respuesta->successful()) {
                $datos = $respuesta->json();
                $referencia = $datos['fecha'] ?? $datos['fechaActualizacion'] ?? null;
                $searchPrevious = empty($datos['promedio']);
                if ($referencia && isset($datos['promedio'])) {
                    $referenceDate = CarbonImmutable::parse($referencia, 'America/Caracas')->setTimezone('America/Caracas')->toDateString();
                    if ($referenceDate === $date) {
                        return $this->save($date, (string) $datos['promedio'], 'DolarApi · BCV', $referenceDate);
                    }
                    $searchPrevious = $referenceDate < $date;
                }
            }

        } catch (ConnectionException|\InvalidArgumentException $exception) {
            report($exception);
        }

        if ($requested->equalTo($hoy)) {
            try {
                $respuesta = $this->client()->connectTimeout(3)->timeout(10)->get('https://www.bcv.org.ve/');
                if ($respuesta->successful()) {
                    $document = new \DOMDocument;
                    $previousErrors = libxml_use_internal_errors(true);
                    $document->loadHTML($respuesta->body());
                    libxml_clear_errors();
                    libxml_use_internal_errors($previousErrors);
                    $xpath = new \DOMXPath($document);
                    $importe = $xpath->evaluate('string(//div[@id="dolar"]//strong)');
                    $effective = $xpath->evaluate('string(//*[contains(@class,"date-display-single")]/@content)');
                    if ($effective && CarbonImmutable::parse($effective)->toDateString() === $date && trim($importe) !== '') {
                        $value = str_replace(',', '.', str_replace('.', '', trim($importe)));

                        return $this->save($date, $value, 'BCV · sitio oficial', $date);
                    }
                }
            } catch (\Throwable $exception) {
                report($exception);
            }
        }

        if ($searchPrevious) {
            try {
                for ($days = 1; $days <= 5; $days++) {
                    $anterior = $requested->subDays($days);
                    $respuesta = $this->client()->acceptJson()->connectTimeout(2)->timeout(3)->get('https://ve.dolarapi.com/v1/historicos/dolares/oficial/'.$anterior->format('Y/m/d'));
                    if ($respuesta->notFound() || ($respuesta->successful() && $respuesta->json('promedio') === null)) {
                        continue;
                    }
                    if ($respuesta->successful() && $respuesta->json('fecha') === $anterior->toDateString() && $respuesta->json('promedio') > 0) {
                        return $this->save($date, (string) $respuesta->json('promedio'), 'DolarApi · referencia anterior', $anterior->toDateString());
                    }
                    break;
                }
            } catch (ConnectionException|\InvalidArgumentException $exception) {
                report($exception);
            }
        }

        throw ValidationException::withMessages(['rate' => 'No se pudo verificar la tasa de esa fecha. Puedes registrar la tasa manualmente con su motivo.']);
    }

    private function client(): PendingRequest
    {
        $bundle = config('services.exchange_rates.ca_bundle');

        return Http::withOptions(['verify' => is_string($bundle) && $bundle !== '' ? $bundle : true]);
    }

    private function save(string $date, string $value, string $source, string $referencia): TasaCambio
    {
        $rate = Dinero::rate($value);
        if ($rate <= 0) {
            throw ValidationException::withMessages(['rate' => 'La tasa recibida debe ser positiva.']);
        }

        return TasaCambio::firstOrCreate(['fecha' => $date], [
            'tasa_millonesimas' => $rate,
            'fuente' => $source,
            'fecha_referencia' => $referencia,
            'fecha_consulta' => now(),
        ]);
    }
}

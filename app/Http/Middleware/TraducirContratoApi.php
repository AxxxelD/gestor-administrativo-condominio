<?php

namespace App\Http\Middleware;

use App\Services\VocabularioApi;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use stdClass;
use Symfony\Component\HttpFoundation\Response;

class TraducirContratoApi
{
    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->is('api/*')) {
            return $next($request);
        }

        $espanol = $request->header('X-Idioma-API') === 'es';
        $entrada = VocabularioApi::COLUMNAS + array_flip(VocabularioApi::CLAVES);
        $bolsa = $request->isJson() ? $request->json() : $request->request;
        foreach ([$bolsa, $request->query, $request->files] as $parametros) {
            $datos = VocabularioApi::cambiarClaves($parametros->all(), $entrada);
            if (isset($datos['permisos']) && is_array($datos['permisos'])) {
                $datos['permisos'] = array_map(static fn (mixed $permiso): mixed => is_string($permiso)
                    ? (VocabularioApi::PERMISOS[$permiso] ?? $permiso) : $permiso, $datos['permisos']);
            }
            $parametros->replace($datos);
        }

        $respuesta = $next($request);
        if ($respuesta instanceof JsonResponse) {
            $claves = $espanol ? VocabularioApi::CLAVES + VocabularioApi::COLUMNAS : array_flip(VocabularioApi::COLUMNAS);
            $permisos = $espanol ? VocabularioApi::PERMISOS : array_flip(VocabularioApi::PERMISOS);
            $respuesta->setData($this->traducir($respuesta->getData(), $claves, $permisos));
            $respuesta->setVary('X-Idioma-API', false);
        }

        return $respuesta;
    }

    /** @param array<string,string> $claves @param array<string,string> $permisos */
    private function traducir(mixed $valor, array $claves, array $permisos, ?string $campo = null): mixed
    {
        if (is_array($valor)) {
            return array_map(fn (mixed $item): mixed => $this->traducir($item, $claves, $permisos, $campo), $valor);
        }
        if ($valor instanceof stdClass) {
            $salida = new stdClass;
            foreach ($valor as $clave => $item) {
                $destino = $claves[$clave] ?? $clave;
                if ($campo === 'errors') {
                    $destino = implode('.', array_map(static fn (string $parte): string => $claves[$parte] ?? $parte, explode('.', $clave)));
                }
                $salida->{$destino} = $this->traducir($item, $claves, $permisos, $clave);
            }
            return $salida;
        }
        if (is_string($valor) && in_array($campo, ['permisos', 'permissions', 'capabilities'], true)) {
            return $permisos[$valor] ?? $valor;
        }
        return $valor;
    }
}

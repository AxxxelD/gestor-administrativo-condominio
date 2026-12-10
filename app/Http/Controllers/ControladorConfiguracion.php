<?php

namespace App\Http\Controllers;

use App\Models\Configuracion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ControladorConfiguracion extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        return response()->json(Configuracion::visiblePara($request->user()))->header('Cache-Control', 'private, no-store');
    }
}

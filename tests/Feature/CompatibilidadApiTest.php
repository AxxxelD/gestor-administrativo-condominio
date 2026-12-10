<?php

namespace Tests\Feature;

use App\Models\Inmueble;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CompatibilidadApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_ambos_contratos_operan_sobre_el_mismo_inmueble(): void
    {
        $usuario = Usuario::factory()->create(['permisos' => ['community.manage']]);
        $this->actingAs($usuario);
        $id = $this->postJson('/api/properties', [
            'code' => 'T-01', 'occupancy_status' => 'vacant', 'active' => true,
        ])->assertOk()->assertJsonPath('occupancy_status', 'vacant')->json('id');

        $this->withHeader('X-Idioma-API', 'es')->putJson("/api/properties/{$id}", [
            'codigo' => 'T-02', 'estado_ocupacion' => 'occupied', 'activo' => true,
        ])->assertOk()->assertJsonPath('codigo', 'T-02')->assertJsonMissingPath('occupancy_status');

        $this->getJson('/api/me')->assertOk()->assertJsonFragment(['facultades' => ['comunidad.consultar', 'comunidad.gestionar']]);
        $this->assertSame('occupied', Inmueble::findOrFail($id)->estado_ocupacion);
        $this->postJson('/api/properties', ['codigo' => 'T-03'])->assertUnprocessable()->assertJsonPath('errores.estado_ocupacion.0', fn (string $mensaje): bool => $mensaje !== '');
    }

    public function test_un_permiso_traducido_respeta_el_alcance_y_los_alias_ambiguos_se_rechazan(): void
    {
        $usuario = Usuario::factory()->create(['permisos' => ['comunidad.consultar']]);
        $this->actingAs($usuario)->withHeader('X-Idioma-API', 'es');
        $this->postJson('/api/properties', ['codigo' => 'T-04'])->assertForbidden();
        $this->postJson('/api/properties', ['codigo' => 'T-04', 'code' => 'T-05'])->assertUnprocessable();
        $this->assertDatabaseCount('inmuebles', 0);
    }
}

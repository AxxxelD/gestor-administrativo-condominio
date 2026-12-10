<?php

namespace Tests\Feature;

use App\Models\Configuracion;
use App\Models\Inmueble;
use App\Models\Ocupacion;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Tests\TestCase;

class MigracionDeTablasTest extends TestCase
{
    public function test_las_migraciones_conservan_cuentas_inmuebles_y_relaciones(): void
    {
        $this->artisan('migrate:fresh')->assertSuccessful();
        $this->beforeApplicationDestroyed(static function (): void {
            RefreshDatabaseState::$migrated = false;
        });

        $principal = Usuario::factory()->administrator()->create(['gestiona_administradores' => true]);
        $admin = Usuario::factory()->administrator()->create();
        Configuracion::create(['clave_configuracion' => 'condominium_name', 'valor' => 'Residencias del Parque']);

        $inmueble = Inmueble::factory()->create();
        $ocupacion = Ocupacion::factory()->create(['inmueble_id' => $inmueble->id]);
        $tablas = require database_path('migrations/2026_12_10_095312_traducir_tablas_del_condominio.php');
        $columnas = require database_path('migrations/2026_12_10_115229_traducir_columnas_del_condominio.php');
        $columnas->down();
        $tablas->down();
        $this->assertDatabaseHas('properties', ['id' => $inmueble->id, 'code' => $inmueble->codigo]);
        $migracion = require database_path('migrations/2026_12_09_115636_introduce_superuser_and_condominium_settings.php');
        $migracion->up();
        $tablas->up();
        $columnas->up();
        $this->assertSame($inmueble->codigo, $ocupacion->refresh()->property->codigo);

        $this->assertSame('superuser', $principal->refresh()->rol);
        $this->assertSame('admin', $admin->refresh()->rol);
        $this->assertSame('Residencias del Parque', Configuracion::nombreCondominio());
        $this->assertSame('J-29497590-9', Configuracion::values()['rif']);
    }
}

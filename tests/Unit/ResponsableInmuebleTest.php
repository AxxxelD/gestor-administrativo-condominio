<?php

namespace Tests\Unit;

use App\Models\Inmueble;
use App\Models\Ocupacion;
use App\Models\Persona;
use PHPUnit\Framework\TestCase;

class ResponsableInmuebleTest extends TestCase
{
    public function test_prioritizes_active_owner_over_tenant_and_resident(): void
    {
        $ocupaciones = collect([
            $this->makeOccupancy('resident', 'Ana López', '2026-01-01'),
            $this->makeOccupancy('tenant', 'Carlos Rodríguez', '2026-01-01'),
            $this->makeOccupancy('owner', 'María Pérez', '2026-01-01'),
        ]);

        $this->assertSame('María Pérez', Inmueble::resolverNombreResponsable($ocupaciones, '2026-06-15'));
    }

    public function test_only_designated_active_tenants_replace_the_owner(): void
    {
        $withTenant = collect([
            $this->makeOccupancy('owner', 'Propietario anterior', '2024-01-01', '2025-12-31'),
            $this->makeOccupancy('owner', 'Propietario futuro', '2026-08-01'),
            $this->makeOccupancy('resident', 'Luis Silva', '2026-01-01'),
            $this->makeOccupancy('tenant', 'Carlos Rodríguez', '2026-02-01', '2026-12-31', true),
            $this->makeOccupancy('owner', 'Propietario actual', '2026-01-01'),
        ]);

        $this->assertSame('Carlos Rodríguez', Inmueble::resolverNombreResponsable($withTenant, '2026-06-15'));

        $withResidentOnly = collect([
            $this->makeOccupancy('owner', 'Propietario anterior', '2024-01-01', '2025-12-31'),
            $this->makeOccupancy('resident', 'Luis Silva', '2026-06-15', '2026-06-15'),
        ]);

        $this->assertNull(Inmueble::resolverNombreResponsable($withResidentOnly, '2026-06-15'));
    }

    public function test_joins_multiple_active_people_in_same_priority_tier_and_returns_null_when_unassigned(): void
    {
        $coOwners = collect([
            $this->makeOccupancy('owner', 'María Pérez', '2026-01-01'),
            $this->makeOccupancy('owner', 'Pedro Pérez', '2026-01-01'),
            $this->makeOccupancy('owner', 'María Pérez', '2026-03-01'),
            $this->makeOccupancy('tenant', 'Carlos Rodríguez', '2026-01-01'),
        ]);

        $this->assertSame('María Pérez, Pedro Pérez', Inmueble::resolverNombreResponsable($coOwners, '2026-06-15'));
        $this->assertNull(Inmueble::resolverNombreResponsable(collect(), '2026-06-15'));
        $this->assertNull(Inmueble::resolverNombreResponsable(collect([
            $this->makeOccupancy('owner', 'María Pérez', '2025-01-01', '2025-12-31'),
        ]), '2026-06-15'));
    }

    private function makeOccupancy(string $vinculo, string $personName, string $inicio, ?string $fin = null, bool $responsible = false): Ocupacion
    {
        $ocupacion = new Ocupacion;
        $ocupacion->setRawAttributes([
            'vinculo' => $vinculo,
            'responsable_pago' => $responsible,
            'fecha_inicio' => $inicio,
            'fecha_fin' => $fin,
        ]);

        $persona = new Persona;
        $persona->setRawAttributes(['nombre' => $personName]);
        $ocupacion->setRelation('person', $persona);

        return $ocupacion;
    }
}

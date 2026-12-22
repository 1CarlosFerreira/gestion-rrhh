<?php

namespace Tests\Feature;

use App\Models\EstadoTramite;
use App\Models\Persona;
use App\Models\TipoReemplazo;
use App\Models\TipoTramite;
use App\Models\Tramite;
use App\Models\UnidadOrganizacional;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class Ui02CentroTrabajoTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_y_bandejas_comparten_conteos_filtros_y_acceso_directo(): void
    {
        $this->seed();
        $gp = User::factory()->create(['active' => true]);
        $gp->assignRole(['Gestión de Personas', 'Solicitante']);
        $pendiente = $this->reemplazo($gp, 'ENVIADA_GESTION_PERSONAS', 'UI02-001');
        $seguimiento = $this->reemplazo($gp, 'FORMALIZADA', 'UI02-002');

        $this->actingAs($gp)->get(route('dashboard'))->assertOk()
            ->assertSee($pendiente->codigo)->assertSee($seguimiento->codigo)
            ->assertViewHas('totalTareas', 1)->assertViewHas('totalSeguimiento', 1);
        $this->actingAs($gp)->get(route('trabajo.tareas'))->assertOk()
            ->assertSee($pendiente->codigo)->assertDontSee($seguimiento->codigo)
            ->assertSee(route('gestion-personas.reemplazos.show', $pendiente), false);
        $this->actingAs($gp)->get(route('trabajo.seguimiento', ['proceso' => 'REEMPLAZO', 'codigo' => 'UI02-002']))->assertOk()
            ->assertSee($seguimiento->codigo)->assertDontSee($pendiente->codigo);
        $this->actingAs($gp)->get(route('trabajo.tareas', ['unidad' => 999999]))->assertOk()->assertDontSee($pendiente->codigo);

        $admin = User::factory()->create(['active' => true]);
        $admin->assignRole('Administrador');
        $this->actingAs($admin)->get(route('trabajo.tareas'))->assertOk()->assertSee($pendiente->codigo);
        $this->actingAs($admin)->get(route('trabajo.seguimiento'))->assertOk()->assertSee($seguimiento->codigo);
        $this->actingAs($admin)->get(route('trabajo.seguimiento', ['proceso' => 'AUSENCIA']))->assertOk()->assertDontSee($pendiente->codigo);
        $sinPermisos = User::factory()->create(['active' => true]);
        $this->actingAs($sinPermisos)->get(route('dashboard'))->assertOk()->assertViewHas('totalTareas', 0)->assertViewHas('totalSeguimiento', 0);
        $sinPermisos->givePermissionTo('tramites.ver_todos');
        $this->actingAs($sinPermisos)->get(route('trabajo.tareas'))->assertOk()->assertDontSee($pendiente->codigo);
        $this->actingAs($sinPermisos)->get(route('trabajo.seguimiento'))->assertOk()->assertSee($pendiente->codigo);
    }

    public function test_paginacion_y_consultas_no_crecen_por_cada_fila(): void
    {
        $this->seed();
        $gp = User::factory()->create(['active' => true]);
        $gp->assignRole('Gestión de Personas');
        for ($i = 1; $i <= 60; $i++) {
            $this->reemplazo($gp, 'ENVIADA_GESTION_PERSONAS', sprintf('UI02-V-%03d', $i));
        }

        DB::enableQueryLog();
        DB::flushQueryLog();
        $primera = $this->actingAs($gp)->get(route('trabajo.tareas'))->assertOk();
        $consultas = count(DB::getQueryLog());
        DB::disableQueryLog();
        $primera->assertSee('60 trámites')->assertSee('UI02-V-060')->assertDontSee('UI02-V-001');
        $this->assertLessThan(70, $consultas);
        $this->actingAs($gp)->get(route('trabajo.tareas', ['page' => 3]))->assertOk()->assertSee('UI02-V-001');
    }

    private function reemplazo(User $actor, string $estado, string $codigo): Tramite
    {
        $tipo = TipoTramite::query()->where('codigo', 'REEMPLAZO')->sole();
        $unidad = UnidadOrganizacional::query()->where('codigo', 'SDGADM-INF')->sole();
        $persona = Persona::query()->firstOrCreate(['rut' => '73000101-1'], ['nombres' => 'Funcionario Ficticio', 'active' => true]);
        $tramite = Tramite::query()->create([
            'public_id' => (string) Str::ulid(), 'codigo' => $codigo,
            'tipo_tramite_id' => $tipo->id,
            'estado_tramite_id' => EstadoTramite::query()->where('tipo_tramite_id', $tipo->id)->where('codigo', $estado)->sole()->id,
            'unidad_organizacional_id' => $unidad->id, 'created_by' => $actor->id,
        ]);
        $tramite->reemplazo()->create([
            'funcionario_id' => $persona->id, 'tipo_reemplazo_id' => TipoReemplazo::query()->firstOrFail()->id,
            'fecha_funcionario_desde' => '2026-09-01', 'fecha_funcionario_hasta' => '2026-09-30',
            'fecha_reemplazante_desde' => '2026-09-01', 'fecha_reemplazante_hasta' => '2026-09-30',
        ]);

        return $tramite;
    }
}

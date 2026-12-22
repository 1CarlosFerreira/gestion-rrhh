<?php

namespace Tests\Feature;

use App\Models\CalidadContractual;
use App\Models\EstadoTramite;
use App\Models\Estamento;
use App\Models\Persona;
use App\Models\PersonaUnidadVinculo;
use App\Models\TipoReemplazo;
use App\Models\TipoTramite;
use App\Models\Tramite;
use App\Models\TramiteAusencia;
use App\Models\TramiteReemplazo;
use App\Models\UnidadOrganizacional;
use App\Models\User;
use App\Models\UserUnidadAcceso;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class TrayectoriaPersonaTest extends TestCase
{
    use RefreshDatabase;

    public function test_ficha_exige_permisos_y_limita_vinculos_por_unidad_con_paginacion(): void
    {
        $this->seed();
        $unidades = UnidadOrganizacional::query()->where('activo', true)->limit(2)->get();
        $persona = Persona::query()->create(['rut' => '70000000-9', 'nombres' => 'Persona', 'apellido_paterno' => 'Ficticia', 'active' => true]);
        $solicitante = User::factory()->create(['active' => true]);
        $solicitante->assignRole('Solicitante');
        UserUnidadAcceso::query()->create(['user_id' => $solicitante->id, 'unidad_organizacional_id' => $unidades[0]->id,
            'alcance' => 'SOLO_UNIDAD', 'vigente_desde' => today()->subDay()->toDateString(), 'created_by' => $solicitante->id]);
        for ($i = 0; $i < 12; $i++) {
            $this->vinculo($persona, $unidades[0], 'Cargo visible '.$i);
        }
        $this->vinculo($persona, $unidades[1], 'Cargo reservado');
        $otraPersona = Persona::query()->create(['rut' => '76000000-3', 'nombres' => 'Otra', 'active' => true]);
        $this->vinculo($otraPersona, $unidades[1], 'Solo otra unidad');

        $url = route('admin.personas.trayectoria', $persona);
        $this->actingAs($solicitante)->get($url)->assertOk()->assertSee('Hoja de vida institucional')
            ->assertSee('Cargo visible 11')->assertDontSee('Cargo reservado')->assertSee('vinculos=2');
        $this->actingAs($solicitante)->get($url.'?vinculos=2')->assertOk()->assertSee('Cargo visible 0')->assertDontSee('Cargo reservado');
        $this->actingAs($solicitante)->get($url.'?vinculos=2')->assertSeeInOrder(['Línea temporal', 'Inicio de vínculo']);
        $this->actingAs($solicitante)->get(route('admin.personas.trayectoria', $otraPersona))->assertForbidden();
        $sinDotacion = User::factory()->create(['active' => true]);
        $sinDotacion->assignRole('Funcionario');
        $this->actingAs($sinDotacion)->get($url)->assertForbidden();
    }

    public function test_ausencia_no_se_expone_por_el_permiso_de_personas_y_periodos_historicos_se_conservan(): void
    {
        $this->seed();
        $unidades = UnidadOrganizacional::query()->where('activo', true)->limit(2)->get();
        $persona = Persona::query()->create(['rut' => '70000000-9', 'nombres' => 'Persona', 'active' => true]);
        $actor = User::factory()->create(['active' => true]);
        $actor->assignRole('Solicitante');
        UserUnidadAcceso::query()->create(['user_id' => $actor->id, 'unidad_organizacional_id' => $unidades[0]->id,
            'alcance' => 'SOLO_UNIDAD', 'vigente_desde' => today()->subDay()->toDateString(), 'created_by' => $actor->id]);
        $vinculo = PersonaUnidadVinculo::query()->create([
            'persona_id' => $persona->id, 'unidad_organizacional_id' => $unidades[0]->id,
            'estamento_id' => Estamento::query()->value('id'), 'calidad_contractual_id' => CalidadContractual::query()->value('id'),
            'cargo_funcion' => 'Cargo histórico', 'cargo_funcion_normalizado' => 'cargo histórico',
            'vigente_desde' => '2020-01-01', 'vigente_hasta' => '2020-12-31', 'origen' => 'MANUAL', 'created_by' => $actor->id,
        ]);
        $tipo = TipoTramite::query()->where('codigo', 'AUSENCIA')->firstOrFail();
        $estado = EstadoTramite::query()->where('tipo_tramite_id', $tipo->id)->firstOrFail();
        $tramite = Tramite::query()->create(['public_id' => (string) Str::ulid(), 'codigo' => 'QA-PRIVADO-01',
            'tipo_tramite_id' => $tipo->id, 'estado_tramite_id' => $estado->id,
            'unidad_organizacional_id' => $unidades[1]->id, 'created_by' => $actor->id]);
        TramiteAusencia::query()->create(['tramite_id' => $tramite->id, 'unidad_dotacion_id' => $unidades[1]->id,
            'funcionario_id' => $persona->id, 'fecha_desde' => '2020-02-01', 'fecha_hasta' => '2020-02-02',
            'modalidad_entrada' => 'ORDINARIA']);

        $this->actingAs($actor)->get(route('admin.personas.trayectoria', $persona))->assertOk()
            ->assertSee('Cargo histórico')->assertSee('01/01/2020')->assertDontSee('QA-PRIVADO-01');
        $this->assertSame('FINALIZADO', $vinculo->estadoEn(today())->value);
    }

    public function test_reemplazos_respetan_unidad_y_cada_hecho_aparece_una_vez_en_linea_temporal(): void
    {
        $this->seed();
        $unidades = UnidadOrganizacional::query()->where('activo', true)->limit(2)->get();
        $persona = Persona::query()->create(['rut' => '70000000-9', 'nombres' => 'Candidata', 'active' => true]);
        $origen = Persona::query()->create(['rut' => '76000000-3', 'nombres' => 'Origen', 'active' => true]);
        $actor = User::factory()->create(['active' => true]);
        $actor->assignRole('Solicitante');
        UserUnidadAcceso::query()->create(['user_id' => $actor->id, 'unidad_organizacional_id' => $unidades[0]->id,
            'alcance' => 'SOLO_UNIDAD', 'vigente_desde' => today()->subDay()->toDateString(), 'created_by' => $actor->id]);
        $tipo = TipoTramite::query()->where('codigo', 'REEMPLAZO')->firstOrFail();
        $estado = EstadoTramite::query()->where('tipo_tramite_id', $tipo->id)->where('codigo', 'BORRADOR')->firstOrFail();
        foreach ($unidades as $indice => $unidad) {
            $tramite = Tramite::query()->create(['public_id' => (string) Str::ulid(), 'codigo' => 'QA-REEMP-'.$indice,
                'tipo_tramite_id' => $tipo->id, 'estado_tramite_id' => $estado->id,
                'unidad_organizacional_id' => $unidad->id, 'created_by' => $actor->id]);
            TramiteReemplazo::query()->create(['tramite_id' => $tramite->id, 'funcionario_id' => $origen->id,
                'reemplazante_id' => $persona->id, 'tipo_reemplazo_id' => TipoReemplazo::query()->value('id'),
                'fecha_funcionario_desde' => '2027-01-01', 'fecha_funcionario_hasta' => '2027-01-10',
                'fecha_reemplazante_desde' => '2027-01-02', 'fecha_reemplazante_hasta' => '2027-01-08']);
        }
        $html = $this->actingAs($actor)->get(route('admin.personas.trayectoria', $persona))->assertOk()->getContent();
        $this->assertSame(2, substr_count($html, 'QA-REEMP-0'));
        $this->assertStringNotContainsString('QA-REEMP-1', $html);
    }

    public function test_linea_temporal_y_secciones_paginan_independientemente_con_volumen_ficticio(): void
    {
        $this->seed();
        $unidad = UnidadOrganizacional::query()->where('activo', true)->firstOrFail();
        $persona = Persona::query()->create(['rut' => '70000000-9', 'nombres' => 'Volumen', 'active' => true]);
        $actor = User::factory()->create(['active' => true]);
        $actor->assignRole('Solicitante');
        UserUnidadAcceso::query()->create(['user_id' => $actor->id, 'unidad_organizacional_id' => $unidad->id,
            'alcance' => 'SOLO_UNIDAD', 'vigente_desde' => today()->subDay()->toDateString(), 'created_by' => $actor->id]);
        for ($i = 0; $i < 120; $i++) {
            $this->vinculo($persona, $unidad, 'Volumen '.$i);
        }
        DB::enableQueryLog();
        DB::flushQueryLog();
        $url = route('admin.personas.trayectoria', $persona);
        $primera = $this->actingAs($actor)->get($url)->assertOk();
        $this->assertLessThan(50, count(DB::getQueryLog()));
        $primera->assertSee('vinculos=2')->assertSee('eventos=2');
        $segunda = $this->actingAs($actor)->get($url.'?eventos=2')->assertOk();
        $segunda->assertSee('Volumen 119')->assertSee('eventos=3');
        $this->assertSame(20, substr_count($segunda->getContent(), '>Inicio de vínculo</p>'));
        DB::disableQueryLog();
    }

    private function vinculo(Persona $persona, UnidadOrganizacional $unidad, string $cargo): void
    {
        PersonaUnidadVinculo::query()->create([
            'persona_id' => $persona->id, 'unidad_organizacional_id' => $unidad->id,
            'estamento_id' => Estamento::query()->value('id'), 'calidad_contractual_id' => CalidadContractual::query()->value('id'),
            'cargo_funcion' => $cargo, 'cargo_funcion_normalizado' => mb_strtolower($cargo), 'vigente_desde' => today()->subYear()->toDateString(),
            'origen' => 'MANUAL', 'created_by' => User::query()->firstOrFail()->id,
        ]);
    }
}

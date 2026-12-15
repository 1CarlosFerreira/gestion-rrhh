<?php

namespace Tests\Feature;

use App\Enums\AlcanceAccesoOperativo;
use App\Enums\TipoResponsabilidad;
use App\Models\CalidadContractual;
use App\Models\Estamento;
use App\Models\MotivoAusencia;
use App\Models\Persona;
use App\Models\PersonaUnidadVinculo;
use App\Models\TipoDocumento;
use App\Models\TipoTramite;
use App\Models\Tramite;
use App\Models\TramiteAusencia;
use App\Models\UnidadOrganizacional;
use App\Models\UnidadResponsable;
use App\Models\User;
use App\Models\UserUnidadAcceso;
use App\Services\Ausencias\ConsultarBandejasAusencia;
use Database\Seeders\MotivosAusenciaSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class AusenciasInterfazTest extends TestCase
{
    use RefreshDatabase;

    private User $solicitante;

    private UnidadOrganizacional $informatica;

    private UnidadOrganizacional $externa;

    private Persona $funcionario;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->informatica = UnidadOrganizacional::query()->where('codigo', 'SDGADM-INF')->sole();
        $this->externa = UnidadOrganizacional::query()->where('codigo', 'SDGDP-DGP-GP')->sole();
        $this->solicitante = User::factory()->create(['active' => true]);
        $this->solicitante->assignRole('Solicitante');
        $this->acceso($this->solicitante, $this->informatica);
        $this->funcionario = Persona::query()->create(['rut' => '70000000-9', 'nombres' => 'Funcionario Ficticio', 'active' => true]);
        $this->dotacion($this->funcionario, $this->informatica);
    }

    public function test_navegacion_y_rutas_requieren_permiso_funcional(): void
    {
        $this->actingAs($this->solicitante)->get(route('dashboard'))->assertOk()->assertSee('Gestión de Ausencias')->assertSee('Nueva ausencia');
        $this->actingAs($this->solicitante)->get(route('ausencias.index'))->assertOk();
        $this->actingAs($this->solicitante)->get(route('ausencias.create'))->assertOk();

        $admin = User::factory()->create(['active' => true]);
        $admin->assignRole('Administrador');
        $this->actingAs($admin)->get(route('dashboard'))->assertOk()->assertDontSee('Gestión de Ausencias');
        $this->actingAs($admin)->get(route('ausencias.index'))->assertForbidden();
        $this->actingAs($admin)->get(route('ausencias.create'))->assertForbidden();
        $this->actingAs($admin)->get(route('ausencias.funcionarios', $this->busqueda()))->assertForbidden();
        $this->actingAs($admin)->get(route('ausencias.funcionarios', array_diff_key($this->busqueda(), ['buscar' => true])))->assertForbidden();
        $this->actingAs($admin)->get(route('ausencias.candidatos', ['rut' => '12345678-5']))->assertForbidden();
        $this->actingAs($admin)->post(route('ausencias.store'), $this->datos())->assertForbidden();
    }

    public function test_formulario_muestra_contexto_unico_catalogo_vacio_y_candidato_progresivo(): void
    {
        $this->actingAs($this->solicitante)->get(route('ausencias.create'))->assertOk()
            ->assertSee('Unidad solicitante')->assertSee($this->informatica->nombre)
            ->assertSee('Todavía no hay motivos institucionales disponibles')
            ->assertSee('Estamento:')->assertSee('Persona registrada')
            ->assertSee('Borrador nuevo sin guardar')->assertDontSee('Enviar a Gestión de Personas');
    }

    public function test_contextos_multiples_y_descendientes_no_multiplican_contexto_solicitante(): void
    {
        $this->acceso($this->solicitante, $this->externa);
        $this->actingAs($this->solicitante)->get(route('ausencias.create'))->assertOk()
            ->assertSee('Seleccione una unidad')->assertSee($this->externa->nombre);
        $this->actingAs($this->solicitante)->post(route('ausencias.store'), $this->datos())
            ->assertSessionHasErrors('unidad_solicitante_id');
        $this->actingAs($this->solicitante)->post(route('ausencias.store'), [...$this->datos(), 'unidad_solicitante_id' => 999999])->assertForbidden();

        $this->solicitante->accesosOperativos()->delete();
        $this->acceso($this->solicitante, $this->informatica->parent, AlcanceAccesoOperativo::UNIDAD_Y_DESCENDIENTES);
        $this->actingAs($this->solicitante)->get(route('ausencias.create'))->assertOk()
            ->assertViewHas('contextos', fn ($contextos) => $contextos->count() === 1 && $contextos->first()->id === $this->informatica->parent_id);
    }

    public function test_contexto_y_dotacion_unicos_inicializan_el_selector_sin_seleccion_previa(): void
    {
        $this->actingAs($this->solicitante)->get(route('ausencias.create'))->assertOk()
            ->assertViewHas('solicitanteInicial', (string) $this->informatica->id)
            ->assertViewHas('dotacionInicial', (string) $this->informatica->id)
            ->assertSee('Ver dotación');
    }

    public function test_dotaciones_multiples_no_seleccionan_una_por_defecto(): void
    {
        $this->solicitante->accesosOperativos()->delete();
        $this->acceso($this->solicitante, $this->informatica->parent, AlcanceAccesoOperativo::UNIDAD_Y_DESCENDIENTES);

        $this->actingAs($this->solicitante)->get(route('ausencias.create'))->assertOk()
            ->assertViewHas('unidades', fn ($unidades) => $unidades->count() > 1)
            ->assertViewHas('dotacionInicial', '');
    }

    public function test_seleccion_previa_y_valores_invalidos_no_son_sustituidos_por_unidad_unica(): void
    {
        $this->actingAs($this->solicitante)->post(route('ausencias.store'), $this->datos())->assertRedirect();
        $tramite = Tramite::query()->whereHas('tipoTramite', fn ($query) => $query->where('codigo', 'AUSENCIA'))->sole();
        $this->actingAs($this->solicitante)->get(route('ausencias.edit', $tramite))->assertOk()
            ->assertViewHas('dotacionInicial', (string) $this->informatica->id)
            ->assertViewHas('funcionarioValidoInicial', true);

        foreach (['', '999999', (string) $this->externa->id] as $valor) {
            $this->withSession(['_old_input' => ['unidad_dotacion_id' => $valor, 'funcionario_id' => $this->funcionario->id, 'fecha_desde' => today()->toDateString()]])
                ->actingAs($this->solicitante)->get(route('ausencias.edit', $tramite))->assertOk()
                ->assertViewHas('dotacionInicial', $valor)
                ->assertViewHas('funcionarioValidoInicial', false)
                ->assertViewHas('antecedenteInicial', null);
        }
    }

    public function test_busqueda_de_funcionarios_restringe_unidad_fecha_y_termino(): void
    {
        $externo = Persona::query()->create(['rut' => '71000000-6', 'nombres' => 'Persona Externa Ficticia', 'active' => true]);
        $this->dotacion($externo, $this->externa);
        $this->actingAs($this->solicitante)->get(route('ausencias.funcionarios', $this->busqueda()))->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonFragment(['nombre' => 'Funcionario Ficticio'])
            ->assertJsonPath('data.0.antecedente.cargo', 'Cargo ficticio')
            ->assertDontSee('70000000-9');
        $this->actingAs($this->solicitante)->get(route('ausencias.funcionarios', [...$this->busqueda(), 'unidad_dotacion_id' => $this->externa->id]))->assertForbidden();
        $this->actingAs($this->solicitante)->get(route('ausencias.funcionarios', [...$this->busqueda(), 'fecha_desde' => today()->subYears(2)->toDateString()]))->assertOk()->assertJsonPath('data', []);
        $this->actingAs($this->solicitante)->get(route('ausencias.funcionarios', [...$this->busqueda(), 'buscar' => 'F']))->assertOk()->assertJsonPath('data.0.id', $this->funcionario->id);
        $this->actingAs($this->solicitante)->get(route('ausencias.funcionarios', array_diff_key($this->busqueda(), ['buscar' => true])))->assertOk()->assertJsonPath('data.0.id', $this->funcionario->id);
        $this->actingAs($this->solicitante)->get(route('ausencias.funcionarios', [...$this->busqueda(), 'buscar' => '700']))->assertOk()->assertJsonPath('data.0.id', $this->funcionario->id);
    }

    public function test_busqueda_de_funcionarios_acepta_rut_completo_parcial_y_digito_k(): void
    {
        $personaK = Persona::query()->create(['rut' => '1234567-K', 'nombres' => 'Persona Clave', 'apellido_paterno' => 'Zamora', 'active' => true]);
        $this->dotacion($personaK, $this->informatica);

        foreach (['70000000-9', '70.000.000-9', '700000009', '70.000', '7'] as $buscar) {
            $this->actingAs($this->solicitante)->get(route('ausencias.funcionarios', [...$this->busqueda(), 'buscar' => $buscar]))
                ->assertOk()->assertJsonFragment(['id' => $this->funcionario->id])->assertDontSee('70000000-9');
        }
        foreach (['1234567-K', '1.234.567-k', '1234567k', '1234'] as $buscar) {
            $this->actingAs($this->solicitante)->get(route('ausencias.funcionarios', [...$this->busqueda(), 'buscar' => $buscar]))
                ->assertOk()->assertJsonPath('data.0.id', $personaK->id)->assertDontSee('1234567-K');
        }
        $this->actingAs($this->solicitante)->get(route('ausencias.funcionarios', [...$this->busqueda(), 'buscar' => 'Z']))
            ->assertOk()->assertJsonPath('data.0.id', $personaK->id);
    }

    public function test_dotacion_vigente_se_pagina_y_ordena_desde_backend(): void
    {
        for ($indice = 1; $indice <= 21; $indice++) {
            $persona = Persona::query()->create(['rut' => sprintf('8%07d-0', $indice), 'nombres' => 'Persona', 'apellido_paterno' => sprintf('Apellido %02d', $indice), 'active' => true]);
            $this->dotacion($persona, $this->informatica);
        }

        $consulta = array_diff_key($this->busqueda(), ['buscar' => true]);
        $this->actingAs($this->solicitante)->get(route('ausencias.funcionarios', $consulta))
            ->assertOk()->assertJsonCount(20, 'data')->assertJsonPath('pagina', 1)->assertJsonPath('ultima_pagina', 2)
            ->assertJsonPath('data.0.nombre', 'Funcionario Ficticio')
            ->assertJsonPath('data.1.nombre', 'Persona Apellido 01');
        $this->actingAs($this->solicitante)->get(route('ausencias.funcionarios', [...$consulta, 'pagina' => 2]))
            ->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('pagina', 2);
    }

    public function test_candidato_registrado_exige_rut_completo_y_devuelve_datos_minimos(): void
    {
        $persona = Persona::query()->create(['rut' => '12345678-5', 'nombres' => 'Candidata Ficticia', 'active' => true]);
        $this->actingAs($this->solicitante)->get(route('ausencias.candidatos', ['rut' => '12']))->assertOk()->assertJson([]);
        $this->actingAs($this->solicitante)->get(route('ausencias.candidatos', ['rut' => '12.345.678-5']))->assertOk()
            ->assertJsonCount(1)->assertJsonFragment(['id' => $persona->id, 'nombre' => 'Candidata Ficticia'])
            ->assertDontSee('12345678-5')->assertDontSee('email');
    }

    public function test_catalogo_aprobado_es_idempotente_y_respeta_motivos_desactivados(): void
    {
        $this->seed(MotivosAusenciaSeeder::class);
        $this->assertDatabaseCount('motivos_ausencia', 9);
        $motivo = MotivoAusencia::query()->where('codigo', 'LIC_MEDICA')->sole();
        $motivo->update(['activo' => false]);
        $this->seed(MotivosAusenciaSeeder::class);
        $this->assertDatabaseCount('motivos_ausencia', 9);
        $this->assertFalse($motivo->fresh()->activo);
        $this->actingAs($this->solicitante)->get(route('ausencias.create'))->assertOk()
            ->assertSee('Feriado legal (vacaciones)')->assertDontSee('Licencia médica');
        $this->actingAs($this->solicitante)->post(route('ausencias.store'), [...$this->datos(), 'motivo_ausencia_id' => $motivo->id])
            ->assertSessionHasErrors('motivo_ausencia_id');
    }

    public function test_cambio_de_fecha_conserva_identidad_y_rechaza_sustitucion_sin_confirmacion(): void
    {
        $this->actingAs($this->solicitante)->post(route('ausencias.store'), $this->datos())->assertRedirect();
        $tramite = Tramite::query()->whereHas('tipoTramite', fn ($q) => $q->where('codigo', 'AUSENCIA'))->sole();
        $this->actingAs($this->solicitante)->get(route('ausencias.edit', $tramite))->assertOk()
            ->assertSee('revalidarFuncionario()')->assertSee('funcionarioOriginalId');
        $fechaNueva = today()->addDay()->toDateString();
        $this->actingAs($this->solicitante)->get(route('ausencias.funcionarios', [
            'unidad_solicitante_id' => $this->informatica->id, 'unidad_dotacion_id' => $this->informatica->id,
            'fecha_desde' => $fechaNueva, 'funcionario_id' => $this->funcionario->id,
        ]))->assertOk()->assertJsonPath('0.id', $this->funcionario->id);
        $this->actingAs($this->solicitante)->put(route('ausencias.update', $tramite), [...$this->datos(), 'fecha_desde' => $fechaNueva])
            ->assertRedirect();
        $this->assertSame($this->funcionario->id, $tramite->fresh()->ausencia->funcionario_id);

        $otra = Persona::query()->create(['rut' => '70000001-7', 'nombres' => 'Otra Ficticia', 'active' => true]);
        $this->dotacion($otra, $this->informatica);
        $this->actingAs($this->solicitante)->put(route('ausencias.update', $tramite), [...$this->datos(), 'funcionario_id' => $otra->id])
            ->assertSessionHasErrors('funcionario_id');
        $this->assertSame($this->funcionario->id, $tramite->fresh()->ausencia->funcionario_id);
        $this->actingAs($this->solicitante)->put(route('ausencias.update', $tramite), [...$this->datos(), 'funcionario_id' => $otra->id, 'confirmar_cambio_funcionario' => '1'])
            ->assertRedirect();
        $this->assertSame($otra->id, $tramite->fresh()->ausencia->funcionario_id);

        $this->funcionario->vinculosDotacion()->update(['vigente_hasta' => today()->toDateString()]);
        $this->actingAs($this->solicitante)->get(route('ausencias.funcionarios', [
            'unidad_solicitante_id' => $this->informatica->id, 'unidad_dotacion_id' => $this->informatica->id,
            'fecha_desde' => today()->addDay()->toDateString(), 'funcionario_id' => $this->funcionario->id,
        ]))->assertOk()->assertJson([]);
        $this->actingAs($this->solicitante)->put(route('ausencias.update', $tramite), [...$this->datos(), 'fecha_desde' => today()->addDay()->toDateString(), 'funcionario_id' => $this->funcionario->id, 'confirmar_cambio_funcionario' => '1'])
            ->assertSessionHasErrors('funcionario_id');
        $this->assertSame($otra->id, $tramite->fresh()->ausencia->funcionario_id);
    }

    public function test_error_de_fechas_restaura_funcionario_b_y_exige_nueva_confirmacion(): void
    {
        $this->actingAs($this->solicitante)->post(route('ausencias.store'), $this->datos())->assertRedirect();
        $tramite = Tramite::query()->whereHas('tipoTramite', fn ($q) => $q->where('codigo', 'AUSENCIA'))->sole();
        $otro = Persona::query()->create(['rut' => '70000004-1', 'nombres' => 'Persona B Ficticia', 'active' => true]);
        $this->dotacion($otro, $this->informatica);
        $otro->vinculosDotacion()->update(['cargo_funcion' => 'Cargo B ficticio']);

        $this->actingAs($this->solicitante)->put(route('ausencias.update', $tramite), [
            ...$this->datos(), 'funcionario_id' => $otro->id, 'confirmar_cambio_funcionario' => '1',
            'fecha_hasta' => today()->subDay()->toDateString(),
        ])->assertSessionHasErrors('fecha_hasta');
        $this->assertSame($this->funcionario->id, $tramite->fresh()->ausencia->funcionario_id);

        $this->actingAs($this->solicitante)->get(route('ausencias.edit', $tramite))->assertOk()
            ->assertViewHas('funcionarioInicial', (string) $otro->id)
            ->assertViewHas('funcionarioNombre', 'Persona B Ficticia')
            ->assertViewHas('funcionarioValidoInicial', true)
            ->assertViewHas('antecedenteInicial', fn ($antecedente) => $antecedente['cargo'] === 'Cargo B ficticio')
            ->assertSee('Confirme nuevamente el cambio antes de guardar')
            ->assertDontSee('Funcionario Ficticio');

        $this->actingAs($this->solicitante)->put(route('ausencias.update', $tramite), [
            ...$this->datos(), 'funcionario_id' => $otro->id,
        ])->assertSessionHasErrors('funcionario_id');
        $this->actingAs($this->solicitante)->put(route('ausencias.update', $tramite), [
            ...$this->datos(), 'funcionario_id' => $otro->id, 'confirmar_cambio_funcionario' => '1',
        ])->assertRedirect();
        $this->assertSame($otro->id, $tramite->fresh()->ausencia->funcionario_id);
    }

    public function test_fecha_restaurada_sin_vinculo_conserva_id_y_advierte_sin_antecedentes(): void
    {
        $this->actingAs($this->solicitante)->post(route('ausencias.store'), $this->datos())->assertRedirect();
        $tramite = Tramite::query()->whereHas('tipoTramite', fn ($q) => $q->where('codigo', 'AUSENCIA'))->sole();
        $this->funcionario->vinculosDotacion()->update(['vigente_hasta' => today()->toDateString()]);
        $fechaIncompatible = today()->addDay()->toDateString();
        $this->actingAs($this->solicitante)->put(route('ausencias.update', $tramite), [
            ...$this->datos(), 'fecha_desde' => $fechaIncompatible,
        ])->assertSessionHasErrors('funcionario_id');
        $this->actingAs($this->solicitante)->get(route('ausencias.edit', $tramite))->assertOk()
            ->assertViewHas('funcionarioInicial', (string) $this->funcionario->id)
            ->assertViewHas('fechaInicial', $fechaIncompatible)
            ->assertViewHas('funcionarioValidoInicial', false)
            ->assertViewHas('antecedenteInicial', null)
            ->assertSee('no tiene vínculo vigente')
            ->assertDontSee('Cargo ficticio');
        $this->assertSame($this->funcionario->id, $tramite->fresh()->ausencia->funcionario_id);
    }

    public function test_contexto_unidad_e_id_restaurados_no_exponen_antecedentes_fuera_de_alcance(): void
    {
        $this->actingAs($this->solicitante)->post(route('ausencias.store'), $this->datos())->assertRedirect();
        $tramite = Tramite::query()->whereHas('tipoTramite', fn ($q) => $q->where('codigo', 'AUSENCIA'))->sole();
        $this->acceso($this->solicitante, $this->externa);

        $this->withSession(['_old_input' => [
            ...$this->datos(), 'unidad_solicitante_id' => $this->externa->id,
            'unidad_dotacion_id' => $this->externa->id,
        ]])->actingAs($this->solicitante)->get(route('ausencias.edit', $tramite))->assertOk()
            ->assertViewHas('funcionarioInicial', (string) $this->funcionario->id)
            ->assertViewHas('funcionarioValidoInicial', false)
            ->assertViewHas('antecedenteInicial', null)
            ->assertDontSee('Cargo ficticio');

        $this->withSession(['_old_input' => [
            ...$this->datos(), 'unidad_solicitante_id' => 999999,
            'unidad_dotacion_id' => $this->informatica->id, 'funcionario_id' => 999999,
        ]])->actingAs($this->solicitante)->get(route('ausencias.edit', $tramite))->assertOk()
            ->assertViewHas('funcionarioInicial', '999999')
            ->assertViewHas('funcionarioValidoInicial', false)
            ->assertViewHas('antecedenteInicial', null)
            ->assertDontSee('Cargo ficticio');

        $this->withSession(['_old_input' => [
            ...$this->datos(), 'funcionario_id' => 999999,
        ]])->actingAs($this->solicitante)->get(route('ausencias.edit', $tramite))->assertOk()
            ->assertViewHas('funcionarioInicial', '999999')
            ->assertViewHas('funcionarioNombre', null)
            ->assertViewHas('antecedenteInicial', null)
            ->assertDontSee('Cargo ficticio');
    }

    public function test_busqueda_de_nombre_completo_funciona_en_dos_contextos_autorizados(): void
    {
        $this->acceso($this->solicitante, $this->externa);
        $primera = Persona::query()->create(['rut' => '70000002-5', 'nombres' => 'Alba', 'apellido_paterno' => 'Ficticia', 'active' => true]);
        $segunda = Persona::query()->create(['rut' => '70000003-3', 'nombres' => 'Berta', 'apellido_paterno' => 'Simulada', 'active' => true]);
        $this->dotacion($primera, $this->informatica);
        $this->dotacion($segunda, $this->externa);
        foreach ([[$this->informatica, 'Alba Ficticia', $primera], [$this->externa, 'Berta Simulada', $segunda]] as [$unidad, $nombre, $persona]) {
            $this->actingAs($this->solicitante)->get(route('ausencias.funcionarios', [
                'unidad_solicitante_id' => $unidad->id, 'unidad_dotacion_id' => $unidad->id,
                'fecha_desde' => today()->toDateString(), 'buscar' => $nombre,
            ]))->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $persona->id);
        }
        $this->actingAs($this->solicitante)->get(route('ausencias.funcionarios', [
            'unidad_solicitante_id' => $this->informatica->id, 'unidad_dotacion_id' => $this->informatica->id,
            'fecha_desde' => today()->toDateString(), 'buscar' => 'Berta Simulada',
        ]))->assertOk()->assertJsonPath('data', []);
    }

    public function test_guarda_y_reabre_borrador_sin_motivo_ni_candidato_y_sin_efectos_laterales(): void
    {
        $respuesta = $this->actingAs($this->solicitante)->post(route('ausencias.store'), $this->datos());
        $tramite = Tramite::query()->whereHas('tipoTramite', fn ($q) => $q->where('codigo', 'AUSENCIA'))->sole();
        $respuesta->assertRedirect(route('ausencias.edit', $tramite));
        $this->assertNull($tramite->ausencia->motivo_ausencia_id);
        $this->assertNull($tramite->ausencia->candidato_persona_id);
        $this->assertDatabaseCount('solicitudes_contrato', 0);
        $this->assertDatabaseCount('respaldo_afectaciones', 0);
        $this->assertDatabaseCount('reserva_persona_periodos', 0);
        $this->actingAs($this->solicitante)->get(route('ausencias.edit', $tramite))->assertOk()
            ->assertSee('Información guardada')->assertSee('Funcionario Ficticio');
        $this->actingAs($this->solicitante)->get(route('ausencias.index'))->assertOk()->assertSee($tramite->codigo)
            ->assertViewHas('tramites', fn ($items) => $items->total() === 1);
    }

    public function test_edicion_y_validacion_conservan_datos_y_rechazan_ids_manipulados(): void
    {
        $this->actingAs($this->solicitante)->post(route('ausencias.store'), $this->datos())->assertRedirect();
        $tramite = Tramite::query()->whereHas('tipoTramite', fn ($q) => $q->where('codigo', 'AUSENCIA'))->sole();
        $this->actingAs($this->solicitante)->put(route('ausencias.update', $tramite), [...$this->datos(), 'fecha_hasta' => today()->subDay()->toDateString(), 'justificacion' => 'Texto ficticio conservado'])
            ->assertSessionHasErrors('fecha_hasta');
        $this->actingAs($this->solicitante)->get(route('ausencias.edit', $tramite))->assertOk()->assertSee('Texto ficticio conservado');
        $this->actingAs($this->solicitante)->put(route('ausencias.update', $tramite), [...$this->datos(), 'funcionario_id' => 999999])->assertSessionHasErrors('funcionario_id');
        $this->actingAs($this->solicitante)->put(route('ausencias.update', $tramite), [...$this->datos(), 'justificacion' => 'Cambio guardado'])->assertRedirect();
        $this->assertSame('Cambio guardado', $tramite->fresh()->ausencia->justificacion);
    }

    public function test_formulario_guarda_candidato_nuevo_y_autorizacion_previa_sin_crear_persona(): void
    {
        $antes = Persona::query()->count();
        $this->actingAs($this->solicitante)->post(route('ausencias.store'), [
            ...$this->datos(),
            'modalidad_entrada' => 'PREVIAMENTE_AUTORIZADA',
            'referencia_autorizacion_previa' => 'Referencia ficticia 01',
            'candidato_nuevo_rut' => '12.345.678-5',
            'candidato_nuevo_nombre' => 'Persona Candidata Ficticia',
        ])->assertRedirect();
        $tramite = Tramite::query()->whereHas('tipoTramite', fn ($q) => $q->where('codigo', 'AUSENCIA'))->sole();
        $this->assertSame('PREVIAMENTE_AUTORIZADA', $tramite->ausencia->modalidad_entrada);
        $this->assertSame('Referencia ficticia 01', $tramite->ausencia->referencia_autorizacion_previa);
        $this->assertSame('12345678-5', $tramite->ausencia->candidato_nuevo_rut);
        $this->assertSame($antes, Persona::query()->count());
        $this->actingAs($this->solicitante)->get(route('ausencias.edit', $tramite))->assertOk()
            ->assertSee('Persona Candidata Ficticia')->assertSee('Referencia ficticia 01');
    }

    public function test_formulario_revalida_candidato_registrado_y_no_acepta_persona_inactiva(): void
    {
        $candidato = Persona::query()->create(['rut' => '12345678-5', 'nombres' => 'Candidato Registrado Ficticio', 'active' => true]);
        $this->actingAs($this->solicitante)->post(route('ausencias.store'), [...$this->datos(), 'candidato_persona_id' => $candidato->id])->assertRedirect();
        $tramite = Tramite::query()->whereHas('tipoTramite', fn ($q) => $q->where('codigo', 'AUSENCIA'))->sole();
        $this->assertSame($candidato->id, $tramite->ausencia->candidato_persona_id);
        $candidato->update(['active' => false]);
        $this->actingAs($this->solicitante)->put(route('ausencias.update', $tramite), [...$this->datos(), 'candidato_persona_id' => $candidato->id])
            ->assertSessionHasErrors('candidato_persona_id');
        $this->assertSame($candidato->id, $tramite->fresh()->ausencia->candidato_persona_id);
    }

    public function test_listado_y_acceso_directo_no_exponen_otra_unidad_ni_reemplazos(): void
    {
        $this->actingAs($this->solicitante)->post(route('ausencias.store'), $this->datos())->assertRedirect();
        $tramite = Tramite::query()->whereHas('tipoTramite', fn ($q) => $q->where('codigo', 'AUSENCIA'))->sole();
        $ajeno = User::factory()->create(['active' => true]);
        $ajeno->assignRole('Solicitante');
        $this->acceso($ajeno, $this->externa);
        $this->actingAs($ajeno)->get(route('ausencias.index'))->assertOk()->assertDontSee($tramite->codigo)
            ->assertViewHas('tramites', fn ($items) => $items->total() === 0);
        $this->actingAs($ajeno)->get(route('ausencias.edit', $tramite))->assertForbidden();
        $this->actingAs($ajeno)->put(route('ausencias.update', $tramite), $this->datos())->assertForbidden();
        $this->actingAs($ajeno)->get(route('ausencias.funcionarios', $this->busqueda()))->assertForbidden();
        $tipo = TipoTramite::query()->where('codigo', 'REEMPLAZO')->sole();
        $historico = Tramite::query()->create(['public_id' => (string) Str::ulid(), 'codigo' => 'HISTORICO-FICTICIO', 'tipo_tramite_id' => $tipo->id, 'estado_tramite_id' => $tipo->estados()->where('codigo', 'BORRADOR')->sole()->id, 'unidad_organizacional_id' => $this->informatica->id, 'created_by' => $this->solicitante->id]);
        $this->actingAs($this->solicitante)->get(route('ausencias.index'))->assertOk()->assertDontSee($historico->codigo);
        $this->actingAs($this->solicitante)->get(route('ausencias.edit', $historico))->assertForbidden();
    }

    public function test_resumen_jerarquico_en_ambos_sentidos_no_concede_edicion_detalle_ni_expediente(): void
    {
        $subdireccion = User::factory()->create(['active' => true]);
        $subdireccion->assignRole('Solicitante');
        $this->acceso($subdireccion, $this->informatica->parent, AlcanceAccesoOperativo::UNIDAD_Y_DESCENDIENTES);
        $this->actingAs($this->solicitante)->post(route('ausencias.store'), [
            ...$this->datos(), 'justificacion' => 'Justificación sensible ficticia',
            'candidato_nuevo_rut' => '12345678-5', 'candidato_nuevo_nombre' => 'Candidato privado ficticio',
        ])->assertRedirect();
        $primera = Tramite::query()->whereHas('tipoTramite', fn ($q) => $q->where('codigo', 'AUSENCIA'))->sole();
        $this->actingAs($subdireccion)->get(route('ausencias.index'))->assertOk()
            ->assertSee($primera->codigo)->assertSee('Consultar resumen')
            ->assertDontSee('Justificación sensible ficticia')->assertDontSee('Candidato privado ficticio')
            ->assertViewHas('tramites', fn ($items) => $items->total() === 1);
        $this->actingAs($subdireccion)->get(route('ausencias.resumen', $primera))->assertOk()
            ->assertSee($primera->codigo)->assertSee($this->funcionario->nombre_completo)
            ->assertDontSee('Justificación sensible ficticia')->assertDontSee('Candidato privado ficticio')
            ->assertDontSee('Motivo')->assertDontSee('Adjuntos');
        $this->actingAs($subdireccion)->get(route('ausencias.edit', $primera))->assertForbidden();
        $this->actingAs($subdireccion)->put(route('ausencias.update', $primera), $this->datos())->assertForbidden();
        $this->assertFalse(Gate::forUser($subdireccion)->allows('view', $primera));
        Storage::fake('private');
        Storage::disk('private')->put('tramites/ficticios/privado.pdf', '%PDF-1.4 ficticio');
        $adjunto = $primera->adjuntos()->create([
            'tipo_documento_id' => TipoDocumento::query()->firstOrFail()->id,
            'uploaded_by' => $this->solicitante->id, 'original_name' => 'privado.pdf',
            'stored_name' => 'privado.pdf', 'storage_path' => 'tramites/ficticios/privado.pdf',
            'mime_type' => 'application/pdf', 'size_bytes' => 18,
            'sha256' => hash('sha256', '%PDF-1.4 ficticio'), 'version' => 1, 'status' => 'ACTIVO',
        ]);
        $this->actingAs($subdireccion)->get(route('reemplazos.adjuntos.download', [$primera, $adjunto]))->assertForbidden();
        $this->actingAs($subdireccion)->get(route('reemplazos.adjuntos.view', [$primera, $adjunto]))->assertForbidden();

        $this->actingAs($subdireccion)->post(route('ausencias.store'), [
            ...$this->datos(), 'unidad_solicitante_id' => $this->informatica->parent_id,
        ])->assertRedirect();
        $segunda = Tramite::query()->where('id', '!=', $primera->id)->whereHas('tipoTramite', fn ($q) => $q->where('codigo', 'AUSENCIA'))->sole();
        $this->actingAs($this->solicitante)->get(route('ausencias.index'))->assertOk()
            ->assertSee($segunda->codigo)->assertSee('Consultar resumen')
            ->assertViewHas('tramites', fn ($items) => $items->total() === 2);
        $this->actingAs($this->solicitante)->get(route('ausencias.resumen', $segunda))->assertOk();
        $this->actingAs($this->solicitante)->get(route('ausencias.edit', $segunda))->assertForbidden();

        $ajeno = User::factory()->create(['active' => true]);
        $ajeno->assignRole('Solicitante');
        $this->acceso($ajeno, $this->externa);
        $this->actingAs($ajeno)->get(route('ausencias.index'))->assertOk()->assertDontSee($primera->codigo)
            ->assertViewHas('tramites', fn ($items) => $items->total() === 0);
        $this->actingAs($ajeno)->get(route('ausencias.resumen', $primera))->assertForbidden();
        $admin = User::factory()->create(['active' => true]);
        $admin->assignRole('Administrador');
        $this->actingAs($admin)->get(route('ausencias.resumen', $primera))->assertForbidden();
    }

    public function test_listado_filtra_antes_de_contar_y_paginar(): void
    {
        $tipo = TipoTramite::query()->where('codigo', 'AUSENCIA')->sole();
        $estado = $tipo->estados()->where('codigo', 'BORRADOR')->sole();
        for ($indice = 1; $indice <= 17; $indice++) {
            $tramite = Tramite::query()->create([
                'public_id' => (string) Str::ulid(), 'codigo' => 'AUS-DEMO-'.$indice,
                'tipo_tramite_id' => $tipo->id, 'estado_tramite_id' => $estado->id,
                'unidad_organizacional_id' => $this->informatica->id,
                'created_by' => $this->solicitante->id,
            ]);
            TramiteAusencia::query()->create([
                'tramite_id' => $tramite->id, 'unidad_dotacion_id' => $this->informatica->id,
                'funcionario_id' => $this->funcionario->id, 'fecha_desde' => today()->toDateString(),
                'fecha_hasta' => today()->addDay()->toDateString(), 'modalidad_entrada' => 'SOLICITUD_AUTORIZACION',
            ]);
        }
        $subdireccion = User::factory()->create(['active' => true]);
        $subdireccion->assignRole('Solicitante');
        $this->acceso($subdireccion, $this->informatica->parent, AlcanceAccesoOperativo::UNIDAD_Y_DESCENDIENTES);
        $this->actingAs($subdireccion)->get(route('ausencias.index', ['page' => 2]))->assertOk()
            ->assertViewHas('tramites', fn ($items) => $items->total() === 17 && $items->count() === 2);
        $ajeno = User::factory()->create(['active' => true]);
        $ajeno->assignRole('Solicitante');
        $this->acceso($ajeno, $this->externa);
        $this->actingAs($ajeno)->get(route('ausencias.index', ['page' => 2]))->assertOk()
            ->assertDontSee('AUS-DEMO-')->assertViewHas('tramites', fn ($items) => $items->total() === 0);
    }

    public function test_autorizacion_interna_requiere_jefatura_y_validacion_gp_con_historial(): void
    {
        $this->seed(MotivosAusenciaSeeder::class);
        [$jefe, $responsabilidad] = $this->responsable($this->informatica);
        $tramite = $this->crearAusenciaConMotivo();

        $this->actingAs($this->solicitante)->post(route('ausencias.enviar', $tramite))->assertRedirect();
        $this->assertSame('ENVIADA_JEFATURA', $tramite->fresh()->estadoTramite->codigo);
        $this->assertSame($responsabilidad->id, $tramite->fresh()->ausencia->autoridad_inicial_responsabilidad_id);
        $this->actingAs($jefe)->get(route('ausencias.index'))->assertOk()->assertSee($tramite->codigo)->assertSee('Ausencias pendientes de jefatura');
        $this->actingAs($jefe)->get(route('ausencias.decision', $tramite))->assertOk();
        $this->actingAs($jefe)->post(route('ausencias.decidir', $tramite), ['accion' => 'AUTORIZAR_JEFATURA'])->assertRedirect();
        $this->assertSame('ENVIADA_GESTION_PERSONAS', $tramite->fresh()->estadoTramite->codigo);

        $gp = User::factory()->create(['active' => true]);
        $gp->assignRole('Gestión de Personas');
        $this->actingAs($gp)->get(route('ausencias.index'))->assertOk()->assertSee($tramite->codigo)->assertSee('Ausencias pendientes de Gestión de Personas');
        $this->actingAs($gp)->get(route('ausencias.decision', $tramite))->assertOk();
        $this->actingAs($gp)->get(route('ausencias.edit', $tramite))->assertForbidden();
        $admin = User::factory()->create(['active' => true]);
        $admin->assignRole('Administrador');
        $this->actingAs($admin)->get(route('ausencias.decision', $tramite))->assertForbidden();
        $this->actingAs($gp)->post(route('ausencias.decidir', $tramite), ['accion' => 'VALIDAR_GP'])->assertRedirect()
            ->assertSessionHas('status', "Trámite {$tramite->codigo}: ausencia validada por Gestión de Personas. Etapa siguiente: ninguna decisión pendiente en este flujo; estado Aprobada.");
        $this->assertSame('APROBADA', $tramite->fresh()->estadoTramite->codigo);
        $this->actingAs($gp)->get(route('ausencias.index'))->assertOk()->assertViewHas('tramites', fn ($items) => ! $items->contains('id', $tramite->id));
        $this->assertSame(['ENVIAR_A_JEFATURA', 'AUTORIZAR_JEFATURA', 'VALIDAR_GP'], $tramite->historial()->pluck('action_code')->filter(fn ($accion) => in_array($accion, ['ENVIAR_A_JEFATURA', 'AUTORIZAR_JEFATURA', 'VALIDAR_GP'], true))->values()->all());
        $this->actingAs($gp)->post(route('ausencias.decidir', $tramite), ['accion' => 'VALIDAR_GP'])->assertForbidden();
    }

    public function test_autorizacion_previa_sin_jefatura_vigente_exige_referencia_y_gp(): void
    {
        $this->seed(MotivosAusenciaSeeder::class);
        $tramite = $this->crearAusenciaConMotivo(['modalidad_entrada' => 'PREVIAMENTE_AUTORIZADA']);
        $gpInicial = User::factory()->create(['active' => true]);
        $gpInicial->assignRole('Gestión de Personas');
        $this->actingAs($gpInicial)->get(route('ausencias.index'))->assertOk()->assertDontSee($tramite->codigo);
        $this->actingAs($this->solicitante)->post(route('ausencias.enviar', $tramite))->assertSessionHasErrors('referencia_autorizacion_previa');
        $this->assertSame('BORRADOR', $tramite->fresh()->estadoTramite->codigo);
        $this->assertNull($tramite->fresh()->submitted_at);
        $this->actingAs($this->solicitante)->put(route('ausencias.update', $tramite), [
            ...$this->datos(), 'motivo_ausencia_id' => MotivoAusencia::query()->firstOrFail()->id,
            'modalidad_entrada' => 'PREVIAMENTE_AUTORIZADA', 'referencia_autorizacion_previa' => 'Acta ficticia 12',
        ])->assertRedirect();
        $this->actingAs($this->solicitante)->post(route('ausencias.enviar', $tramite))->assertRedirect();
        $this->assertSame('ENVIADA_GESTION_PERSONAS', $tramite->fresh()->estadoTramite->codigo);
        $this->assertNull($tramite->fresh()->ausencia->autoridad_inicial_user_id);
        $this->assertNull($tramite->historial()->where('action_code', 'ENVIAR_A_JEFATURA')->first());
        $gp = User::factory()->create(['active' => true]);
        $gp->assignRole('Gestión de Personas');
        $this->actingAs($gp)->post(route('ausencias.decidir', $tramite), ['accion' => 'DEVOLVER_GP'])->assertSessionHasErrors('observacion');
        $this->actingAs($gp)->post(route('ausencias.decidir', $tramite), ['accion' => 'DEVOLVER_GP', 'observacion' => 'Referencia insuficiente'])->assertRedirect();
        $this->assertSame('DEVUELTA_PARA_CORRECCION', $tramite->fresh()->estadoTramite->codigo);
        $this->actingAs($this->solicitante)->get(route('ausencias.edit', $tramite))->assertOk()->assertSee('Referencia insuficiente');
        $this->actingAs($this->solicitante)->post(route('ausencias.enviar', $tramite))->assertRedirect();
        $this->assertSame('ENVIADA_GESTION_PERSONAS', $tramite->fresh()->estadoTramite->codigo);
    }

    public function test_autoridad_dinamica_revoca_jefatura_anterior_y_registra_cambio(): void
    {
        $this->seed(MotivosAusenciaSeeder::class);
        [$anterior, $responsabilidad] = $this->responsable($this->informatica);
        $tramite = $this->crearAusenciaConMotivo();
        $this->actingAs($this->solicitante)->post(route('ausencias.enviar', $tramite))->assertRedirect();
        $responsabilidad->update(['vigente_hasta' => today()->subDay()]);
        [$actual, $nueva] = $this->responsable($this->informatica);
        $this->actingAs($anterior)->get(route('ausencias.decision', $tramite))->assertForbidden();
        $this->actingAs($anterior)->post(route('ausencias.decidir', $tramite), ['accion' => 'AUTORIZAR_JEFATURA'])->assertForbidden();
        $this->actingAs($actual)->post(route('ausencias.decidir', $tramite), ['accion' => 'AUTORIZAR_JEFATURA'])->assertRedirect();
        $this->assertTrue($tramite->historial()->where('action_code', 'AUTORIZAR_JEFATURA')->firstOrFail()->metadata['autoridad_cambiada']);
        $this->assertSame($nueva->id, $tramite->historial()->where('action_code', 'AUTORIZAR_JEFATURA')->firstOrFail()->metadata['autoridad_actual_responsabilidad_id']);
    }

    public function test_subrogante_vigente_precede_a_titular_y_df016_envia_directo_a_gp(): void
    {
        $this->seed(MotivosAusenciaSeeder::class);
        [$titular] = $this->responsable($this->informatica);
        [$subrogante, $asignacion] = $this->responsable($this->informatica, TipoResponsabilidad::SUBROGANTE);
        $tramite = $this->crearAusenciaConMotivo();
        $this->actingAs($this->solicitante)->post(route('ausencias.enviar', $tramite))->assertRedirect();
        $this->assertSame($asignacion->id, $tramite->fresh()->ausencia->autoridad_inicial_responsabilidad_id);
        $this->actingAs($titular)->post(route('ausencias.decidir', $tramite), ['accion' => 'AUTORIZAR_JEFATURA'])->assertForbidden();
        $this->actingAs($subrogante)->post(route('ausencias.decidir', $tramite), ['accion' => 'AUTORIZAR_JEFATURA'])->assertRedirect();

        $subrogante->assignRole('Solicitante');
        $this->acceso($subrogante, $this->informatica);
        $otro = $this->crearAusenciaConMotivo([], $subrogante);
        $this->actingAs($subrogante)->post(route('ausencias.enviar', $otro))->assertRedirect();
        $this->assertSame('ENVIADA_GESTION_PERSONAS', $otro->fresh()->estadoTramite->codigo);
        $this->assertTrue($otro->historial()->where('action_code', 'ENVIAR_A_GP')->firstOrFail()->metadata['autorizacion_jefatura_en_envio']);
    }

    public function test_jefatura_ausente_escala_al_superior_y_no_se_autoaprueba(): void
    {
        $this->seed(MotivosAusenciaSeeder::class);
        $ausente = User::factory()->create(['active' => true, 'persona_id' => $this->funcionario->id]);
        $ausente->assignRole('Jefatura');
        UnidadResponsable::query()->create([
            'unidad_organizacional_id' => $this->informatica->id, 'persona_id' => $this->funcionario->id,
            'tipo' => TipoResponsabilidad::TITULAR, 'puede_aprobar' => true,
            'vigente_desde' => today()->subYear(), 'created_by' => $ausente->id,
        ]);
        $superior = $this->informatica->parent;
        $superior->update(['participa_en_aprobacion' => true]);
        [$jefeSuperior, $asignacion] = $this->responsable($superior);
        $tramite = $this->crearAusenciaConMotivo();
        $this->actingAs($this->solicitante)->post(route('ausencias.enviar', $tramite))->assertRedirect();
        $this->assertSame($asignacion->id, $tramite->fresh()->ausencia->autoridad_inicial_responsabilidad_id);
        $this->actingAs($ausente)->post(route('ausencias.decidir', $tramite), ['accion' => 'AUTORIZAR_JEFATURA'])->assertForbidden();
        $this->actingAs($jefeSuperior)->post(route('ausencias.decidir', $tramite), ['accion' => 'AUTORIZAR_JEFATURA'])->assertRedirect();
    }

    public function test_gp_debe_confirmar_antecedente_previo_y_no_puede_validar_ausencia_propia(): void
    {
        $this->seed(MotivosAusenciaSeeder::class);
        $tramite = $this->crearAusenciaConMotivo([
            'modalidad_entrada' => 'PREVIAMENTE_AUTORIZADA', 'referencia_autorizacion_previa' => 'Acta ficticia',
        ]);
        $this->actingAs($this->solicitante)->post(route('ausencias.enviar', $tramite))->assertRedirect();
        $gp = User::factory()->create(['active' => true]);
        $gp->assignRole('Gestión de Personas');
        $this->actingAs($gp)->post(route('ausencias.decidir', $tramite), ['accion' => 'VALIDAR_GP'])->assertSessionHasErrors('antecedente_validado');
        $this->actingAs($gp)->post(route('ausencias.decidir', $tramite), ['accion' => 'VALIDAR_GP', 'antecedente_validado' => '1'])->assertRedirect();
        $this->assertSame('APROBADA', $tramite->fresh()->estadoTramite->codigo);

        $otro = $this->crearAusenciaConMotivo([
            'modalidad_entrada' => 'PREVIAMENTE_AUTORIZADA', 'referencia_autorizacion_previa' => 'Acta ficticia 2',
        ]);
        $this->actingAs($this->solicitante)->post(route('ausencias.enviar', $otro))->assertRedirect();
        $gp->update(['persona_id' => $this->funcionario->id]);
        $this->actingAs($gp)->get(route('ausencias.decision', $otro))->assertForbidden();
        $this->actingAs($gp)->post(route('ausencias.decidir', $otro), ['accion' => 'VALIDAR_GP', 'antecedente_validado' => '1'])->assertForbidden();
    }

    public function test_envio_sin_responsable_se_revierte_y_no_autoriza_a_terceros(): void
    {
        $this->seed(MotivosAusenciaSeeder::class);
        $tramite = $this->crearAusenciaConMotivo();
        $ajeno = User::factory()->create(['active' => true]);
        $ajeno->assignRole('Gestión de Personas');
        $this->actingAs($ajeno)->get(route('ausencias.decision', $tramite))->assertForbidden();
        $this->actingAs($ajeno)->post(route('ausencias.enviar', $tramite))->assertForbidden();
        $this->actingAs($this->solicitante)->post(route('ausencias.enviar', $tramite))->assertSessionHasErrors('autoridad');
        $this->assertSame('BORRADOR', $tramite->fresh()->estadoTramite->codigo);
        $this->assertNull($tramite->fresh()->ausencia->autoridad_inicial_at);
        $this->assertNull($tramite->fresh()->submitted_at);
    }

    public function test_titular_sin_permiso_funcional_se_descarta_y_resuelve_subrogante_o_superior(): void
    {
        $this->seed(MotivosAusenciaSeeder::class);
        [$titular] = $this->responsable($this->informatica);
        $titular->removeRole('Jefatura');
        [$subrogante, $asignacion] = $this->responsable($this->informatica, TipoResponsabilidad::SUBROGANTE);
        $primero = $this->crearAusenciaConMotivo();
        $this->actingAs($this->solicitante)->post(route('ausencias.enviar', $primero))->assertRedirect();
        $this->assertSame($asignacion->id, $primero->fresh()->ausencia->autoridad_inicial_responsabilidad_id);
        $this->actingAs($titular)->post(route('ausencias.decidir', $primero), ['accion' => 'AUTORIZAR_JEFATURA'])->assertForbidden();

        $subrogante->removeRole('Jefatura');
        $superior = $this->informatica->parent;
        $superior->update(['participa_en_aprobacion' => true]);
        [$jefeSuperior, $asignacionSuperior] = $this->responsable($superior);
        $segundo = $this->crearAusenciaConMotivo();
        $this->actingAs($this->solicitante)->post(route('ausencias.enviar', $segundo))->assertRedirect();
        $this->assertSame($asignacionSuperior->id, $segundo->fresh()->ausencia->autoridad_inicial_responsabilidad_id);
        $this->actingAs($jefeSuperior)->post(route('ausencias.decidir', $segundo), ['accion' => 'AUTORIZAR_JEFATURA'])->assertRedirect();
    }

    public function test_revocacion_posterior_rechaza_decision_y_registra_autoridad_efectiva_nueva(): void
    {
        $this->seed(MotivosAusenciaSeeder::class);
        [$titular, $asignacionTitular] = $this->responsable($this->informatica);
        [$subrogante, $asignacionSubrogante] = $this->responsable($this->informatica, TipoResponsabilidad::SUBROGANTE);
        $tramite = $this->crearAusenciaConMotivo();
        $this->actingAs($this->solicitante)->post(route('ausencias.enviar', $tramite))->assertRedirect();
        $this->assertSame($asignacionSubrogante->id, $tramite->fresh()->ausencia->autoridad_inicial_responsabilidad_id);
        $historialAntes = $tramite->historial()->count();

        $subrogante->removeRole('Jefatura');
        $this->actingAs($subrogante)->post(route('ausencias.decidir', $tramite), ['accion' => 'AUTORIZAR_JEFATURA'])->assertForbidden();
        $this->assertSame('ENVIADA_JEFATURA', $tramite->fresh()->estadoTramite->codigo);
        $this->assertSame($historialAntes, $tramite->historial()->count());
        $this->actingAs($titular)->post(route('ausencias.decidir', $tramite), ['accion' => 'AUTORIZAR_JEFATURA'])->assertRedirect();
        $this->assertSame($asignacionTitular->id, $tramite->historial()->where('action_code', 'AUTORIZAR_JEFATURA')->firstOrFail()->metadata['autoridad_actual_responsabilidad_id']);
        $this->assertTrue($tramite->historial()->where('action_code', 'AUTORIZAR_JEFATURA')->firstOrFail()->metadata['autoridad_cambiada']);
    }

    public function test_sin_autoridad_con_permiso_el_envio_se_revierte_sin_historial(): void
    {
        $this->seed(MotivosAusenciaSeeder::class);
        [$titular] = $this->responsable($this->informatica);
        $titular->removeRole('Jefatura');
        $tramite = $this->crearAusenciaConMotivo();
        $historialAntes = $tramite->historial()->count();
        $this->actingAs($this->solicitante)->post(route('ausencias.enviar', $tramite))->assertSessionHasErrors('autoridad');
        $this->assertSame('BORRADOR', $tramite->fresh()->estadoTramite->codigo);
        $this->assertSame($historialAntes, $tramite->historial()->count());
        $this->assertNull($tramite->fresh()->ausencia->autoridad_inicial_at);
    }

    public function test_correcciones_devueltas_se_guardan_y_reenvio_persiste_la_entrada_actual(): void
    {
        $this->seed(MotivosAusenciaSeeder::class);
        [$jefatura] = $this->responsable($this->informatica);
        $tramite = $this->crearAusenciaConMotivo();
        $this->actingAs($this->solicitante)->post(route('ausencias.enviar', $tramite))->assertRedirect();
        $this->actingAs($jefatura)->post(route('ausencias.decidir', $tramite), ['accion' => 'DEVOLVER_JEFATURA', 'observacion' => 'Corregir justificación'])->assertRedirect();
        $this->assertSame('DEVUELTA_PARA_CORRECCION', $tramite->fresh()->estadoTramite->codigo);

        $this->actingAs($this->solicitante)->put(route('ausencias.update', $tramite), [...$this->datos(), 'motivo_ausencia_id' => MotivoAusencia::query()->firstOrFail()->id, 'justificacion' => 'Corrección guardada'])->assertRedirect()->assertSessionHas('status', "Trámite {$tramite->codigo}: correcciones guardadas. Etapa siguiente: reenviar la ausencia.");
        $this->assertSame('DEVUELTA_PARA_CORRECCION', $tramite->fresh()->estadoTramite->codigo);
        $this->assertSame('Corrección guardada', $tramite->fresh()->ausencia->justificacion);

        $this->actingAs($this->solicitante)->put(route('ausencias.update', $tramite), [...$this->datos(), 'motivo_ausencia_id' => MotivoAusencia::query()->firstOrFail()->id, 'justificacion' => 'Corrección reenviada', 'intencion' => 'reenviar'])->assertRedirect()->assertSessionHas('status', "Trámite {$tramite->codigo}: antecedentes guardados y ausencia reenviada. Etapa siguiente: decisión de jefatura.");
        $this->assertSame('ENVIADA_JEFATURA', $tramite->fresh()->estadoTramite->codigo);
        $this->assertSame('Corrección reenviada', $tramite->fresh()->ausencia->justificacion);
        $this->assertSame(1, $tramite->historial()->where('action_code', 'DEVOLVER_JEFATURA')->count());
    }

    public function test_reenvio_invalido_revierte_cambios_estado_e_historial(): void
    {
        $this->seed(MotivosAusenciaSeeder::class);
        [$jefatura] = $this->responsable($this->informatica);
        $tramite = $this->crearAusenciaConMotivo();
        $this->actingAs($this->solicitante)->post(route('ausencias.enviar', $tramite))->assertRedirect();
        $this->actingAs($jefatura)->post(route('ausencias.decidir', $tramite), ['accion' => 'DEVOLVER_JEFATURA', 'observacion' => 'Corregir'])->assertRedirect();
        $antes = $tramite->historial()->count();
        $this->actingAs($this->solicitante)->put(route('ausencias.update', $tramite), [...$this->datos(), 'justificacion' => 'No debe persistir', 'intencion' => 'reenviar'])->assertSessionHasErrors('motivo_ausencia_id');
        $this->assertSame('DEVUELTA_PARA_CORRECCION', $tramite->fresh()->estadoTramite->codigo);
        $this->assertNotSame('No debe persistir', $tramite->fresh()->ausencia->justificacion);
        $this->assertSame($antes, $tramite->historial()->count());
    }

    public function test_reenvio_sin_permiso_de_envio_revierte_guardado_transicion_e_historial(): void
    {
        $this->seed(MotivosAusenciaSeeder::class);
        [$jefatura] = $this->responsable($this->informatica);
        $tramite = $this->crearAusenciaConMotivo(['justificacion' => 'Antecedente original']);
        $this->actingAs($this->solicitante)->post(route('ausencias.enviar', $tramite))->assertRedirect();
        $this->actingAs($jefatura)->post(route('ausencias.decidir', $tramite), ['accion' => 'DEVOLVER_JEFATURA', 'observacion' => 'Corregir'])->assertRedirect();
        $antes = $tramite->fresh();
        $historialAntes = $tramite->historial()->count();
        $autoridadAntes = $antes->ausencia->autoridad_inicial_responsabilidad_id;
        $this->solicitante->roles()->firstOrFail()->revokePermissionTo('ausencias.enviar');

        $this->actingAs($this->solicitante)->put(route('ausencias.update', $tramite), [
            ...$this->datos(), 'motivo_ausencia_id' => MotivoAusencia::query()->firstOrFail()->id,
            'justificacion' => 'Cambio que debe revertirse', 'intencion' => 'reenviar',
        ])->assertForbidden();

        $this->assertSame('DEVUELTA_PARA_CORRECCION', $tramite->fresh()->estadoTramite->codigo);
        $this->assertSame('Antecedente original', $tramite->fresh()->ausencia->justificacion);
        $this->assertSame($autoridadAntes, $tramite->fresh()->ausencia->autoridad_inicial_responsabilidad_id);
        $this->assertSame($historialAntes, $tramite->historial()->count());
    }

    public function test_revision_muestra_antecedentes_historial_y_calidad_solo_al_autorizador(): void
    {
        $this->seed(MotivosAusenciaSeeder::class);
        [$jefatura] = $this->responsable($this->informatica);
        $tramite = $this->crearAusenciaConMotivo(['justificacion' => 'Antecedente ficticio']);
        $this->actingAs($this->solicitante)->post(route('ausencias.enviar', $tramite))->assertRedirect();

        $this->actingAs($jefatura)->get(route('ausencias.decision', $tramite))->assertOk()
            ->assertSee('Antecedentes de la ausencia')->assertSee('Antecedente ficticio')
            ->assertSee('Historial de tramitación')->assertSee('Interviene como: titular');
        $ajeno = User::factory()->create(['active' => true]);
        $ajeno->assignRole('Jefatura');
        $this->actingAs($ajeno)->get(route('ausencias.decision', $tramite))->assertForbidden();
    }

    public function test_bandejas_dashboard_e_historial_respetan_autoridad_y_filtros(): void
    {
        $this->seed(MotivosAusenciaSeeder::class);
        [$jefe, $responsabilidad] = $this->responsable($this->informatica);
        $tramite = $this->crearAusenciaConMotivo(['justificacion' => 'Antecedente reservado ficticio']);
        $this->actingAs($this->solicitante)->get(route('ausencias.index', ['bandeja' => 'por_completar']))->assertSee($tramite->codigo);
        $this->actingAs($this->solicitante)->post(route('ausencias.enviar', $tramite))->assertRedirect();
        $this->actingAs($jefe)->get(route('dashboard'))->assertSee('Autorizar ausencias')
            ->assertViewHas('panelAusencias', fn ($panel) => $panel['atencion'] === 1);
        $this->actingAs($jefe)->get(route('ausencias.index', ['bandeja' => 'por_decidir', 'buscar' => $tramite->codigo]))
            ->assertSee($tramite->codigo)->assertDontSee('Antecedente reservado ficticio')->assertViewHas('tramites', fn ($items) => $items->total() === 1);
        $this->actingAs($jefe)->get(route('ausencias.index', ['bandeja' => 'por_decidir', 'unidad' => $this->externa->id]))
            ->assertViewHas('tramites', fn ($items) => $items->total() === 0);
        $this->actingAs($jefe)->post(route('ausencias.decidir', $tramite), ['accion' => 'AUTORIZAR_JEFATURA'])->assertRedirect();
        $gp = User::factory()->create(['active' => true]);
        $gp->assignRole('Gestión de Personas');
        $this->actingAs($gp)->get(route('ausencias.index', ['bandeja' => 'por_validar']))->assertSee($tramite->codigo);
        $this->actingAs($gp)->post(route('ausencias.decidir', $tramite), ['accion' => 'VALIDAR_GP'])->assertRedirect();
        $this->actingAs($gp)->get(route('ausencias.index', ['bandeja' => 'historial']))->assertSee($tramite->codigo);
        $this->actingAs($gp)->get(route('ausencias.historial', $tramite))->assertOk()->assertSee('Historial de tramitación')->assertDontSee('Autorizar como jefatura');
        $this->actingAs($jefe)->get(route('ausencias.historial', $tramite))->assertOk();
        $responsabilidad->update(['vigente_hasta' => today()->subDay()]);
        $this->actingAs($jefe)->get(route('ausencias.historial', $tramite))->assertForbidden();
        $this->actingAs($jefe)->get(route('ausencias.index', ['bandeja' => 'historial']))->assertDontSee($tramite->codigo);
        $this->actingAs($gp)->get(route('ausencias.historial', $tramite))->assertOk();
    }

    public function test_dashboard_distingue_correcciones_de_borradores_y_enlaza_la_bandeja_filtrada(): void
    {
        $this->seed(MotivosAusenciaSeeder::class);
        [$jefe] = $this->responsable($this->informatica);
        $borrador = $this->crearAusenciaConMotivo();
        $devuelta = $this->crearAusenciaConMotivo();
        $this->actingAs($this->solicitante)->post(route('ausencias.enviar', $devuelta))->assertRedirect();
        $this->actingAs($jefe)->post(route('ausencias.decidir', $devuelta), [
            'accion' => 'DEVOLVER_JEFATURA', 'observacion' => 'Corrección ficticia requerida',
        ])->assertRedirect();

        $this->actingAs($this->solicitante)->get(route('dashboard'))->assertOk()
            ->assertViewHas('panelAusencias', fn ($panel) => $panel['atencion'] === 1 && $panel['en_tramite'] === 0
                && $panel['tareas']->first()['cantidad'] === 1)
            ->assertSee('Corregir solicitudes')
            ->assertSee(route('ausencias.index', ['bandeja' => 'por_completar', 'estado' => 'DEVUELTA_PARA_CORRECCION']))
            ->assertDontSee($borrador->codigo);
        $this->actingAs($this->solicitante)->get(route('ausencias.index', [
            'bandeja' => 'por_completar', 'estado' => 'DEVUELTA_PARA_CORRECCION',
        ]))->assertViewHas('tramites', fn ($items) => $items->total() === 1);
    }

    public function test_dashboard_muestra_capacidades_multiples_y_estado_vacio_sin_exponer_administrador(): void
    {
        $this->seed(MotivosAusenciaSeeder::class);
        [$operador] = $this->responsable($this->informatica);
        $operador->assignRole(['Solicitante', 'Gestión de Personas']);
        $this->acceso($operador, $this->informatica);
        $this->actingAs($operador)->get(route('dashboard'))->assertOk()
            ->assertSee('No tienes tareas pendientes de Ausencias.');

        $ordinaria = $this->crearAusenciaConMotivo();
        $this->actingAs($this->solicitante)->post(route('ausencias.enviar', $ordinaria))->assertRedirect();
        $previa = $this->crearAusenciaConMotivo([
            'modalidad_entrada' => 'PREVIAMENTE_AUTORIZADA', 'referencia_autorizacion_previa' => 'Acta ficticia',
        ]);
        $this->actingAs($this->solicitante)->post(route('ausencias.enviar', $previa))->assertRedirect();

        $this->actingAs($operador)->get(route('dashboard'))->assertOk()
            ->assertViewHas('panelAusencias', fn ($panel) => $panel['atencion'] === 2
                && $panel['tareas']->pluck('cantidad')->all() === [0, 1, 1])
            ->assertSee('Autorizar ausencias')->assertSee('Validar ausencias')
            ->assertSee(route('ausencias.index', ['bandeja' => 'por_decidir']), false)
            ->assertSee(route('ausencias.index', ['bandeja' => 'por_validar']), false);

        $admin = User::factory()->create(['active' => true]);
        $admin->assignRole('Administrador');
        $this->actingAs($admin)->get(route('dashboard'))->assertOk()
            ->assertDontSee('Panel operativo de Ausencias')->assertDontSee('Mis tareas pendientes');
    }

    public function test_historial_no_se_concede_a_administrador_ni_a_gp_sobre_ausencia_propia(): void
    {
        $this->seed(MotivosAusenciaSeeder::class);
        $tramite = $this->crearAusenciaConMotivo(['modalidad_entrada' => 'PREVIAMENTE_AUTORIZADA', 'referencia_autorizacion_previa' => 'Acta ficticia']);
        $this->actingAs($this->solicitante)->post(route('ausencias.enviar', $tramite))->assertRedirect();
        $gp = User::factory()->create(['active' => true]);
        $gp->assignRole('Gestión de Personas');
        $this->actingAs($gp)->post(route('ausencias.decidir', $tramite), ['accion' => 'VALIDAR_GP', 'antecedente_validado' => '1'])->assertRedirect();
        $admin = User::factory()->create(['active' => true]);
        $admin->assignRole('Administrador');
        $this->actingAs($admin)->get(route('ausencias.historial', $tramite))->assertForbidden();
        $gp->update(['persona_id' => $this->funcionario->id]);
        $this->actingAs($gp)->get(route('ausencias.historial', $tramite))->assertForbidden();
        $this->actingAs($gp)->get(route('ausencias.index', ['bandeja' => 'historial']))->assertDontSee($tramite->codigo);
        $this->actingAs($this->solicitante)->get(route('ausencias.historial', $tramite))->assertOk();
        $this->actingAs($this->solicitante)->get(route('ausencias.decision', $tramite))->assertForbidden();
    }

    public function test_cuenta_con_roles_multiples_conserva_vias_legitimas_sin_duplicar_bandeja(): void
    {
        $this->seed(MotivosAusenciaSeeder::class);
        $tramite = $this->crearAusenciaConMotivo(['modalidad_entrada' => 'PREVIAMENTE_AUTORIZADA', 'referencia_autorizacion_previa' => 'Acta ficticia']);
        $this->actingAs($this->solicitante)->post(route('ausencias.enviar', $tramite))->assertRedirect();
        $gp = User::factory()->create(['active' => true]);
        $gp->assignRole('Gestión de Personas');
        $this->actingAs($gp)->post(route('ausencias.decidir', $tramite), ['accion' => 'VALIDAR_GP', 'antecedente_validado' => '1'])->assertRedirect();

        $this->solicitante->assignRole('Gestión de Personas');
        $this->solicitante->update(['persona_id' => $this->funcionario->id]);
        $this->actingAs($this->solicitante)->get(route('ausencias.index', ['bandeja' => 'historial']))
            ->assertOk()->assertSee($tramite->codigo)->assertViewHas('tramites', fn ($items) => $items->total() === 1);
        $this->actingAs($this->solicitante)->get(route('ausencias.historial', $tramite))->assertOk();
        $this->actingAs($this->solicitante)->get(route('ausencias.decision', $tramite))->assertForbidden();
    }

    public function test_historial_cambia_de_titular_a_subrogante_y_preserva_acceso_de_solicitante(): void
    {
        $tramite = $this->aprobarAusenciaFicticia();
        [$titular] = $this->responsable($this->informatica);
        $this->actingAs($titular)->get(route('ausencias.historial', $tramite))->assertOk();
        [$subrogante, $primeraSubrogancia] = $this->responsable($this->informatica, TipoResponsabilidad::SUBROGANTE);
        $this->actingAs($subrogante)->get(route('ausencias.historial', $tramite))->assertOk();
        $this->actingAs($titular)->get(route('ausencias.historial', $tramite))->assertForbidden();
        $primeraSubrogancia->update(['vigente_hasta' => today()->subDay()]);
        [$nuevoSubrogante] = $this->responsable($this->informatica, TipoResponsabilidad::SUBROGANTE);
        $this->actingAs($subrogante)->get(route('ausencias.historial', $tramite))->assertForbidden();
        $this->actingAs($nuevoSubrogante)->get(route('ausencias.historial', $tramite))->assertOk();

        $subrogante->assignRole('Solicitante');
        $this->acceso($subrogante, $this->informatica);
        $this->actingAs($subrogante)->get(route('ausencias.historial', $tramite))->assertOk();
        $this->actingAs($subrogante)->get(route('ausencias.index', ['bandeja' => 'historial']))
            ->assertViewHas('tramites', fn ($items) => $items->total() === 1);
    }

    public function test_historial_del_superior_competente_se_revoca_al_perder_competencia(): void
    {
        $tramite = $this->aprobarAusenciaFicticia();
        $superior = $this->informatica->parent;
        $superior->update(['participa_en_aprobacion' => true]);
        [$jefeSuperior, $responsabilidad] = $this->responsable($superior);
        $this->actingAs($jefeSuperior)->get(route('ausencias.historial', $tramite))->assertOk();
        $responsabilidad->update(['vigente_hasta' => today()->subDay()]);
        $this->actingAs($jefeSuperior)->get(route('ausencias.historial', $tramite))->assertForbidden();
        $this->actingAs($jefeSuperior)->get(route('ausencias.index', ['bandeja' => 'historial']))
            ->assertViewHas('tramites', fn ($items) => $items->total() === 0);
    }

    public function test_consulta_optimizada_coincide_con_policy_y_no_crece_en_sql_por_tramite(): void
    {
        [$jefe] = $this->responsable($this->informatica);
        $tipo = TipoTramite::query()->where('codigo', 'AUSENCIA')->sole();
        $estado = $tipo->estados()->where('codigo', 'ENVIADA_JEFATURA')->sole();
        $consultas = 0;
        DB::listen(function () use (&$consultas): void {
            $consultas++;
        });
        $medidas = [];
        foreach ([5, 25] as $cantidad) {
            while (TramiteAusencia::query()->count() < $cantidad) {
                $indice = TramiteAusencia::query()->count() + 1;
                $tramite = Tramite::query()->create([
                    'public_id' => (string) Str::ulid(), 'codigo' => 'SYN-'.str_pad((string) $indice, 5, '0', STR_PAD_LEFT),
                    'tipo_tramite_id' => $tipo->id, 'estado_tramite_id' => $estado->id,
                    'unidad_organizacional_id' => $this->informatica->id, 'created_by' => $this->solicitante->id,
                ]);
                TramiteAusencia::query()->create([
                    'tramite_id' => $tramite->id, 'unidad_dotacion_id' => $this->informatica->id,
                    'funcionario_id' => $this->funcionario->id, 'fecha_desde' => today(),
                    'fecha_hasta' => today()->addDay(), 'modalidad_entrada' => 'SOLICITUD_AUTORIZACION',
                ]);
            }
            $consultas = 0;
            $ids = app(ConsultarBandejasAusencia::class)->ids($jefe, 'por_decidir');
            $medidas[$cantidad] = $consultas;
            $this->assertCount($cantidad, $ids);
            $individuales = Tramite::query()->whereIn('id', $ids)->with(['tipoTramite', 'estadoTramite', 'ausencia.funcionario', 'ausencia.unidadDotacion'])
                ->get()->filter(fn ($tramite) => Gate::forUser($jefe)->allows('autorizar-jefatura-ausencia', $tramite))->pluck('id')->all();
            $this->assertEqualsCanonicalizing($individuales, $ids);
        }
        $this->assertLessThanOrEqual($medidas[5] + 10, $medidas[25]);
        $jefe->removeRole('Jefatura');
        $this->assertSame([], app(ConsultarBandejasAusencia::class)->ids($jefe, 'por_decidir'));
        $this->assertFalse(Gate::forUser($jefe)->allows('autorizar-jefatura-ausencia', $tramite));
    }

    private function aprobarAusenciaFicticia(): Tramite
    {
        $this->seed(MotivosAusenciaSeeder::class);
        $tramite = $this->crearAusenciaConMotivo([
            'modalidad_entrada' => 'PREVIAMENTE_AUTORIZADA', 'referencia_autorizacion_previa' => 'Acta ficticia',
        ]);
        $this->actingAs($this->solicitante)->post(route('ausencias.enviar', $tramite))->assertRedirect();
        $gp = User::factory()->create(['active' => true]);
        $gp->assignRole('Gestión de Personas');
        $this->actingAs($gp)->post(route('ausencias.decidir', $tramite), ['accion' => 'VALIDAR_GP', 'antecedente_validado' => '1'])->assertRedirect();

        return $tramite->fresh();
    }

    private function crearAusenciaConMotivo(array $cambios = [], ?User $actor = null): Tramite
    {
        $this->actingAs($actor ?? $this->solicitante)->post(route('ausencias.store'), [
            ...$this->datos(), 'motivo_ausencia_id' => MotivoAusencia::query()->firstOrFail()->id, ...$cambios,
        ])->assertRedirect();

        return Tramite::query()->whereHas('tipoTramite', fn ($query) => $query->where('codigo', 'AUSENCIA'))->latest('id')->firstOrFail();
    }

    private function responsable(UnidadOrganizacional $unidad, TipoResponsabilidad $tipo = TipoResponsabilidad::TITULAR): array
    {
        $user = User::factory()->create(['active' => true]);
        $user->assignRole('Jefatura');
        $persona = Persona::query()->create(['rut' => sprintf('9%07d-0', $user->id), 'nombres' => 'Jefatura Ficticia', 'active' => true]);
        $user->update(['persona_id' => $persona->id]);
        $responsabilidad = UnidadResponsable::query()->create([
            'unidad_organizacional_id' => $unidad->id, 'persona_id' => $persona->id,
            'tipo' => $tipo, 'puede_aprobar' => true, 'vigente_desde' => today()->subYear(), 'created_by' => $user->id,
        ]);

        return [$user, $responsabilidad];
    }

    private function datos(): array
    {
        return ['unidad_dotacion_id' => $this->informatica->id, 'funcionario_id' => $this->funcionario->id, 'fecha_desde' => today()->toDateString(), 'fecha_hasta' => today()->addDays(2)->toDateString(), 'modalidad_entrada' => 'SOLICITUD_AUTORIZACION'];
    }

    private function busqueda(): array
    {
        return ['unidad_solicitante_id' => $this->informatica->id, 'unidad_dotacion_id' => $this->informatica->id, 'fecha_desde' => today()->toDateString(), 'buscar' => 'Funcionario'];
    }

    private function acceso(User $user, UnidadOrganizacional $unidad, AlcanceAccesoOperativo $alcance = AlcanceAccesoOperativo::SOLO_UNIDAD): void
    {
        UserUnidadAcceso::query()->create(['user_id' => $user->id, 'unidad_organizacional_id' => $unidad->id, 'alcance' => $alcance, 'vigente_desde' => today(), 'created_by' => $user->id]);
    }

    private function dotacion(Persona $persona, UnidadOrganizacional $unidad): void
    {
        PersonaUnidadVinculo::query()->create(['persona_id' => $persona->id, 'unidad_organizacional_id' => $unidad->id, 'estamento_id' => Estamento::query()->firstOrFail()->id, 'calidad_contractual_id' => CalidadContractual::query()->firstOrFail()->id, 'cargo_funcion' => 'Cargo ficticio', 'cargo_funcion_normalizado' => 'cargo ficticio', 'vigente_desde' => today()->subYear(), 'origen' => 'MANUAL', 'created_by' => $this->solicitante->id]);
    }
}

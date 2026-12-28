<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\ConsultaDocumentalContratoSeeder;
use Database\Seeders\RolesPermisosSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class RoleConsolidationTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_defines_the_institutional_roles_and_their_permissions(): void
    {
        $this->seed(RolesPermisosSeeder::class);
        $this->seed(RolesPermisosSeeder::class);

        $this->assertSame(
            ['Administrador', 'Funcionario', 'Gestión de Personas', 'Jefatura', 'Jefatura GP', 'Solicitante'],
            Role::query()->orderBy('name')->pluck('name')->all()
        );
        $this->assertSame([], Role::findByName('Funcionario')->permissions()->pluck('name')->all());
        $this->assertEqualsCanonicalizing(['respaldos.autorizar_externo'], Role::findByName('Jefatura GP')->permissions()->pluck('name')->all());
        $this->assertEqualsCanonicalizing([
            'contratos_respaldo.incorporar',
            'ausencias.autorizar_jefatura',
            'ausencias.ver_historial',
            'dotacion.ver',
            'estructura_organizacional.ver',
            'reemplazos.anular',
            'tramites.adjuntos.cargar',
            'tramites.adjuntos.descargar',
            'tramites.ver_unidades',
        ], Role::findByName('Jefatura')->permissions()->pluck('name')->all());
        $this->assertEqualsCanonicalizing([
            'ausencias.autorizar_jefatura',
            'ausencias.crear',
            'ausencias.editar',
            'ausencias.enviar',
            'ausencias.ver',
            'ausencias.ver_historial',
            'contratos_respaldo.crear',
            'contratos_respaldo.ver',
            'contratos_respaldo.consultar_documentos',
            'contratos_respaldo.editar',
            'contratos_respaldo.enviar',
            'dotacion.ver',
            'estructura_organizacional.ver',
            'personas.ver',
            'reemplazos.crear',
            'reemplazos.anular',
            'responsabilidades.ver',
            'solicitudes_respaldo.crear',
            'solicitudes_respaldo.ver',
            'solicitudes_respaldo.editar',
            'solicitudes_respaldo.enviar',
            'solicitudes_respaldo.cancelar',
            'solicitudes_respaldo.ver_recibidas',
            'tramites.adjuntos.cargar',
            'tramites.adjuntos.descargar',
            'tramites.crear',
            'tramites.ver_unidades',
        ], Role::findByName('Solicitante')->permissions()->pluck('name')->all());
        $this->assertEqualsCanonicalizing([
            'ausencias.validar_gp',
            'ausencias.ver_historial',
            'contratos_respaldo.revisar',
            'contratos_respaldo.decidir',
            'contratos_respaldo.cancelar',
            'contratos_respaldo.documentar',
            'contratos_respaldo.seguimiento_documental',
            'contratos_respaldo.registrar_firma',
            'contratos_respaldo.formalizar',
            'respaldos.ver',
            'respaldos.registrar',
            'respaldos.corregir',
            'respaldos.ver_historial',
            'respaldos.ver_adjuntos',
            'solicitudes_respaldo.revisar',
            'solicitudes_respaldo.decidir',
            'solicitudes_respaldo.asignar',
            'solicitudes_respaldo.asignar_directo',
            'solicitudes_respaldo.liberar',
            'solicitudes_respaldo.ver_recibidas',
            'dotacion.ver',
            'dotacion.ver_todas',
            'personas.gestionar',
            'personas.ver',
            'reemplazos.alcance_global',
            'reemplazos.formalizar',
            'reemplazos.generar_documento',
            'reemplazos.revisar',
            'reemplazos.anular',
            'reemplazos.anular_enviadas',
            'responsabilidades.ver',
            'tramites.adjuntos.anular',
            'tramites.adjuntos.cargar',
            'tramites.adjuntos.descargar',
            'tramites.ver_todos',
        ], Role::findByName('Gestión de Personas')->permissions()->pluck('name')->all());
        $this->assertFalse(Role::findByName('Solicitante')->hasPermissionTo('dotacion.ver_todas'));
        $this->assertFalse(Role::findByName('Funcionario')->hasPermissionTo('dotacion.ver_todas'));
        $this->assertFalse(Role::findByName('Jefatura')->hasAnyPermission(['reemplazos.revisar', 'reemplazos.generar_documento', 'reemplazos.formalizar', 'tramites.ver_todos']));
        $this->assertFalse(Role::findByName('Gestión de Personas')->hasPermissionTo('respaldos.autorizar_externo'));
        $this->assertFalse(Role::findByName('Jefatura GP')->hasAnyPermission(['respaldos.ver', 'respaldos.registrar', 'respaldos.corregir', 'tramites.ver_todos', 'solicitudes_respaldo.revisar', 'solicitudes_respaldo.asignar']));
        $this->assertFalse(Role::findByName('Solicitante')->hasAnyPermission(['respaldos.ver', 'respaldos.registrar', 'respaldos.corregir', 'respaldos.autorizar_externo']));
        $this->assertFalse(Role::findByName('Jefatura')->hasAnyPermission(['respaldos.ver', 'respaldos.registrar', 'respaldos.corregir', 'respaldos.autorizar_externo']));
        $this->assertFalse(Permission::query()->whereIn('name', ['tramites.ver_propios', 'tramites.ver_unidad'])->exists());
        $this->assertEqualsCanonicalizing(
            Permission::query()->whereNotIn('name', ['reemplazos.anular_enviadas', 'ausencias.crear', 'ausencias.editar', 'ausencias.ver', 'ausencias.enviar', 'ausencias.autorizar_jefatura', 'ausencias.validar_gp', 'ausencias.ver_historial', 'respaldos.ver', 'respaldos.registrar', 'respaldos.corregir', 'respaldos.autorizar_externo', 'respaldos.ver_historial', 'respaldos.ver_adjuntos', 'solicitudes_respaldo.crear', 'solicitudes_respaldo.ver', 'solicitudes_respaldo.editar', 'solicitudes_respaldo.enviar', 'solicitudes_respaldo.cancelar', 'solicitudes_respaldo.revisar', 'solicitudes_respaldo.decidir', 'solicitudes_respaldo.asignar', 'solicitudes_respaldo.asignar_directo', 'solicitudes_respaldo.liberar', 'solicitudes_respaldo.ver_recibidas', 'contratos_respaldo.crear', 'contratos_respaldo.ver', 'contratos_respaldo.consultar_documentos', 'contratos_respaldo.editar', 'contratos_respaldo.enviar', 'contratos_respaldo.revisar', 'contratos_respaldo.decidir', 'contratos_respaldo.cancelar', 'contratos_respaldo.documentar', 'contratos_respaldo.seguimiento_documental', 'contratos_respaldo.registrar_firma', 'contratos_respaldo.formalizar', 'contratos_respaldo.incorporar'])->pluck('name')->all(),
            Role::findByName('Administrador')->permissions()->pluck('name')->all(),
        );
        $this->assertFalse(Role::findByName('Administrador')->hasPermissionTo('reemplazos.anular_enviadas'));
        $this->assertFalse(Role::findByName('Administrador')->hasAnyPermission(['ausencias.crear', 'ausencias.editar', 'ausencias.ver', 'ausencias.enviar', 'ausencias.autorizar_jefatura', 'ausencias.validar_gp', 'ausencias.ver_historial']));
        $this->assertFalse(Role::findByName('Administrador')->hasAnyPermission(['respaldos.ver', 'respaldos.registrar', 'respaldos.corregir', 'respaldos.autorizar_externo', 'respaldos.ver_historial', 'respaldos.ver_adjuntos']));
        $this->assertFalse(Role::findByName('Administrador')->hasAnyPermission(['solicitudes_respaldo.crear', 'solicitudes_respaldo.ver', 'solicitudes_respaldo.editar', 'solicitudes_respaldo.enviar', 'solicitudes_respaldo.cancelar', 'solicitudes_respaldo.revisar', 'solicitudes_respaldo.decidir', 'solicitudes_respaldo.asignar', 'solicitudes_respaldo.asignar_directo', 'solicitudes_respaldo.liberar', 'solicitudes_respaldo.ver_recibidas']));
        $this->assertFalse(Role::findByName('Administrador')->hasAnyPermission(['contratos_respaldo.crear', 'contratos_respaldo.ver', 'contratos_respaldo.consultar_documentos', 'contratos_respaldo.editar', 'contratos_respaldo.enviar', 'contratos_respaldo.revisar', 'contratos_respaldo.decidir', 'contratos_respaldo.cancelar', 'contratos_respaldo.documentar', 'contratos_respaldo.seguimiento_documental', 'contratos_respaldo.registrar_firma', 'contratos_respaldo.formalizar', 'contratos_respaldo.incorporar']));
    }

    public function test_seeder_documental_es_aditivo_e_idempotente(): void
    {
        $this->seed(RolesPermisosSeeder::class);
        $solicitante = Role::findByName('Solicitante');
        $solicitante->revokePermissionTo('contratos_respaldo.consultar_documentos');
        $solicitante->givePermissionTo(Permission::findOrCreate('qa.permiso_ficticio', 'web'));
        $previos = $solicitante->permissions()->pluck('name')->all();
        $otros = Role::query()->where('name', '!=', 'Solicitante')->with('permissions')->get()
            ->mapWithKeys(fn ($rol) => [$rol->name => $rol->permissions->pluck('name')->sort()->values()->all()])->all();
        $this->seed(ConsultaDocumentalContratoSeeder::class);
        $this->seed(ConsultaDocumentalContratoSeeder::class);
        $this->assertEqualsCanonicalizing([...$previos, 'contratos_respaldo.consultar_documentos'], $solicitante->fresh()->permissions()->pluck('name')->all());
        foreach ($otros as $nombre => $permisos) {
            $this->assertSame($permisos, Role::findByName($nombre)->permissions()->pluck('name')->sort()->values()->all());
        }
    }

    public function test_user_can_have_jefatura_and_solicitante_without_creating_domain_records(): void
    {
        $this->seed(RolesPermisosSeeder::class);
        $user = User::factory()->create();

        $user->assignRole(['Jefatura', 'Solicitante']);

        $this->assertEqualsCanonicalizing(['Jefatura', 'Solicitante'], $user->getRoleNames()->all());
        $this->assertDatabaseCount('unidad_responsables', 0);
        $this->assertDatabaseCount('user_unidad_accesos', 0);
        $this->assertDatabaseCount('persona_unidad_vinculos', 0);
    }

    public function test_migration_consolidates_roles_preserving_jefatura_id_assignments_and_permissions(): void
    {
        Role::query()->where('name', 'Solicitante')->where('guard_name', 'web')->delete();

        foreach (['personas.ver', 'responsabilidades.ver', 'tramites.crear'] as $permission) {
            Permission::findOrCreate($permission, 'web');
        }

        $jefatura = Role::create(['name' => 'Jefatura', 'guard_name' => 'web']);
        $jefatura->givePermissionTo('personas.ver');
        $jefaturaUser = User::factory()->create();
        $jefaturaUser->assignRole($jefatura);

        $solicitante = Role::create(['name' => 'Solicitante', 'guard_name' => 'web']);
        $solicitante->givePermissionTo('responsabilidades.ver');
        $solicitanteUser = User::factory()->create();
        $solicitanteUser->assignRole($solicitante);

        $administrativo = Role::create(['name' => 'Administrativo', 'guard_name' => 'web']);
        $administrativo->givePermissionTo('tramites.crear');
        $administrativoUser = User::factory()->create();
        $administrativoUser->assignRole([$administrativo, $jefatura]);

        $migration = require database_path('migrations/2026_09_14_120000_consolidate_requester_roles.php');
        $migration->up();
        $migration->up();

        $role = Role::findByName('Solicitante');

        $this->assertSame($jefatura->id, $role->id);
        $this->assertFalse(Role::query()->whereIn('name', ['Jefatura', 'Administrativo'])->exists());
        $this->assertEqualsCanonicalizing(
            ['personas.ver', 'responsabilidades.ver', 'tramites.crear'],
            $role->permissions()->pluck('name')->all()
        );
        $this->assertTrue($jefaturaUser->fresh()->hasRole($role));
        $this->assertTrue($solicitanteUser->fresh()->hasRole($role));
        $this->assertTrue($administrativoUser->fresh()->hasRole($role));
        $this->assertCount(1, $administrativoUser->fresh()->roles);
    }
}

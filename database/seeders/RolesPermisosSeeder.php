<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolesPermisosSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $permissions = [
            'admin.usuarios',
            'admin.roles_permisos',
            'tramites.ver_unidades',
            'tramites.ver_todos',
            'tramites.crear',
            'ausencias.crear',
            'ausencias.editar',
            'ausencias.ver',
            'ausencias.enviar',
            'ausencias.autorizar_jefatura',
            'ausencias.validar_gp',
            'ausencias.ver_historial',
            'respaldos.ver',
            'respaldos.registrar',
            'respaldos.corregir',
            'respaldos.autorizar_externo',
            'respaldos.ver_historial',
            'respaldos.ver_adjuntos',
            'solicitudes_respaldo.crear',
            'solicitudes_respaldo.ver',
            'solicitudes_respaldo.editar',
            'solicitudes_respaldo.enviar',
            'solicitudes_respaldo.cancelar',
            'solicitudes_respaldo.revisar',
            'solicitudes_respaldo.decidir',
            'solicitudes_respaldo.asignar',
            'solicitudes_respaldo.asignar_directo',
            'solicitudes_respaldo.liberar',
            'solicitudes_respaldo.ver_recibidas',
            'contratos_respaldo.crear',
            'contratos_respaldo.ver',
            'contratos_respaldo.consultar_documentos',
            'contratos_respaldo.editar',
            'contratos_respaldo.enviar',
            'contratos_respaldo.revisar',
            'contratos_respaldo.decidir',
            'contratos_respaldo.cancelar',
            'contratos_respaldo.documentar',
            'contratos_respaldo.seguimiento_documental',
            'contratos_respaldo.registrar_firma',
            'contratos_respaldo.formalizar',
            'contratos_respaldo.incorporar',
            'tramites.adjuntos.cargar',
            'tramites.adjuntos.descargar',
            'tramites.adjuntos.anular',
            'reemplazos.crear',
            'reemplazos.anular',
            'reemplazos.revisar',
            'reemplazos.generar_documento',
            'reemplazos.formalizar',
            'reemplazos.alcance_global',
            'estructura_organizacional.ver',
            'estructura_organizacional.gestionar',
            'tipos_unidad_organizacional.gestionar',
            'responsabilidades.ver',
            'responsabilidades.gestionar',
            'accesos_operativos.ver',
            'accesos_operativos.gestionar',
            'dotacion.ver',
            'dotacion.ver_todas',
            'dotacion.gestionar',
            'calidades_contractuales.ver',
            'calidades_contractuales.gestionar',
            'personas.ver',
            'personas.gestionar',
        ];

        Permission::findOrCreate('reemplazos.anular_enviadas', 'web');

        foreach ($permissions as $permission) {
            Permission::findOrCreate($permission, 'web');
        }

        // El acceso funcional a ausencias no se concede por administración técnica.
        $adminPermissions = array_values(array_filter($permissions, fn (string $permission): bool => ! str_starts_with($permission, 'ausencias.')
            && ! str_starts_with($permission, 'respaldos.') && ! str_starts_with($permission, 'solicitudes_respaldo.')
            && ! str_starts_with($permission, 'contratos_respaldo.')));

        $rolePermissions = [
            'Jefatura GP' => ['respaldos.autorizar_externo'],
            'Administrador' => $adminPermissions,
            'Gestión de Personas' => [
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
                'contratos_respaldo.revisar',
                'contratos_respaldo.decidir',
                'contratos_respaldo.cancelar',
                'contratos_respaldo.documentar',
                'contratos_respaldo.seguimiento_documental',
                'contratos_respaldo.registrar_firma',
                'contratos_respaldo.formalizar',
                'ausencias.validar_gp',
                'ausencias.ver_historial',
                'dotacion.ver',
                'dotacion.ver_todas',
                'personas.gestionar',
                'personas.ver',
                'reemplazos.formalizar',
                'reemplazos.generar_documento',
                'reemplazos.revisar',
                'reemplazos.anular',
                'reemplazos.anular_enviadas',
                'reemplazos.alcance_global',
                'responsabilidades.ver',
                'tramites.adjuntos.anular',
                'tramites.adjuntos.cargar',
                'tramites.adjuntos.descargar',
                'tramites.ver_todos',
            ],
            'Solicitante' => [
                'solicitudes_respaldo.crear',
                'solicitudes_respaldo.ver',
                'solicitudes_respaldo.editar',
                'solicitudes_respaldo.enviar',
                'solicitudes_respaldo.cancelar',
                'solicitudes_respaldo.ver_recibidas',
                'contratos_respaldo.crear',
                'contratos_respaldo.ver',
                'contratos_respaldo.consultar_documentos',
                'contratos_respaldo.editar',
                'contratos_respaldo.enviar',
                'ausencias.ver_historial',
                'ausencias.enviar',
                'ausencias.autorizar_jefatura',
                'ausencias.crear',
                'ausencias.editar',
                'ausencias.ver',
                'dotacion.ver',
                'estructura_organizacional.ver',
                'personas.ver',
                'reemplazos.crear',
                'reemplazos.anular',
                'responsabilidades.ver',
                'tramites.adjuntos.cargar',
                'tramites.adjuntos.descargar',
                'tramites.crear',
                'tramites.ver_unidades',
            ],
            'Jefatura' => [
                'contratos_respaldo.incorporar',
                'ausencias.ver_historial',
                'ausencias.autorizar_jefatura',
                'dotacion.ver',
                'estructura_organizacional.ver',
                'reemplazos.anular',
                'tramites.adjuntos.cargar',
                'tramites.adjuntos.descargar',
                'tramites.ver_unidades',
            ],
            'Funcionario' => [],
        ];

        foreach ($rolePermissions as $roleName => $assignedPermissions) {
            Role::findOrCreate($roleName, 'web')->syncPermissions($assignedPermissions);
        }

        Permission::query()
            ->whereIn('name', ['tramites.ver_propios', 'tramites.ver_unidad'])
            ->where('guard_name', 'web')
            ->get()
            ->each->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}

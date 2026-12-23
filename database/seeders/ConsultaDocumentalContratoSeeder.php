<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class ConsultaDocumentalContratoSeeder extends Seeder
{
    public function run(): void
    {
        $permiso = Permission::findOrCreate('contratos_respaldo.consultar_documentos', 'web');
        Role::findByName('Solicitante', 'web')->givePermissionTo($permiso);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}

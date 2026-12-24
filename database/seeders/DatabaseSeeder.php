<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            RolesPermisosSeeder::class,
            CatalogosSeeder::class,
            CalidadesContractualesOficialesSeeder::class,
            TiposUnidadOrganizacionalSeeder::class,
            EstructuraOrganizacionalOficialSeeder::class,
            ReemplazosV2Seeder::class,
            AusenciaFundamentosSeeder::class,
            RespaldoAdministrativoSeeder::class,
            SolicitudRespaldoSeeder::class,
            ContratoRespaldoSeeder::class,
            AnulacionesTransitoriasV3Seeder::class,
            ClasificacionesAreaOficialesSeeder::class,
            TiposDocumentoSeeder::class,
            DocumentoPlantillaReemplazoV2Seeder::class,
            DocumentoPlantillaContratoPruebaSeeder::class,
            DocumentoPlantillaAusenciaPruebaSeeder::class,
            AdminUserSeeder::class,
        ]);
    }
}

<?php

namespace Database\Seeders;

use App\Models\DocumentoPlantilla;
use App\Models\TipoDocumento;
use App\Models\TipoTramite;
use Illuminate\Database\Seeder;

class DocumentoPlantillaContratoPruebaSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('testing') && ! (app()->environment('local') && config('rrhh.documentos_ficticios'))) {
            return;
        }

        $path = resource_path('views/pdf/contratos_respaldo/memorandum_prueba.blade.php');
        DocumentoPlantilla::query()->firstOrCreate(
            ['codigo' => 'CONTRATO_MEMORANDUM_NO_OFICIAL', 'version' => 1],
            [
                'tipo_tramite_id' => TipoTramite::query()->where('codigo', 'CONTRATO_RESPALDO')->firstOrFail()->id,
                'tipo_documento_id' => TipoDocumento::query()->where('codigo', 'DOCUMENTO_GENERADO')->firstOrFail()->id,
                'nombre' => 'Memorándum de contratación NO OFICIAL · solo pruebas',
                'template_path' => 'pdf.contratos_respaldo.memorandum_prueba',
                'mime_type' => 'application/pdf', 'sha256' => hash_file('sha256', $path), 'active' => true,
            ],
        );
        $path = resource_path('views/pdf/contratos_respaldo/memorandum_institucional.blade.php');
        DocumentoPlantilla::query()->firstOrCreate(
            ['codigo' => 'CONTRATO_MEMORANDUM_NO_OFICIAL', 'version' => 2],
            [
                'tipo_tramite_id' => TipoTramite::query()->where('codigo', 'CONTRATO_RESPALDO')->firstOrFail()->id,
                'tipo_documento_id' => TipoDocumento::query()->where('codigo', 'DOCUMENTO_GENERADO')->firstOrFail()->id,
                'nombre' => 'Memorándum institucional NO OFICIAL · solo pruebas',
                'template_path' => 'pdf.contratos_respaldo.memorandum_institucional',
                'mime_type' => 'application/pdf', 'sha256' => hash_file('sha256', $path), 'active' => true,
            ],
        );
        $path = resource_path('views/pdf/contratos_respaldo/memorandum_institucional_v3.blade.php');
        DocumentoPlantilla::query()->firstOrCreate(
            ['codigo' => 'CONTRATO_MEMORANDUM_NO_OFICIAL', 'version' => 3],
            [
                'tipo_tramite_id' => TipoTramite::query()->where('codigo', 'CONTRATO_RESPALDO')->firstOrFail()->id,
                'tipo_documento_id' => TipoDocumento::query()->where('codigo', 'DOCUMENTO_GENERADO')->firstOrFail()->id,
                'nombre' => 'Memorándum institucional NO OFICIAL · solo pruebas',
                'template_path' => 'pdf.contratos_respaldo.memorandum_institucional_v3',
                'mime_type' => 'application/pdf', 'sha256' => hash_file('sha256', $path), 'active' => true,
            ],
        );
        $path = resource_path('views/pdf/contratos_respaldo/memorandum_institucional_v4.blade.php');
        DocumentoPlantilla::query()->firstOrCreate(
            ['codigo' => 'CONTRATO_MEMORANDUM_NO_OFICIAL', 'version' => 4],
            [
                'tipo_tramite_id' => TipoTramite::query()->where('codigo', 'CONTRATO_RESPALDO')->firstOrFail()->id,
                'tipo_documento_id' => TipoDocumento::query()->where('codigo', 'DOCUMENTO_GENERADO')->firstOrFail()->id,
                'nombre' => 'Memorándum institucional NO OFICIAL · solo pruebas',
                'template_path' => 'pdf.contratos_respaldo.memorandum_institucional_v4',
                'mime_type' => 'application/pdf', 'sha256' => hash_file('sha256', $path), 'active' => true,
            ],
        );
    }
}

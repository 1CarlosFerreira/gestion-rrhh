<?php

namespace Database\Seeders;

use App\Models\DocumentoPlantilla;
use App\Models\TipoDocumento;
use App\Models\TipoTramite;
use Illuminate\Database\Seeder;

class DocumentoPlantillaAusenciaPruebaSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('testing') && ! (app()->environment('local') && config('rrhh.documentos_ficticios'))) {
            return;
        }

        $path = resource_path('views/pdf/ausencias/documento_institucional.blade.php');
        DocumentoPlantilla::query()->firstOrCreate(['codigo' => 'AUSENCIA_DOCUMENTO_NO_OFICIAL', 'version' => 1], [
            'tipo_tramite_id' => TipoTramite::query()->where('codigo', 'AUSENCIA')->firstOrFail()->id,
            'tipo_documento_id' => TipoDocumento::query()->where('codigo', 'DOCUMENTO_GENERADO')->firstOrFail()->id,
            'nombre' => 'Documento de ausencia NO OFICIAL · solo pruebas',
            'template_path' => 'pdf.ausencias.documento_institucional',
            'mime_type' => 'application/pdf', 'sha256' => hash_file('sha256', $path), 'active' => true,
        ]);
        $path = resource_path('views/pdf/ausencias/documento_institucional_v2.blade.php');
        DocumentoPlantilla::query()->firstOrCreate(['codigo' => 'AUSENCIA_DOCUMENTO_NO_OFICIAL', 'version' => 2], [
            'tipo_tramite_id' => TipoTramite::query()->where('codigo', 'AUSENCIA')->firstOrFail()->id,
            'tipo_documento_id' => TipoDocumento::query()->where('codigo', 'DOCUMENTO_GENERADO')->firstOrFail()->id,
            'nombre' => 'Documento de ausencia NO OFICIAL · solo pruebas',
            'template_path' => 'pdf.ausencias.documento_institucional_v2',
            'mime_type' => 'application/pdf', 'sha256' => hash_file('sha256', $path), 'active' => true,
        ]);
        $path = resource_path('views/pdf/ausencias/documento_institucional_v3.blade.php');
        DocumentoPlantilla::query()->firstOrCreate(['codigo' => 'AUSENCIA_DOCUMENTO_NO_OFICIAL', 'version' => 3], [
            'tipo_tramite_id' => TipoTramite::query()->where('codigo', 'AUSENCIA')->firstOrFail()->id,
            'tipo_documento_id' => TipoDocumento::query()->where('codigo', 'DOCUMENTO_GENERADO')->firstOrFail()->id,
            'nombre' => 'Documento de ausencia NO OFICIAL · solo pruebas',
            'template_path' => 'pdf.ausencias.documento_institucional_v3',
            'mime_type' => 'application/pdf', 'sha256' => hash_file('sha256', $path), 'active' => true,
        ]);
    }
}

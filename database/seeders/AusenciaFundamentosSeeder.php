<?php

namespace Database\Seeders;

use App\Models\EstadoTramite;
use App\Models\TipoTramite;
use Illuminate\Database\Seeder;

class AusenciaFundamentosSeeder extends Seeder
{
    public function run(): void
    {
        $tipo = TipoTramite::query()->updateOrCreate(['codigo' => 'AUSENCIA'], ['nombre' => 'Gestión de Ausencia', 'activo' => true]);
        EstadoTramite::query()->updateOrCreate(
            ['tipo_tramite_id' => $tipo->id, 'codigo' => 'BORRADOR'],
            ['nombre' => 'Borrador', 'orden' => 1, 'activo' => true],
        );
    }
}

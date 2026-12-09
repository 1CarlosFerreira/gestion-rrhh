<?php

namespace Database\Seeders;

use App\Models\MotivoAusencia;
use Illuminate\Database\Seeder;

class MotivosAusenciaSeeder extends Seeder
{
    public function run(): void
    {
        $motivos = [
            'FER_LEGAL' => 'Feriado legal (vacaciones)',
            'PER_ADMIN' => 'Permiso administrativo',
            'LIC_MEDICA' => 'Licencia médica',
            'PER_SIN_GOCE' => 'Permiso sin goce de remuneraciones',
            'DESC_COMP' => 'Descanso compensatorio',
            'PER_MATERNAL' => 'Permiso maternal',
            'PER_PATERNAL' => 'Permiso paternal',
            'COM_SERVICIO' => 'Comisión de servicio',
            'OTRO' => 'Otro permiso autorizado',
        ];

        foreach ($motivos as $codigo => $nombre) {
            MotivoAusencia::query()->firstOrCreate(
                ['codigo' => $codigo],
                ['nombre' => $nombre, 'orden' => array_search($codigo, array_keys($motivos), true) + 1, 'activo' => true],
            );
        }
    }
}

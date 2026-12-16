<?php

namespace Database\Seeders;

use App\Models\EstadoTramite;
use App\Models\TipoTramite;
use App\Models\TransicionEstado;
use Illuminate\Database\Seeder;

class RespaldoAdministrativoSeeder extends Seeder
{
    public function run(): void
    {
        $tipo = TipoTramite::query()->updateOrCreate(['codigo' => 'RESPALDO_ADMINISTRATIVO'], ['nombre' => 'Respaldo administrativo', 'activo' => true]);
        $estados = [];
        foreach (['PENDIENTE_AUTORIZACION' => 'Pendiente de autorización', 'DISPONIBLE' => 'Disponible', 'RECHAZADO' => 'Rechazado'] as $codigo => $nombre) {
            $estados[$codigo] = EstadoTramite::query()->updateOrCreate(
                ['tipo_tramite_id' => $tipo->id, 'codigo' => $codigo],
                ['nombre' => $nombre, 'orden' => count($estados) + 1, 'activo' => true],
            );
        }
        foreach ([['AUTORIZAR_EXTERNO', 'DISPONIBLE', false], ['RECHAZAR_EXTERNO', 'RECHAZADO', true]] as [$accion, $destino, $observacion]) {
            TransicionEstado::query()->updateOrCreate(
                ['tipo_tramite_id' => $tipo->id, 'estado_origen_id' => $estados['PENDIENTE_AUTORIZACION']->id, 'codigo_accion' => $accion],
                ['estado_destino_id' => $estados[$destino]->id, 'permiso_requerido' => 'respaldos.autorizar_externo', 'requiere_observacion' => $observacion, 'activo' => true],
            );
        }
    }
}

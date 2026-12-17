<?php

namespace Database\Seeders;

use App\Models\EstadoTramite;
use App\Models\TipoTramite;
use App\Models\TransicionEstado;
use Illuminate\Database\Seeder;

class SolicitudRespaldoSeeder extends Seeder
{
    public function run(): void
    {
        $tipo = TipoTramite::query()->updateOrCreate(['codigo' => 'SOLICITUD_RESPALDO'], ['nombre' => 'Solicitud de respaldos', 'activo' => true]);
        $estados = [];
        foreach (['BORRADOR' => 'Borrador', 'ENVIADA_GESTION_PERSONAS' => 'Enviada a Gestión de Personas',
            'DEVUELTA_PARA_CORRECCION' => 'Devuelta para corrección', 'RECHAZADA' => 'Rechazada',
            'ATENDIDA' => 'Atendida', 'CANCELADA' => 'Cancelada'] as $codigo => $nombre) {
            $estados[$codigo] = EstadoTramite::query()->updateOrCreate(
                ['tipo_tramite_id' => $tipo->id, 'codigo' => $codigo],
                ['nombre' => $nombre, 'orden' => count($estados) + 1, 'activo' => true],
            );
        }
        $transiciones = [
            ['BORRADOR', 'ENVIAR', 'ENVIADA_GESTION_PERSONAS', 'solicitudes_respaldo.enviar', false],
            ['DEVUELTA_PARA_CORRECCION', 'REENVIAR', 'ENVIADA_GESTION_PERSONAS', 'solicitudes_respaldo.enviar', false],
            ['ENVIADA_GESTION_PERSONAS', 'DEVOLVER', 'DEVUELTA_PARA_CORRECCION', 'solicitudes_respaldo.decidir', true],
            ['ENVIADA_GESTION_PERSONAS', 'RECHAZAR', 'RECHAZADA', 'solicitudes_respaldo.decidir', true],
            ['ENVIADA_GESTION_PERSONAS', 'COMPLETAR', 'ATENDIDA', 'solicitudes_respaldo.asignar', false],
            ['ATENDIDA', 'REABRIR', 'ENVIADA_GESTION_PERSONAS', 'solicitudes_respaldo.liberar', true],
            ['BORRADOR', 'CANCELAR', 'CANCELADA', 'solicitudes_respaldo.cancelar', true],
            ['DEVUELTA_PARA_CORRECCION', 'CANCELAR', 'CANCELADA', 'solicitudes_respaldo.cancelar', true],
            ['ENVIADA_GESTION_PERSONAS', 'CANCELAR', 'CANCELADA', 'solicitudes_respaldo.cancelar', true],
        ];
        foreach ($transiciones as [$origen, $accion, $destino, $permiso, $motivo]) {
            TransicionEstado::query()->updateOrCreate(
                ['tipo_tramite_id' => $tipo->id, 'estado_origen_id' => $estados[$origen]->id, 'codigo_accion' => $accion],
                ['estado_destino_id' => $estados[$destino]->id, 'permiso_requerido' => $permiso,
                    'requiere_observacion' => $motivo, 'activo' => true],
            );
        }
    }
}

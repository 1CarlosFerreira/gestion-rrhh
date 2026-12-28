<?php

namespace Database\Seeders;

use App\Models\EstadoTramite;
use App\Models\TipoTramite;
use App\Models\TransicionEstado;
use Illuminate\Database\Seeder;

class ContratoRespaldoSeeder extends Seeder
{
    public function run(): void
    {
        $tipo = TipoTramite::query()->updateOrCreate(['codigo' => 'CONTRATO_RESPALDO'], ['nombre' => 'Contrato desde respaldo', 'activo' => true]);
        $estados = [];
        foreach (['BORRADOR' => 'Borrador', 'ENVIADA_GP' => 'Enviada a Gestión de Personas',
            'DEVUELTA_PARA_CORRECCION' => 'Devuelta para corrección', 'APROBADA_PARA_DOCUMENTO' => 'Aprobada para documento',
            'CANCELADA' => 'Cancelada', 'FORMALIZADA' => 'Contratación formalizada',
            'INCORPORADA' => 'Incorporación confirmada', 'NO_PRESENTACION' => 'No presentación informada'] as $codigo => $nombre) {
            $estados[$codigo] = EstadoTramite::query()->updateOrCreate(
                ['tipo_tramite_id' => $tipo->id, 'codigo' => $codigo],
                ['nombre' => $nombre, 'orden' => count($estados) + 1, 'activo' => true],
            );
        }
        foreach ([
            ['APROBADA_PARA_DOCUMENTO', 'FORMALIZAR', 'FORMALIZADA', 'contratos_respaldo.formalizar', false],
            ['FORMALIZADA', 'CONFIRMAR_INCORPORACION', 'INCORPORADA', 'contratos_respaldo.incorporar', false],
            ['FORMALIZADA', 'INFORMAR_RETRASO', 'FORMALIZADA', 'contratos_respaldo.incorporar', true],
            ['FORMALIZADA', 'INFORMAR_NO_PRESENTACION', 'NO_PRESENTACION', 'contratos_respaldo.incorporar', true],
            ['BORRADOR', 'ENVIAR', 'ENVIADA_GP', 'contratos_respaldo.enviar', false],
            ['DEVUELTA_PARA_CORRECCION', 'REENVIAR', 'ENVIADA_GP', 'contratos_respaldo.enviar', false],
            ['ENVIADA_GP', 'DEVOLVER', 'DEVUELTA_PARA_CORRECCION', 'contratos_respaldo.decidir', true],
            ['ENVIADA_GP', 'APROBAR', 'APROBADA_PARA_DOCUMENTO', 'contratos_respaldo.decidir', false],
            ['BORRADOR', 'CANCELAR', 'CANCELADA', 'contratos_respaldo.cancelar', true],
            ['DEVUELTA_PARA_CORRECCION', 'CANCELAR', 'CANCELADA', 'contratos_respaldo.cancelar', true],
            ['ENVIADA_GP', 'CANCELAR', 'CANCELADA', 'contratos_respaldo.cancelar', true],
            ['APROBADA_PARA_DOCUMENTO', 'CANCELAR', 'CANCELADA', 'contratos_respaldo.cancelar', true],
            ['APROBADA_PARA_DOCUMENTO', 'DEVOLVER_DOCUMENTO', 'DEVUELTA_PARA_CORRECCION', 'contratos_respaldo.documentar', true],
        ] as [$origen, $accion, $destino, $permiso, $observacion]) {
            TransicionEstado::query()->updateOrCreate(
                ['tipo_tramite_id' => $tipo->id, 'estado_origen_id' => $estados[$origen]->id, 'codigo_accion' => $accion],
                ['estado_destino_id' => $estados[$destino]->id, 'permiso_requerido' => $permiso,
                    'requiere_observacion' => $observacion, 'activo' => true],
            );
        }
    }
}

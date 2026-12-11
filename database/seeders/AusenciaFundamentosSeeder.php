<?php

namespace Database\Seeders;

use App\Models\EstadoTramite;
use App\Models\TipoTramite;
use App\Models\TransicionEstado;
use Illuminate\Database\Seeder;

class AusenciaFundamentosSeeder extends Seeder
{
    public function run(): void
    {
        $tipo = TipoTramite::query()->updateOrCreate(['codigo' => 'AUSENCIA'], ['nombre' => 'Gestión de Ausencia', 'activo' => true]);
        $estados = [];
        foreach (['BORRADOR' => 'Borrador', 'ENVIADA_JEFATURA' => 'Pendiente de jefatura', 'ENVIADA_GESTION_PERSONAS' => 'Pendiente de Gestión de Personas', 'DEVUELTA_PARA_CORRECCION' => 'Devuelta para corrección', 'APROBADA' => 'Aprobada'] as $codigo => $nombre) {
            $estados[$codigo] = EstadoTramite::query()->updateOrCreate(
                ['tipo_tramite_id' => $tipo->id, 'codigo' => $codigo],
                ['nombre' => $nombre, 'orden' => count($estados) + 1, 'activo' => true],
            );
        }
        foreach (['BORRADOR', 'DEVUELTA_PARA_CORRECCION'] as $origen) {
            foreach ([['ENVIADA_JEFATURA', 'ENVIAR_A_JEFATURA'], ['ENVIADA_GESTION_PERSONAS', 'ENVIAR_A_GP']] as [$destino, $accion]) {
                $this->transicion($tipo->id, $estados[$origen], $estados[$destino], $accion, 'ausencias.enviar');
            }
        }
        $this->transicion($tipo->id, $estados['ENVIADA_JEFATURA'], $estados['ENVIADA_GESTION_PERSONAS'], 'AUTORIZAR_JEFATURA', 'ausencias.autorizar_jefatura');
        $this->transicion($tipo->id, $estados['ENVIADA_JEFATURA'], $estados['DEVUELTA_PARA_CORRECCION'], 'DEVOLVER_JEFATURA', 'ausencias.autorizar_jefatura', true);
        $this->transicion($tipo->id, $estados['ENVIADA_GESTION_PERSONAS'], $estados['APROBADA'], 'VALIDAR_GP', 'ausencias.validar_gp');
        $this->transicion($tipo->id, $estados['ENVIADA_GESTION_PERSONAS'], $estados['DEVUELTA_PARA_CORRECCION'], 'DEVOLVER_GP', 'ausencias.validar_gp', true);
    }

    private function transicion(int $tipoId, EstadoTramite $origen, EstadoTramite $destino, string $accion, string $permiso, bool $observacion = false): void
    {
        TransicionEstado::query()->updateOrCreate(
            ['tipo_tramite_id' => $tipoId, 'estado_origen_id' => $origen->id, 'codigo_accion' => $accion],
            ['estado_destino_id' => $destino->id, 'permiso_requerido' => $permiso, 'requiere_observacion' => $observacion, 'activo' => true],
        );
    }
}

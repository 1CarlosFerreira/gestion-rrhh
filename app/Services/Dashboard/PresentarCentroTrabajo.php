<?php

namespace App\Services\Dashboard;

use App\Models\Tramite;
use App\Models\User;

class PresentarCentroTrabajo
{
    public function fila(Tramite $tramite, User $actor, bool $tarea): array
    {
        if ($tarea && $tramite->respaldoAdministrativo?->relationLoaded('asignaciones') && ($asignacion = $tramite->respaldoAdministrativo->asignaciones->first())) {
            return [
                'proceso' => 'Contrataciones',
                'codigo' => $tramite->codigo,
                'unidad' => $asignacion->unidadReceptora->nombre,
                'estado' => 'Respaldo recibido',
                'accion' => 'Iniciar contratación',
                'fecha' => $asignacion->asignado_at,
                'href' => route('contratos-respaldo.index', ['asignacion' => $asignacion->id]),
                'origen' => 'Unidad autorizada',
            ];
        }
        $proceso = $tramite->tipoTramite->codigo;
        $estado = $tramite->estadoTramite->codigo;
        $accion = 'Consultar';
        $href = match ($proceso) {
            'AUSENCIA' => route($estado === 'APROBADA' ? 'ausencias.historial' : 'ausencias.resumen', $tramite),
            'RESPALDO_ADMINISTRATIVO' => route('respaldos.show', $tramite),
            'SOLICITUD_RESPALDO' => route('solicitudes-respaldo.show', $tramite->solicitudRespaldo),
            'CONTRATO_RESPALDO' => route('contratos-respaldo.show', $tramite->contratoRespaldo),
            default => route('reemplazos.show', $tramite),
        };

        if ($tarea) {
            [$accion, $href] = match ($proceso) {
                'AUSENCIA' => $this->accionAusencia($tramite, $estado),
                'RESPALDO_ADMINISTRATIVO' => ['Autorizar respaldo', $href],
                'SOLICITUD_RESPALDO' => $estado === 'DEVUELTA_PARA_CORRECCION'
                    ? ['Corregir solicitud', route('solicitudes-respaldo.edit', $tramite->solicitudRespaldo)]
                    : ['Revisar solicitud', $href],
                'CONTRATO_RESPALDO' => match ($estado) {
                    'BORRADOR' => ['Continuar contratación', $href],
                    'DEVUELTA_PARA_CORRECCION' => ['Corregir contrato', $href],
                    'APROBADA_PARA_DOCUMENTO' => ['Gestionar documento', $href],
                    default => ['Revisar contrato', $href],
                },
                default => $estado === 'DEVUELTA_PARA_CORRECCION'
                    ? ['Corregir reemplazo', route('reemplazos.edit', $tramite)]
                    : ['Revisar reemplazo', route('gestion-personas.reemplazos.show', $tramite)],
            };
        }

        return [
            'proceso' => ConsultarCentroTrabajo::PROCESOS[$proceso] ?? $tramite->tipoTramite->nombre,
            'codigo' => $tramite->codigo,
            'unidad' => $tramite->unidadOrganizacional?->nombre ?? 'Sin unidad',
            'estado' => $tramite->estadoTramite->nombre,
            'accion' => $accion,
            'fecha' => $tramite->submitted_at ?? $tramite->updated_at,
            'href' => $href,
            'origen' => $tramite->created_by === $actor->id ? 'Propia' : ($tarea ? 'Bajo revisión' : 'Unidad autorizada'),
        ];
    }

    private function accionAusencia(Tramite $tramite, string $estado): array
    {
        if ($estado === 'DEVUELTA_PARA_CORRECCION') {
            return ['Corregir ausencia', route('ausencias.edit', $tramite)];
        }
        if ($estado === 'ENVIADA_JEFATURA') {
            return ['Autorizar ausencia', route('ausencias.decision', $tramite)];
        }
        if ($estado === 'ENVIADA_GESTION_PERSONAS') {
            return ['Validar ausencia', route('ausencias.decision', $tramite)];
        }

        return ['Consultar', route('ausencias.resumen', $tramite)];
    }
}

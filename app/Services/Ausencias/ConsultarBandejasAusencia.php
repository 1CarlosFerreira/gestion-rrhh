<?php

namespace App\Services\Ausencias;

use App\Models\Tramite;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

class ConsultarBandejasAusencia
{
    public const BANDEJAS = ['resumen', 'por_completar', 'en_tramite', 'por_decidir', 'por_validar', 'historial'];

    private array $cache = [];

    private ?array $contextoAutoridad = null;

    public function __construct(private readonly AutoridadAusenciaService $autoridad) {}

    public function ids(User $actor, string $bandeja): array
    {
        if (! $actor->active || ! in_array($bandeja, self::BANDEJAS, true)) {
            return [];
        }

        $clave = $actor->id.':'.$bandeja;
        if (isset($this->cache[$clave])) {
            return $this->cache[$clave];
        }

        $estados = match ($bandeja) {
            'resumen' => ['BORRADOR', 'DEVUELTA_PARA_CORRECCION', 'ENVIADA_JEFATURA', 'ENVIADA_GESTION_PERSONAS'],
            'por_completar' => ['BORRADOR', 'DEVUELTA_PARA_CORRECCION'],
            'en_tramite' => ['ENVIADA_JEFATURA', 'ENVIADA_GESTION_PERSONAS'],
            'por_decidir' => ['ENVIADA_JEFATURA'],
            'por_validar' => ['ENVIADA_GESTION_PERSONAS'],
            default => ['APROBADA'],
        };

        $ids = [];
        $contextoAutoridad = in_array($bandeja, ['por_decidir', 'historial'], true) && $actor->can('ausencias.autorizar_jefatura')
            ? $this->contextoAutoridad ??= $this->autoridad->contextoBandeja() : null;
        Tramite::query()->whereHas('tipoTramite', fn ($query) => $query->where('codigo', 'AUSENCIA'))
            ->whereHas('estadoTramite', fn ($query) => $query->whereIn('codigo', $estados))
            ->whereHas('ausencia')
            ->when($bandeja === 'por_validar', fn ($query) => $query->whereHas('ausencia', fn ($detalle) => $detalle->where('funcionario_id', '!=', $actor->persona_id ?? 0)))
            ->when($bandeja === 'historial' && $actor->hasRole('Gestión de Personas') && ! $actor->hasAnyRole(['Solicitante', 'Jefatura']), fn ($query) => $query->whereHas('ausencia', fn ($detalle) => $detalle->where('funcionario_id', '!=', $actor->persona_id ?? 0)))
            ->with(['tipoTramite', 'estadoTramite', 'unidadOrganizacional', 'ausencia.funcionario', 'ausencia.unidadDotacion'])
            ->chunkById(100, function ($tramites) use ($actor, $bandeja, $contextoAutoridad, &$ids): void {
                foreach ($tramites as $tramite) {
                    $permiso = match ($bandeja) {
                        'resumen' => Gate::forUser($actor)->allows('ver-resumen-ausencia', $tramite),
                        'por_completar' => Gate::forUser($actor)->allows('editar-ausencia', $tramite),
                        'en_tramite' => Gate::forUser($actor)->allows('ver-ausencia', $tramite),
                        'por_decidir' => Gate::forUser($actor)->allows('autorizar-jefatura-ausencia', [$tramite, $contextoAutoridad]),
                        'por_validar' => Gate::forUser($actor)->allows('validar-gp-ausencia', $tramite),
                        default => Gate::forUser($actor)->allows('ver-historial-ausencia', [$tramite, $contextoAutoridad]),
                    };
                    if ($permiso) {
                        $ids[] = $tramite->id;
                    }
                }
            });

        return $this->cache[$clave] = $ids;
    }

    public function consulta(array $ids, array $filtros = [])
    {
        $buscar = trim((string) ($filtros['buscar'] ?? ''));

        return Tramite::query()->whereIn('id', $ids)
            ->with(['tipoTramite', 'estadoTramite', 'unidadOrganizacional', 'ausencia.funcionario', 'ausencia.unidadDotacion'])
            ->when($buscar !== '', fn ($query) => $query->where('codigo', 'like', '%'.addcslashes($buscar, '%_\\').'%'))
            ->when($filtros['estado'] ?? null, fn ($query, $codigo) => $query->whereHas('estadoTramite', fn ($estado) => $estado->where('codigo', $codigo)))
            ->when($filtros['unidad'] ?? null, fn ($query, $id) => $query->where('unidad_organizacional_id', $id))
            ->when($filtros['fecha_desde'] ?? null, fn ($query, $fecha) => $query->whereDate('created_at', '>=', $fecha))
            ->when($filtros['fecha_hasta'] ?? null, fn ($query, $fecha) => $query->whereDate('created_at', '<=', $fecha))
            ->orderByDesc('updated_at')->orderByDesc('id');
    }
}

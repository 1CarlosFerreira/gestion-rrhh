<?php

namespace App\Services\Ausencias;

use App\Enums\AlcanceAccesoOperativo;
use App\Enums\TipoResponsabilidad;
use App\Models\MotivoAusencia;
use App\Models\Persona;
use App\Models\UnidadOrganizacional;
use App\Models\User;
use App\Services\Accesos\AccesoOperativoService;
use App\Services\EstructuraOrganizacionalService;
use App\Support\Rut\Rut;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class ContextoAusenciaService
{
    public function __construct(
        private readonly AccesoOperativoService $accesos,
        private readonly EstructuraOrganizacionalService $estructura,
    ) {}

    /** Solo las unidades asignadas directamente son contextos solicitantes. */
    public function contextosSolicitantes(User $actor): Collection
    {
        if (! $actor->active) {
            return collect();
        }

        $contextos = $this->accesos->accesosVigentes($actor, now())
            ->pluck('unidad')
            ->filter(fn ($unidad) => $unidad?->activo === true)
            ->keyBy('id');

        if ($actor->persona_id !== null) {
            $responsabilidades = $actor->persona->responsabilidades()
                ->with('unidad')
                ->vigentesEn(now())
                ->whereIn('tipo', [TipoResponsabilidad::TITULAR->value, TipoResponsabilidad::SUBROGANTE->value])
                ->where('puede_aprobar', true)
                ->get();
            foreach ($responsabilidades as $responsabilidad) {
                if ($responsabilidad->unidad?->activo) {
                    $contextos->put($responsabilidad->unidad->id, $responsabilidad->unidad);
                }
            }
        }

        return $contextos->values();
    }

    public function puedeVer(User $actor, UnidadOrganizacional $solicitante): bool
    {
        return $actor->active
            && $actor->can('ausencias.ver')
            && $this->contextosSolicitantes($actor)->contains('id', $solicitante->id);
    }

    /** Alcance de resumen, independiente del permiso de editar o consultar el expediente. */
    public function puedeVerResumen(User $actor, UnidadOrganizacional $solicitante, UnidadOrganizacional $dotacion): bool
    {
        return $this->puedeVer($actor, $solicitante)
            || ($actor->active && $actor->can('ausencias.ver')
                && $this->accesos->tieneAcceso($actor, $dotacion, now()));
    }

    public function unidadesConResumen(User $actor): Collection
    {
        if (! $actor->active || ! $actor->can('ausencias.ver')) {
            return collect();
        }

        return $this->accesos->unidadesAccesibles($actor, now());
    }

    public function unidadesDotacion(User $actor, int $solicitanteId): Collection
    {
        $solicitante = $this->contextosSolicitantes($actor)->firstWhere('id', $solicitanteId);
        if ($solicitante === null) {
            throw new AuthorizationException('La unidad solicitante no está autorizada.');
        }

        $unidades = collect([$solicitante]);
        if ($this->accesos->accesosVigentes($actor, now())->contains(fn ($acceso) => $acceso->unidad_organizacional_id === $solicitante->id
            && $acceso->alcance === AlcanceAccesoOperativo::UNIDAD_Y_DESCENDIENTES)) {
            $unidades = $unidades->concat($this->estructura->descendientes($solicitante));
        }

        return $unidades->filter(fn ($unidad) => $unidad->activo)->unique('id')->values();
    }

    public function preparar(User $actor, array $entrada): array
    {
        $datos = Validator::make($entrada, [
            'unidad_solicitante_id' => ['nullable', 'integer', 'min:1'],
            'unidad_dotacion_id' => ['required', 'integer', 'min:1'],
            'funcionario_id' => ['required', 'integer', 'min:1'],
            'motivo_ausencia_id' => ['nullable', 'integer', 'min:1'],
            'fecha_desde' => ['required', 'date_format:Y-m-d'],
            'fecha_hasta' => ['required', 'date_format:Y-m-d', 'after_or_equal:fecha_desde'],
            'justificacion' => ['nullable', 'string', 'max:5000'],
            'modalidad_entrada' => ['required', 'in:SOLICITUD_AUTORIZACION,PREVIAMENTE_AUTORIZADA'],
            'referencia_autorizacion_previa' => ['nullable', 'string', 'max:255'],
            'candidato_persona_id' => ['nullable', 'integer', 'min:1'],
            'candidato_nuevo_rut' => ['nullable', 'string', 'max:20'],
            'candidato_nuevo_nombre' => ['nullable', 'string', 'max:255'],
        ])->validate();

        $contextos = $this->contextosSolicitantes($actor);
        if ($contextos->isEmpty()) {
            throw new AuthorizationException('No posee contexto solicitante autorizado.');
        }
        $idSolicitante = $datos['unidad_solicitante_id'] ?? null;
        if ($idSolicitante === null && $contextos->count() !== 1) {
            throw ValidationException::withMessages(['unidad_solicitante_id' => 'Seleccione un contexto solicitante autorizado.']);
        }
        $solicitante = $idSolicitante === null ? $contextos->first() : $contextos->firstWhere('id', $idSolicitante);
        if ($solicitante === null) {
            throw new AuthorizationException('La unidad solicitante no está autorizada.');
        }

        $dotacion = UnidadOrganizacional::query()->whereKey($datos['unidad_dotacion_id'])->where('activo', true)->first();
        if ($dotacion === null || ! $this->puedeOperarDotacion($actor, $solicitante, $dotacion)) {
            throw new AuthorizationException('La unidad de dotación no está autorizada.');
        }
        $funcionarioValido = Persona::query()->whereKey($datos['funcionario_id'])->where('active', true)
            ->whereHas('vinculosDotacion', fn ($query) => $query
                ->where('unidad_organizacional_id', $dotacion->id)
                ->vigentesEn($datos['fecha_desde']))->exists();
        if (! $funcionarioValido) {
            throw ValidationException::withMessages(['funcionario_id' => 'El funcionario debe tener dotación vigente en la unidad indicada al inicio de la ausencia.']);
        }
        if (isset($datos['motivo_ausencia_id']) && ! MotivoAusencia::query()->whereKey($datos['motivo_ausencia_id'])->where('activo', true)->exists()) {
            throw ValidationException::withMessages(['motivo_ausencia_id' => 'El motivo debe estar activo.']);
        }

        $personaId = $datos['candidato_persona_id'] ?? null;
        $rut = filled($datos['candidato_nuevo_rut'] ?? null) ? Rut::normalize($datos['candidato_nuevo_rut']) : null;
        $nombre = filled($datos['candidato_nuevo_nombre'] ?? null) ? trim($datos['candidato_nuevo_nombre']) : null;
        if ($personaId !== null && ($rut !== null || $nombre !== null)) {
            throw ValidationException::withMessages(['candidato_persona_id' => 'Seleccione una persona registrada o indique un candidato nuevo.']);
        }
        if (($rut === null) !== ($nombre === null)) {
            throw ValidationException::withMessages(['candidato_nuevo_rut' => 'El candidato nuevo requiere RUT y nombre.']);
        }
        if ($personaId !== null && ! Persona::query()->whereKey($personaId)->where('active', true)->exists()) {
            throw ValidationException::withMessages(['candidato_persona_id' => 'La persona propuesta debe estar activa.']);
        }
        if ($personaId !== null && (int) $personaId === (int) $datos['funcionario_id']) {
            throw ValidationException::withMessages(['candidato_persona_id' => 'El funcionario ausente no puede ser su propio candidato.']);
        }
        if ($rut !== null && (! Rut::validate($rut) || Persona::query()->where('rut', $rut)->exists())) {
            throw ValidationException::withMessages(['candidato_nuevo_rut' => 'El RUT del candidato nuevo no es válido o ya está registrado.']);
        }

        return [
            'unidad_solicitante_id' => $solicitante->id,
            'unidad_dotacion_id' => $dotacion->id,
            'funcionario_id' => (int) $datos['funcionario_id'],
            'motivo_ausencia_id' => $datos['motivo_ausencia_id'] ?? null,
            'fecha_desde' => $datos['fecha_desde'],
            'fecha_hasta' => $datos['fecha_hasta'],
            'justificacion' => $datos['justificacion'] ?? null,
            'modalidad_entrada' => $datos['modalidad_entrada'],
            'referencia_autorizacion_previa' => $datos['referencia_autorizacion_previa'] ?? null,
            'candidato_persona_id' => $personaId,
            'candidato_nuevo_rut' => $rut,
            'candidato_nuevo_nombre' => $nombre,
        ];
    }

    private function puedeOperarDotacion(User $actor, UnidadOrganizacional $solicitante, UnidadOrganizacional $dotacion): bool
    {
        if ($solicitante->is($dotacion)) {
            return true;
        }
        if (! $this->estructura->contiene($solicitante, $dotacion)) {
            return false;
        }

        return $this->accesos->accesosVigentes($actor, now())->contains(fn ($acceso) => $acceso->alcance === AlcanceAccesoOperativo::UNIDAD_Y_DESCENDIENTES
            && $acceso->unidad_organizacional_id === $solicitante->id);
    }
}

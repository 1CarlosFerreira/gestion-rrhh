<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use LogicException;

class RespaldoAsignacion extends Model
{
    public $timestamps = false;

    protected $table = 'respaldo_asignaciones';

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        static::updating(function (self $asignacion): void {
            if ($asignacion->isDirty(['respaldo_id', 'version_id', 'solicitud_respaldo_id', 'unidad_receptora_id', 'fecha_desde', 'fecha_hasta', 'asignado_por', 'asignado_at', 'fundamento'])) {
                throw new LogicException('La identidad y antecedentes de asignación son inmutables.');
            }
        });
        static::deleting(fn () => throw new LogicException('Las asignaciones históricas no se eliminan.'));
    }

    public function respaldo(): BelongsTo
    {
        return $this->belongsTo(RespaldoAdministrativo::class, 'respaldo_id');
    }

    public function version(): BelongsTo
    {
        return $this->belongsTo(RespaldoAdministrativoVersion::class, 'version_id');
    }

    public function solicitud(): BelongsTo
    {
        return $this->belongsTo(SolicitudRespaldo::class, 'solicitud_respaldo_id');
    }

    public function unidadReceptora(): BelongsTo
    {
        return $this->belongsTo(UnidadOrganizacional::class, 'unidad_receptora_id');
    }

    public function contratoActivo(): HasOne
    {
        return $this->hasOne(ContratoRespaldo::class, 'asignacion_id')
            ->where(fn (Builder $query) => $query->whereHas('formalizacion')
                ->orWhereHas('reservasRespaldo', fn (Builder $q) => $q->whereNull('liberado_at')));
    }

    public function scopeElegiblesParaContratacion(Builder $query): Builder
    {
        return $query->whereNull('respaldo_asignaciones.liberado_at')
            ->whereDoesntHave('respaldo.formalizacion')
            ->whereHas('respaldo', fn (Builder $q) => $q->whereColumn('respaldos_administrativos.version_vigente_id', 'respaldo_asignaciones.version_id'))
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('respaldo_asignaciones_activas')
                ->whereColumn('respaldo_asignaciones_activas.respaldo_id', 'respaldo_asignaciones.respaldo_id')
                ->whereColumn('respaldo_asignaciones_activas.asignacion_id', 'respaldo_asignaciones.id'))
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('reservas_contrato_respaldo_activas')
                ->whereColumn('reservas_contrato_respaldo_activas.respaldo_id', 'respaldo_asignaciones.respaldo_id'));
    }

    protected function casts(): array
    {
        return ['fecha_desde' => 'date', 'fecha_hasta' => 'date', 'asignado_at' => 'datetime', 'liberado_at' => 'datetime'];
    }
}

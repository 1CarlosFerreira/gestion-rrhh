<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

class SolicitudRespaldo extends Model
{
    protected $table = 'solicitudes_respaldo';

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        static::deleting(fn () => throw new LogicException('Las solicitudes de respaldo no se eliminan.'));
    }

    public function tramite(): BelongsTo
    {
        return $this->belongsTo(Tramite::class);
    }

    public function unidadSolicitante(): BelongsTo
    {
        return $this->belongsTo(UnidadOrganizacional::class, 'unidad_solicitante_id');
    }

    public function unidadReceptora(): BelongsTo
    {
        return $this->belongsTo(UnidadOrganizacional::class, 'unidad_receptora_id');
    }

    public function ausencia(): BelongsTo
    {
        return $this->belongsTo(TramiteAusencia::class, 'tramite_ausencia_id');
    }

    public function asignaciones(): HasMany
    {
        return $this->hasMany(RespaldoAsignacion::class, 'solicitud_respaldo_id');
    }

    public function cantidadAsignada(): int
    {
        return $this->asignaciones()->whereNull('liberado_at')->count();
    }

    public function saldoPendiente(): int
    {
        return max(0, $this->cantidad - $this->cantidadAsignada());
    }

    protected function casts(): array
    {
        return ['fecha_desde' => 'date', 'fecha_hasta' => 'date'];
    }
}

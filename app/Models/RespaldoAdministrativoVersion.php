<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class RespaldoAdministrativoVersion extends Model
{
    public $timestamps = false;

    protected $table = 'respaldo_administrativo_versiones';

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Las versiones de respaldo son inmutables.'));
        static::deleting(fn () => throw new LogicException('Las versiones de respaldo son inmutables.'));
    }

    public function respaldo(): BelongsTo
    {
        return $this->belongsTo(RespaldoAdministrativo::class, 'respaldo_id');
    }

    public function evidencia(): BelongsTo
    {
        return $this->belongsTo(TramiteAdjunto::class, 'evidencia_adjunto_id');
    }

    public function funcionario(): BelongsTo
    {
        return $this->belongsTo(Persona::class, 'funcionario_origen_id');
    }

    public function unidad(): BelongsTo
    {
        return $this->belongsTo(UnidadOrganizacional::class, 'unidad_origen_id');
    }

    protected function casts(): array
    {
        return ['fecha_desde' => 'date', 'fecha_hasta' => 'date', 'fecha_acto' => 'date', 'created_at' => 'datetime'];
    }
}

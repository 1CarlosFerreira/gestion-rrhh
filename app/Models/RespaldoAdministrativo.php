<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use LogicException;

class RespaldoAdministrativo extends Model
{
    protected $table = 'respaldos_administrativos';

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        static::updating(function (self $respaldo): void {
            if ($respaldo->isDirty(['tramite_id', 'origen', 'tramite_ausencia_id'])) {
                throw new LogicException('La identidad y el origen del respaldo son inmutables.');
            }
        });
        static::deleting(fn () => throw new LogicException('Los respaldos administrativos no se eliminan.'));
    }

    public function formalizacion(): HasOne
    {
        return $this->hasOne(ContratoFormalizacion::class, 'respaldo_id');
    }

    public function tramite(): BelongsTo
    {
        return $this->belongsTo(Tramite::class);
    }

    public function ausencia(): BelongsTo
    {
        return $this->belongsTo(TramiteAusencia::class, 'tramite_ausencia_id');
    }

    public function versiones(): HasMany
    {
        return $this->hasMany(RespaldoAdministrativoVersion::class, 'respaldo_id');
    }

    public function vigente(): BelongsTo
    {
        return $this->belongsTo(RespaldoAdministrativoVersion::class, 'version_vigente_id');
    }

    public function correccionPendiente(): HasOne
    {
        return $this->hasOne(RespaldoCorreccionPendiente::class, 'respaldo_id');
    }

    public function asignaciones(): HasMany
    {
        return $this->hasMany(RespaldoAsignacion::class, 'respaldo_id');
    }
}

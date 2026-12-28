<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use LogicException;

class ContratoFormalizacion extends Model
{
    public $timestamps = false;

    protected $table = 'contrato_formalizaciones';

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('El hecho administrativo es inmutable.'));
        static::deleting(fn () => throw new LogicException('El hecho administrativo es inmutable.'));
    }

    public function contrato(): BelongsTo
    {
        return $this->belongsTo(ContratoRespaldo::class, 'contrato_id');
    }

    public function validador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'formalizado_por');
    }

    public function firma(): BelongsTo
    {
        return $this->belongsTo(ContratoFirmaRegistrada::class, 'firma_id');
    }

    public function incorporacion(): HasOne
    {
        return $this->hasOne(ContratoIncorporacion::class, 'formalizacion_id');
    }

    protected function casts(): array
    {
        return ['formalizado_at' => 'datetime'];
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class ContratoIncorporacion extends Model
{
    public $timestamps = false;

    protected $table = 'contrato_incorporaciones';

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('El hecho administrativo es inmutable.'));
        static::deleting(fn () => throw new LogicException('El hecho administrativo es inmutable.'));
    }

    public function formalizacion(): BelongsTo
    {
        return $this->belongsTo(ContratoFormalizacion::class, 'formalizacion_id');
    }

    public function registradoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'registrado_por');
    }

    public function vinculo(): BelongsTo
    {
        return $this->belongsTo(PersonaUnidadVinculo::class, 'vinculo_id');
    }

    protected function casts(): array
    {
        return ['fecha_efectiva' => 'date', 'fecha_no_presentacion' => 'date', 'registrado_at' => 'datetime'];
    }
}

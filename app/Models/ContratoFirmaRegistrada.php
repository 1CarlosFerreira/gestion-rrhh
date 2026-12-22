<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class ContratoFirmaRegistrada extends Model
{
    public $timestamps = false;

    protected $table = 'contrato_firmas_registradas';

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('La evidencia de firma es inmutable.'));
        static::deleting(fn () => throw new LogicException('La evidencia de firma es inmutable.'));
    }

    public function documento(): BelongsTo
    {
        return $this->belongsTo(DocumentoGenerado::class, 'documento_generado_id');
    }

    public function adjunto(): BelongsTo
    {
        return $this->belongsTo(TramiteAdjunto::class);
    }

    protected function casts(): array
    {
        return ['fecha_firma_declarada' => 'date', 'registrado_at' => 'datetime'];
    }
}

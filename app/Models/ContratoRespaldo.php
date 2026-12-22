<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class ContratoRespaldo extends Model
{
    protected $table = 'contratos_respaldo';

    protected $guarded = ['id'];

    public function tramite(): BelongsTo
    {
        return $this->belongsTo(Tramite::class);
    }

    public function asignacion(): BelongsTo
    {
        return $this->belongsTo(RespaldoAsignacion::class);
    }

    public function respaldo(): BelongsTo
    {
        return $this->belongsTo(RespaldoAdministrativo::class);
    }

    public function unidadReceptora(): BelongsTo
    {
        return $this->belongsTo(UnidadOrganizacional::class, 'unidad_receptora_id');
    }

    public function candidato(): BelongsTo
    {
        return $this->belongsTo(Persona::class, 'candidato_persona_id');
    }

    public function estamento(): BelongsTo
    {
        return $this->belongsTo(Estamento::class);
    }

    public function profesion(): BelongsTo
    {
        return $this->belongsTo(Profesion::class);
    }

    public function calidadContractual(): BelongsTo
    {
        return $this->belongsTo(CalidadContractual::class);
    }

    public function reservasRespaldo(): HasMany
    {
        return $this->hasMany(ReservaContratoRespaldo::class, 'contrato_id');
    }

    public function reservasPersona(): HasMany
    {
        return $this->hasMany(ReservaContratoPersona::class, 'contrato_id');
    }

    public function firmaRegistrada(): HasOne
    {
        return $this->hasOne(ContratoFirmaRegistrada::class, 'contrato_id');
    }

    protected function casts(): array
    {
        return ['fecha_desde' => 'date', 'fecha_hasta' => 'date'];
    }
}

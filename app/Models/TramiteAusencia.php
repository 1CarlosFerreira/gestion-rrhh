<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class TramiteAusencia extends Model
{
    protected $table = 'tramite_ausencias';

    protected $guarded = ['id'];

    public function tramite(): BelongsTo
    {
        return $this->belongsTo(Tramite::class);
    }

    public function respaldoAdministrativo(): HasOne
    {
        return $this->hasOne(RespaldoAdministrativo::class, 'tramite_ausencia_id');
    }

    public function unidadDotacion(): BelongsTo
    {
        return $this->belongsTo(UnidadOrganizacional::class, 'unidad_dotacion_id');
    }

    public function funcionario(): BelongsTo
    {
        return $this->belongsTo(Persona::class, 'funcionario_id');
    }

    public function motivo(): BelongsTo
    {
        return $this->belongsTo(MotivoAusencia::class, 'motivo_ausencia_id');
    }

    public function candidatoRegistrado(): BelongsTo
    {
        return $this->belongsTo(Persona::class, 'candidato_persona_id');
    }

    public function autoridadInicial(): BelongsTo
    {
        return $this->belongsTo(UnidadResponsable::class, 'autoridad_inicial_responsabilidad_id');
    }

    protected function casts(): array
    {
        return ['fecha_desde' => 'date', 'fecha_hasta' => 'date', 'autoridad_inicial_at' => 'datetime'];
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ReservaContratoPersona extends Model
{
    public $timestamps = false;

    protected $table = 'reservas_contrato_persona';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['fecha_desde' => 'date', 'fecha_hasta' => 'date', 'reservado_at' => 'datetime', 'liberado_at' => 'datetime'];
    }
}

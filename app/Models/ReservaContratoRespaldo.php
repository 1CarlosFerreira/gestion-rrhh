<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ReservaContratoRespaldo extends Model
{
    public $timestamps = false;

    protected $table = 'reservas_contrato_respaldo';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['reservado_at' => 'datetime', 'liberado_at' => 'datetime'];
    }
}

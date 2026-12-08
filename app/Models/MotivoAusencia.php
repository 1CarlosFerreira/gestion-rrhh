<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MotivoAusencia extends Model
{
    protected $table = 'motivos_ausencia';

    protected $fillable = ['codigo', 'nombre', 'orden', 'activo'];

    protected function casts(): array
    {
        return ['orden' => 'integer', 'activo' => 'boolean'];
    }
}

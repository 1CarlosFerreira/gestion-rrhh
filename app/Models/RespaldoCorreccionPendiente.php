<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RespaldoCorreccionPendiente extends Model
{
    public $timestamps = false;

    protected $table = 'respaldo_correcciones_pendientes';

    protected $guarded = ['id'];

    public function propuesta(): BelongsTo
    {
        return $this->belongsTo(RespaldoAdministrativoVersion::class, 'version_propuesta_id');
    }

    public function proponente(): BelongsTo
    {
        return $this->belongsTo(User::class, 'propuesto_por');
    }
}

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

    public function formalizacion(): HasOne
    {
        return $this->hasOne(ContratoFormalizacion::class, 'contrato_id');
    }

    public function ultimoRetraso(): HasOne
    {
        return $this->hasOne(TramiteHistorial::class, 'tramite_id', 'tramite_id')
            ->ofMany(['id' => 'max'], fn ($q) => $q->where('action_code', 'INFORMAR_RETRASO'));
    }

    /** @return array{etapa: string, responsable: string, accion: string} */
    public function etapa(): array
    {
        $estado = $this->tramite->estadoTramite;
        [$etapa, $responsable, $accion] = match ($estado->codigo) {
            'BORRADOR', 'DEVUELTA_PARA_CORRECCION' => [$estado->nombre, 'Solicitante autorizado', 'Completar las condiciones y confirmar al candidato antes de enviar.'],
            'ENVIADA_GP' => [$estado->nombre, 'Gestión de Personas', 'Revisar y decidir la aprobación contractual.'],
            'APROBADA_PARA_DOCUMENTO' => ['Contratación pendiente de formalización', 'Gestión de Personas', $this->firmaRegistrada ? 'Revisar y validar expresamente la evidencia previa.' : 'Preparar el memorándum y validar la evidencia firmada.'],
            'FORMALIZADA' => [$this->ultimoRetraso ? 'Incorporación retrasada' : 'Pendiente de incorporación', 'Jefatura de la unidad receptora', 'Confirmar el ingreso efectivo o informar una incidencia.'],
            'NO_PRESENTACION' => ['No presentación informada', 'Gestión de Personas', 'Revisar la no presentación. Se requiere resolución administrativa según DF-029.'],
            'INCORPORADA' => ['Incorporación confirmada', 'Gestión de Personas', 'Consultar el vínculo en Dotación según permisos.'],
            default => [$estado->nombre, 'Sin acción ordinaria pendiente', 'Consultar historial y situación de la asignación.'],
        };

        return compact('etapa', 'responsable', 'accion');
    }

    protected function casts(): array
    {
        return ['fecha_desde' => 'date', 'fecha_hasta' => 'date'];
    }
}

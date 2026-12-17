<?php

namespace App\Http\Requests\Respaldos;

use Illuminate\Foundation\Http\FormRequest;

class GuardarSolicitudRespaldoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->active === true && $this->user()->can('solicitudes_respaldo.crear');
    }

    public function rules(): array
    {
        return [
            'unidad_solicitante_id' => ['required', 'integer', 'exists:unidades_organizacionales,id'],
            'unidad_receptora_id' => ['required', 'integer', 'exists:unidades_organizacionales,id'],
            'tramite_ausencia_id' => ['nullable', 'integer', 'exists:tramite_ausencias,id'],
            'fecha_desde' => ['required', 'date_format:Y-m-d'],
            'fecha_hasta' => ['required', 'date_format:Y-m-d', 'after_or_equal:fecha_desde'],
            'cantidad' => ['required', 'integer', 'min:1', 'max:100'],
            'justificacion' => ['required', 'string', 'max:2000'],
        ];
    }
}

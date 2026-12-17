<?php

namespace App\Http\Requests\Respaldos;

use Illuminate\Foundation\Http\FormRequest;

class AsignarRespaldoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->active === true && $this->user()->can('solicitudes_respaldo.asignar');
    }

    public function rules(): array
    {
        return [
            'respaldo_id' => ['required', 'integer', 'exists:respaldos_administrativos,id'],
            'unidad_receptora_id' => ['required', 'integer', 'exists:unidades_organizacionales,id'],
            'fecha_desde' => ['required', 'date_format:Y-m-d'],
            'fecha_hasta' => ['required', 'date_format:Y-m-d', 'after_or_equal:fecha_desde'],
            'fundamento' => ['required', 'string', 'max:2000'],
        ];
    }
}

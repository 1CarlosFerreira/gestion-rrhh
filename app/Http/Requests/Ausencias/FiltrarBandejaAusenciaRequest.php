<?php

namespace App\Http\Requests\Ausencias;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class FiltrarBandejaAusenciaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->active === true;
    }

    public function rules(): array
    {
        return [
            'bandeja' => ['nullable', Rule::in(['resumen', 'por_completar', 'en_tramite', 'por_decidir', 'por_validar', 'historial'])],
            'buscar' => ['nullable', 'string', 'max:50'],
            'estado' => ['nullable', Rule::in(['BORRADOR', 'DEVUELTA_PARA_CORRECCION', 'ENVIADA_JEFATURA', 'ENVIADA_GESTION_PERSONAS', 'APROBADA'])],
            'unidad' => ['nullable', 'integer', 'min:1'],
            'fecha_desde' => ['nullable', 'date_format:Y-m-d'],
            'fecha_hasta' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:fecha_desde'],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }
}

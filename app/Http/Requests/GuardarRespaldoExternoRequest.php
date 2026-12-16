<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class GuardarRespaldoExternoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->active && $this->user()->can($this->route('respaldo') ? 'respaldos.corregir' : 'respaldos.registrar');
    }

    public function rules(): array
    {
        return [
            'funcionario_origen_id' => ['required', 'integer', 'exists:personas,id'],
            'unidad_origen_id' => ['nullable', 'integer', 'exists:unidades_organizacionales,id'],
            'fecha_desde' => ['required', 'date_format:Y-m-d'],
            'fecha_hasta' => ['required', 'date_format:Y-m-d', 'after_or_equal:fecha_desde'],
            'referencia_acto' => ['required', 'string', 'max:255'],
            'emisor_acto' => ['required', 'string', 'max:255'],
            'fecha_acto' => ['required', 'date_format:Y-m-d'],
            'fundamento' => ['required', 'string', 'max:5000'],
            'motivo_correccion' => [$this->route('respaldo') ? 'required' : 'nullable', 'string', 'max:5000'],
            'archivo' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
        ];
    }
}

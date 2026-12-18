<?php

namespace App\Http\Requests\Respaldos;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class GuardarContratoRespaldoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->active === true;
    }

    public function rules(): array
    {
        return [
            'fecha_desde' => ['required', 'date_format:Y-m-d'],
            'fecha_hasta' => ['required', 'date_format:Y-m-d', 'after_or_equal:fecha_desde'],
            'cargo' => ['required', 'string', 'max:255'],
            'estamento_id' => ['required', 'integer', Rule::exists('estamentos', 'id')->where('activo', true)],
            'profesion_id' => ['nullable', 'integer', Rule::exists('profesiones', 'id')->where('activo', true)],
            'calidad_contractual_id' => ['required', 'integer', Rule::exists('calidades_contractuales', 'id')->where('activo', true)],
            'jornada_horas' => ['required', 'integer', 'between:1,168'],
            'candidato_persona_id' => ['nullable', 'integer', Rule::exists('personas', 'id')->where('active', true)],
            'candidato_nuevo_rut' => ['nullable', 'string', 'max:12'],
            'candidato_nuevo_nombres' => ['required_with:candidato_nuevo_rut', 'nullable', 'string', 'max:255'],
            'candidato_nuevo_apellido_paterno' => ['required_with:candidato_nuevo_rut', 'nullable', 'string', 'max:255'],
            'candidato_nuevo_apellido_materno' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if (filled($this->input('candidato_persona_id')) && filled($this->input('candidato_nuevo_rut'))) {
                $validator->errors()->add('candidato_persona_id', 'Seleccione una persona registrada o ingrese una nueva, no ambas.');
                $validator->errors()->add('candidato_nuevo_rut', 'Seleccione una persona registrada o ingrese una nueva, no ambas.');
            }
        });
    }
}

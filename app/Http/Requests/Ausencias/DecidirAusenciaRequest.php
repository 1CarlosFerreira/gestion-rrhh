<?php

namespace App\Http\Requests\Ausencias;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DecidirAusenciaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->active === true;
    }

    public function rules(): array
    {
        return [
            'accion' => ['required', Rule::in(['AUTORIZAR_JEFATURA', 'DEVOLVER_JEFATURA', 'VALIDAR_GP', 'DEVOLVER_GP'])],
            'observacion' => ['required_if:accion,DEVOLVER_JEFATURA,DEVOLVER_GP', 'nullable', 'string', 'max:2000'],
            'antecedente_validado' => ['nullable', 'boolean'],
        ];
    }
}

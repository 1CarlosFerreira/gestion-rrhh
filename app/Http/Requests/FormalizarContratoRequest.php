<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class FormalizarContratoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('formalize', $this->route('contrato'));
    }

    public function rules(): array
    {
        $historica = $this->route('contrato')->firmaRegistrada()->exists();
        $regla = $historica ? 'prohibited' : 'required';

        return [
            'documento_generado_id' => ['required', 'integer', 'min:1'],
            'referencia' => ['required', 'string', 'max:255'],
            'validar_evidencia' => ['accepted'],
            'firma_id' => [$historica ? 'required' : 'prohibited', 'integer', 'min:1'],
            'autoridad_declarada' => [$regla, 'string', 'max:255'],
            'fecha_firma_declarada' => [$regla, 'date_format:Y-m-d', 'before_or_equal:today'],
            'archivo' => [$regla, 'file', 'max:10240', 'mimes:pdf'],
        ];
    }
}

<?php

namespace App\Http\Requests\Respaldos;

use Illuminate\Foundation\Http\FormRequest;

class IncorporacionContratoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('incorporate', $this->route('contrato'));
    }

    public function rules(): array
    {
        $motivo = ['motivo' => ['required', 'string', 'max:2000']];

        return match ($this->route()->getActionMethod()) {
            'confirmar' => ['fecha_efectiva' => ['required', 'date_format:Y-m-d', 'before_or_equal:today']],
            'retrasar' => [...$motivo, 'fecha_estimada' => ['nullable', 'date_format:Y-m-d']],
            'noPresentacion' => [...$motivo, 'fecha_no_presentacion' => ['required', 'date_format:Y-m-d', 'before_or_equal:today']],
        };
    }
}

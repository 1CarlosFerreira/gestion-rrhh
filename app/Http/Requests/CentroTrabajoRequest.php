<?php

namespace App\Http\Requests;

use App\Services\Dashboard\ConsultarCentroTrabajo;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CentroTrabajoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->active === true;
    }

    public function rules(): array
    {
        return [
            'proceso' => ['nullable', Rule::in(array_keys(ConsultarCentroTrabajo::PROCESOS))],
            'estado' => ['nullable', 'string', 'max:60'],
            'unidad' => ['nullable', 'integer', 'min:1'],
            'codigo' => ['nullable', 'string', 'max:50'],
        ];
    }
}

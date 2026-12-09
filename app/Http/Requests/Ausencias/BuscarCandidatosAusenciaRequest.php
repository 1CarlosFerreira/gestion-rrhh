<?php

namespace App\Http\Requests\Ausencias;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class BuscarCandidatosAusenciaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('crear-ausencia');
    }

    public function rules(): array
    {
        return ['rut' => ['required', 'string', 'max:20']];
    }
}

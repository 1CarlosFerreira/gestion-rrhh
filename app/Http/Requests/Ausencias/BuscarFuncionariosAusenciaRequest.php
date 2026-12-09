<?php

namespace App\Http\Requests\Ausencias;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class BuscarFuncionariosAusenciaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('crear-ausencia');
    }

    public function rules(): array
    {
        return [
            'unidad_solicitante_id' => ['required', 'integer', 'min:1'],
            'unidad_dotacion_id' => ['required', 'integer', 'min:1'],
            'fecha_desde' => ['required', 'date_format:Y-m-d'],
            'buscar' => ['nullable', 'string', 'max:80', 'not_regex:/[%_]/'],
            'pagina' => ['nullable', 'integer', 'min:1', 'max:100'],
            'funcionario_id' => ['nullable', 'integer', 'min:1'],
        ];
    }
}

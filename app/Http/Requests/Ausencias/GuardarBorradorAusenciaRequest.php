<?php

namespace App\Http\Requests\Ausencias;

use App\Models\Tramite;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Validator;

class GuardarBorradorAusenciaRequest extends FormRequest
{
    public function authorize(): bool
    {
        $tramite = $this->route('tramite');

        return $tramite instanceof Tramite
            ? Gate::allows('editar-ausencia', $tramite)
            : Gate::allows('crear-ausencia');
    }

    public function rules(): array
    {
        return [
            'unidad_solicitante_id' => ['nullable', 'integer', 'min:1'],
            'unidad_dotacion_id' => ['required', 'integer', 'min:1'],
            'funcionario_id' => ['required', 'integer', 'min:1'],
            'confirmar_cambio_funcionario' => ['nullable', 'boolean'],
            'motivo_ausencia_id' => ['nullable', 'integer', 'min:1'],
            'fecha_desde' => ['required', 'date_format:Y-m-d'],
            'fecha_hasta' => ['required', 'date_format:Y-m-d', 'after_or_equal:fecha_desde'],
            'justificacion' => ['nullable', 'string', 'max:5000'],
            'modalidad_entrada' => ['required', 'in:SOLICITUD_AUTORIZACION,PREVIAMENTE_AUTORIZADA'],
            'referencia_autorizacion_previa' => ['nullable', 'string', 'max:255'],
            'candidato_persona_id' => ['nullable', 'integer', 'min:1'],
            'candidato_nuevo_rut' => ['nullable', 'string', 'max:20'],
            'candidato_nuevo_nombre' => ['nullable', 'string', 'max:255'],
            'created_by' => ['prohibited'],
            'estado_tramite_id' => ['prohibited'],
            'intencion' => ['nullable', 'in:reenviar'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $tramite = $this->route('tramite');
            if ($tramite instanceof Tramite && $tramite->ausencia !== null
                && $this->filled('funcionario_id')
                && (int) $this->input('funcionario_id') !== $tramite->ausencia->funcionario_id
                && ! $this->boolean('confirmar_cambio_funcionario')) {
                $validator->errors()->add('funcionario_id', 'Confirme expresamente el cambio de funcionario.');
            }
        });
    }
}

<?php

namespace App\Services\Respaldos;

use App\Models\RespaldoAdministrativoVersion;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class ValidarEvidenciaRespaldo
{
    public function validar(RespaldoAdministrativoVersion $version, int $tramiteId): void
    {
        $evidencia = $version->evidencia;
        if (blank($version->funcionario_origen_id) || blank($version->referencia_acto) || blank($version->emisor_acto)
            || $version->fecha_acto === null || blank($version->fundamento) || $evidencia === null
            || $evidencia->tramite_id !== $tramiteId || $evidencia->status !== 'ACTIVO'
            || ! Storage::disk('private')->exists($evidencia->storage_path)
            || ! hash_equals($evidencia->sha256, hash_file('sha256', Storage::disk('private')->path($evidencia->storage_path)))) {
            throw ValidationException::withMessages(['evidencia' => 'Faltan antecedentes o evidencia válida.']);
        }
    }
}

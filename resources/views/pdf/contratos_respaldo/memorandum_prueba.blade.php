<!doctype html>
<html lang="es"><head><meta charset="utf-8"><style>
    body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #222; }
    .aviso { padding: 18px; border: 2px solid #a00; color: #a00; text-align: center; font-size: 19px; font-weight: bold; }
    dt { font-weight: bold; margin-top: 12px; } dd { margin-left: 0; }
</style></head><body>
    <div class="aviso">NO OFICIAL · SOLO PRUEBAS DEV/QA</div>
    <h1>Memorándum de contratación · borrador ficticio</h1>
    <p>Este documento no representa un acto administrativo institucional.</p>
    <dl>
        <dt>Contrato</dt><dd>{{ $snapshot['contrato']['codigo'] }}</dd>
        <dt>Respaldo</dt><dd>{{ $snapshot['respaldo']['codigo'] }}</dd>
        <dt>Unidad receptora</dt><dd>{{ $snapshot['contrato']['unidad'] }}</dd>
        <dt>Candidato</dt><dd>{{ $snapshot['candidato']['nombre'] }} · {{ $snapshot['candidato']['rut'] }}</dd>
        <dt>Período contractual</dt><dd>{{ $snapshot['contrato']['desde'] }} a {{ $snapshot['contrato']['hasta'] }}</dd>
        <dt>Condiciones</dt><dd>{{ $snapshot['contrato']['cargo'] }} · {{ $snapshot['contrato']['estamento'] }} · {{ $snapshot['contrato']['calidad'] }} · {{ $snapshot['contrato']['jornada_horas'] }} horas semanales</dd>
        <dt>Profesión / grado E.U.S.</dt><dd>{{ $snapshot['contrato']['profesion'] ?? 'No indicada' }} / {{ $snapshot['contrato']['grado_eus'] ?? 'No indicado' }}</dd>
    </dl>
    <p>Versión de plantilla: {{ $snapshot['plantilla']['version'] }}. Generado: {{ $snapshot['generado_at'] }}.</p>
    <div class="aviso">NO OFICIAL · SIN VALOR DE FIRMA</div>
</body></html>

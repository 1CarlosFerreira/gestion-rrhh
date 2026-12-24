<!doctype html><html lang="es"><head><meta charset="utf-8">@include('pdf.institucional.estilos_docdigital')</head><body>
<footer class="no-oficial">NO OFICIAL · SOLO PRUEBAS DEV/QA · SIN VALOR ADMINISTRATIVO</footer>
@include('pdf.institucional.encabezado_docdigital', ['memorandum' => true, 'titulo' => 'SOLICITUD DE REEMPLAZO DE PERSONAL', 'referencia' => $snapshot['contrato']['codigo'], 'unidad' => $snapshot['contrato']['unidad']])
@php($fecha = fn ($valor) => \Carbon\CarbonImmutable::parse($valor)->format('d/m/Y'))
<p class="item"><strong>1.- Motivo de la contratación: {{ $snapshot['respaldo']['origen'] }}.</strong><br>
Agradeceré a Ud. autorizar contrato de reemplazo con cargo al período autorizado del {{ $fecha($snapshot['respaldo']['desde']) }} al {{ $fecha($snapshot['respaldo']['hasta']) }}. Respaldo administrativo {{ $snapshot['respaldo']['codigo'] }}, versión {{ $snapshot['respaldo']['version'] }}. Asignación interna {{ $snapshot['asignacion']['id'] }}, del {{ $fecha($snapshot['asignacion']['desde']) }} al {{ $fecha($snapshot['asignacion']['hasta']) }}.
@if($snapshot['respaldo']['misma_unidad']) Cobertura en unidad de origen. @else Cobertura en otra unidad. @endif
</p>
<p class="item"><strong>2.- El reemplazo se justifica por:</strong> {{ $snapshot['necesidad'] }} @if($snapshot['solicitud']) Solicitud relacionada: {{ $snapshot['solicitud']['codigo'] }}. @elseif($snapshot['asignacion']['directa']) Asignación directa autorizada por Gestión de Personas. @else Asignación por solicitud autorizada por Gestión de Personas. @endif</p>
<p class="item"><strong>3.- Se propone como reemplazante a:</strong> {{ $snapshot['candidato']['nombre'] }}, RUT N.º {{ \App\Support\Rut\Rut::format($snapshot['candidato']['rut']) }}, del {{ $fecha($snapshot['contrato']['desde']) }} al {{ $fecha($snapshot['contrato']['hasta']) }}@if($snapshot['contrato']['desde'] !== $snapshot['asignacion']['desde'] || $snapshot['contrato']['hasta'] !== $snapshot['asignacion']['hasta']) (cobertura parcial)@endif. Unidad/Servicio de desempeño: {{ $snapshot['contrato']['unidad'] }}. Cargo: {{ $snapshot['contrato']['cargo'] }}. Estamento: {{ $snapshot['contrato']['estamento'] }}. Calidad contractual: {{ $snapshot['contrato']['calidad'] }}. Jornada: {{ $snapshot['contrato']['jornada_horas'] }} horas semanales. @if($snapshot['contrato']['profesion']) Profesión: {{ $snapshot['contrato']['profesion'] }}. @endif</p>
<div class="item"><p class="review-line"><strong>4.- Revisión de Oficina de Personal:</strong></p>
<p class="review-line">Último grado del Escalafón: <strong>Pendiente de confirmación de Gestión de Personas.</strong></p>
<p class="review-line">Grado asignado a la contratación: <strong>{{ $snapshot['contrato']['grado_eus'] !== null ? $snapshot['contrato']['grado_eus'].'° E.U.S.' : 'No registrado' }}</strong>.</p>
<p class="review-line">Clasificación del área:</p><div class="classifications">
    @foreach(['Áreas críticas','Áreas Semi-Críticas','Áreas de apoyo Asistencial','Área de Apoyo Administrativo y no crítico'] as $area)
        <p class="classification"><span class="mark">_____</span>{{ $area }}</p>
    @endforeach
</div>
<p class="review-line">Cumplimiento de normativa vigente: <strong>Pendiente de confirmación institucional.</strong></p>
@if($snapshot['revision']['fecha'])<p class="review-line">Observaciones administrativas: aprobación para documento registrada el {{ $snapshot['revision']['fecha'] }}@if($snapshot['revision']['actor']) por {{ $snapshot['revision']['actor'] }}@endif.</p>@endif
@if(filled($snapshot['revision']['observacion'] ?? null))<p class="review-line">{{ $snapshot['revision']['observacion'] }}.</p>@endif
</div>
</body></html>

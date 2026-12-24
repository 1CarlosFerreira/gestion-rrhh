<!doctype html><html lang="es"><head><meta charset="utf-8">@include('pdf.institucional.estilos_lateral')</head><body>
@include('pdf.institucional.encabezado_lateral', ['titulo' => 'SOLICITUD DE REEMPLAZO DE PERSONAL', 'referencia' => $snapshot['contrato']['codigo'], 'unidad' => $snapshot['contrato']['unidad']])
@php($fecha = fn ($valor) => \Carbon\CarbonImmutable::parse($valor)->format('d/m/Y'))
<p class="item"><strong>1.- Motivo de la contratación: {{ $snapshot['respaldo']['origen'] }}.</strong><br>
Agradeceré a Ud. autorizar contrato de reemplazo con cargo al respaldo {{ $snapshot['respaldo']['codigo'] }}, versión {{ $snapshot['respaldo']['version'] }}, período autorizado del {{ $fecha($snapshot['respaldo']['desde']) }} al {{ $fecha($snapshot['respaldo']['hasta']) }}. Asignación interna {{ $snapshot['asignacion']['id'] }}, del {{ $fecha($snapshot['asignacion']['desde']) }} al {{ $fecha($snapshot['asignacion']['hasta']) }}.
@if($snapshot['respaldo']['misma_unidad']) Cobertura en unidad de origen. @else Cobertura en otra unidad. @endif
</p>
<p class="item"><strong>2.- El reemplazo se justifica por:</strong> {{ $snapshot['necesidad'] }} @if($snapshot['solicitud']) Solicitud relacionada: {{ $snapshot['solicitud']['codigo'] }}. @elseif($snapshot['asignacion']['directa']) Asignación directa autorizada por Gestión de Personas. @else Asignación por solicitud autorizada por Gestión de Personas. @endif</p>
<p class="item"><strong>3.- Se propone como reemplazante a:</strong> {{ $snapshot['candidato']['nombre'] }}, RUT N.º {{ \App\Support\Rut\Rut::format($snapshot['candidato']['rut']) }}, del {{ $fecha($snapshot['contrato']['desde']) }} al {{ $fecha($snapshot['contrato']['hasta']) }}. Unidad/Servicio: {{ $snapshot['contrato']['unidad'] }}. Cargo: {{ $snapshot['contrato']['cargo'] }}. Estamento: {{ $snapshot['contrato']['estamento'] }}. Calidad contractual: {{ $snapshot['contrato']['calidad'] }}. Jornada: {{ $snapshot['contrato']['jornada_horas'] }} horas semanales. @if($snapshot['contrato']['profesion']) Profesión: {{ $snapshot['contrato']['profesion'] }}. @endif</p>
<div class="item"><p class="review-line"><strong>4.- Revisión de Oficina de Personal:</strong></p>
<p class="review-line">Último grado del Escalafón: Pendiente de definición institucional.</p>
<p class="review-line">Grado asignado a la contratación: {{ $snapshot['contrato']['grado_eus'] !== null ? $snapshot['contrato']['grado_eus'].'° E.U.S.' : 'No registrado' }}.</p>
<p class="review-line">Clasificación del área:</p><div class="classifications">
    @foreach(['Áreas críticas','Áreas Semi-Críticas','Áreas de apoyo Asistencial','Área de Apoyo Administrativo y no crítico'] as $area)
        <p class="classification"><span class="mark">_____</span>{{ $area }}</p>
    @endforeach
</div>
<p class="review-line">Clasificación y cumplimiento de normativa vigente: pendientes de confirmación institucional.</p>
@if($snapshot['revision']['fecha'])<p class="review-line">Aprobación para documento registrada el {{ $snapshot['revision']['fecha'] }}@if($snapshot['revision']['actor']) por {{ $snapshot['revision']['actor'] }}@endif.</p>@endif
@if(filled($snapshot['revision']['observacion'] ?? null))<p class="review-line">Observaciones administrativas: {{ $snapshot['revision']['observacion'] }}.</p>@endif
</div>
<p class="no-oficial">NO OFICIAL · SIN VALOR ADMINISTRATIVO NI DE FIRMA</p>
</body></html>

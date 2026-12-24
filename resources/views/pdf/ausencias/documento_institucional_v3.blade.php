<!doctype html><html lang="es"><head><meta charset="utf-8">@include('pdf.institucional.estilos_docdigital')</head><body>
<footer class="no-oficial">NO OFICIAL · SOLO PRUEBAS DEV/QA · SIN VALOR ADMINISTRATIVO</footer>
@include('pdf.institucional.encabezado_docdigital', ['titulo' => 'DOCUMENTO DE AUSENCIA DE PERSONAL', 'referencia' => $snapshot['ausencia']['codigo'], 'unidad' => $snapshot['ausencia']['unidad_solicitante']])
@php($fecha = fn ($valor) => \Carbon\CarbonImmutable::parse($valor)->format('d/m/Y'))
<p class="item"><strong>1.- Motivo de ausencia: {{ $snapshot['ausencia']['motivo'] }}.</strong><br>
Se informa la ausencia de {{ $snapshot['funcionario']['nombre'] }}, RUT N.º {{ \App\Support\Rut\Rut::format($snapshot['funcionario']['rut']) }}, correspondiente al período comprendido entre el {{ $fecha($snapshot['ausencia']['desde']) }} y el {{ $fecha($snapshot['ausencia']['hasta']) }}, ambas fechas inclusive. Estamento: {{ $snapshot['funcionario']['estamento'] }}. Cargo o función: {{ $snapshot['funcionario']['cargo'] }}. Calidad contractual: {{ $snapshot['funcionario']['calidad'] }}. Unidad/Servicio de dotación: {{ $snapshot['ausencia']['unidad_dotacion'] }}.</p>
<p class="item"><strong>2.- La ausencia se justifica por:</strong> {{ $snapshot['ausencia']['justificacion'] ?: 'Sin justificación adicional registrada.' }}</p>
<p class="item"><strong>3.- Antecedentes administrativos de la ausencia:</strong><br>
@if($snapshot['ausencia']['modalidad'] === 'PREVIAMENTE_AUTORIZADA')
Antecedente previo registrado: {{ $snapshot['ausencia']['referencia_previa'] }}.
@elseif($snapshot['jefatura'])
Autorización de jefatura registrada el {{ $snapshot['jefatura']['fecha'] }}@if($snapshot['jefatura']['actor']) por {{ $snapshot['jefatura']['actor'] }}@endif.
@else
Sin antecedente de autorización de jefatura registrado en el historial.
@endif
@if($snapshot['revision_gp']) Validación de Gestión de Personas registrada el {{ $snapshot['revision_gp']['fecha'] }}@if($snapshot['revision_gp']['actor']) por {{ $snapshot['revision_gp']['actor'] }}@endif. @else Sin evento de validación GP registrado. @endif
@if(filled($snapshot['revision_gp']['observacion'] ?? null)) Observaciones: {{ $snapshot['revision_gp']['observacion'] }}. @endif
</p>
</body></html>

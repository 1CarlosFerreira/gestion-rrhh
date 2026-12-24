@php
    $asset = fn (string $path) => preg_replace('/\s+/', '', file_get_contents(resource_path('assets/reemplazos/'.$path)));
@endphp
<table class="header">
    <tr>
        <td class="header-left">
            <img class="logo-minsal" src="data:image/png;base64,{{ $asset('logo-minsal.png.b64') }}">
            <img class="logo-trabajando" src="data:image/png;base64,{{ $asset('logo-trabajando.png.b64') }}">
        </td>
        <td class="header-right"><img class="logo-hospital" src="data:image/jpeg;base64,{{ $asset('logo-hospital.jpeg.b64') }}"></td>
    </tr>
</table>
<table class="header fecha-emision"><tr><td class="no-oficial">NO OFICIAL · SOLO PRUEBAS DEV/QA</td><td class="header-right">Illapel, {{ \Carbon\CarbonImmutable::parse($snapshot['generado_at'])->format('d/m/Y') }}</td></tr></table>
@isset($memorandum)
<p class="date"><strong>MEMORÁNDUM N.º pendiente de asignación</strong></p>
@endisset
<p class="date">Referencia interna: {{ $referencia }}</p>
<h1>{{ $titulo }}</h1>
<table class="routing">
    <tr><th>A:</th><td>SUBDIRECCIÓN DE GESTIÓN Y DESARROLLO DE LAS PERSONAS</td></tr>
    <tr><th>DE:</th><td>{{ $snapshot['remitente'] ? mb_strtoupper($snapshot['remitente']) . ' · ' : '' }}{{ mb_strtoupper($unidad) }}</td></tr>
</table>

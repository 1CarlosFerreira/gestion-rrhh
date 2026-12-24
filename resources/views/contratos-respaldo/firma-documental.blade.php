<div class="rounded-xl border border-brand-primary/40 bg-slate-50 p-4 space-y-2">
    <h4 class="font-semibold text-brand-primary-dark">Evidencia de firma declarada registrada @if($versionFirmada && $versionFirmada->status !== 'VIGENTE') · Histórica @endif</h4>
    @if($versionFirmada)<p class="text-sm">Corresponde al memorándum · Versión {{ $versionFirmada->version }} ({{ $versionFirmada->status }}).</p>@endif
    @can('viewDocument', $contrato)<p class="text-sm"><strong>Autoridad declarada:</strong> {{ $firma->autoridad_declarada }}</p>@endcan
    <p class="text-sm">Fecha de firma declarada: {{ $firma->fecha_firma_declarada->format('d/m/Y') }}.</p>
    <div class="nexo-actions">
        <x-nexo-documento-accion :href="route('contratos-respaldo.documentos.attachment', [$contrato, $firma->adjunto, 'visualizar' => 1])">Ver PDF de firma</x-nexo-documento-accion>
        <x-nexo-documento-accion tipo="descargar" :href="route('contratos-respaldo.documentos.attachment', [$contrato, $firma->adjunto])">Descargar evidencia de firma</x-nexo-documento-accion>
    </div>
    <p class="text-sm text-slate-700">Firma declarada, sin verificación criptográfica.</p>
</div>

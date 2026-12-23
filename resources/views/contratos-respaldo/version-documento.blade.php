<p class="text-sm">Versión {{ $documento->version }} · <span @class(['font-semibold', 'text-emerald-800' => $documento->status === 'VIGENTE', 'text-slate-600' => $documento->status !== 'VIGENTE'])>{{ $documento->status }}</span> · {{ $documento->plantilla->nombre }} · {{ $documento->generated_at->format('d-m-Y H:i') }}
</p>
<div class="nexo-actions mt-2">
    <x-nexo-documento-accion :href="route('contratos-respaldo.documentos.view', [$contrato, $documento])">Ver memorándum PDF</x-nexo-documento-accion>
    <x-nexo-documento-accion tipo="descargar" :href="route('contratos-respaldo.documentos.view', [$contrato, $documento, 'descargar' => 1])">Descargar PDF</x-nexo-documento-accion>
</div>

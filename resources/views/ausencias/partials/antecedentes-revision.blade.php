<section class="rounded-xl border border-gray-100 bg-white p-5 shadow-sm" aria-labelledby="antecedentes-titulo">
    <h2 id="antecedentes-titulo" class="text-lg font-semibold">Antecedentes de la ausencia</h2>
    <dl class="mt-4 grid gap-4 text-sm sm:grid-cols-2 lg:grid-cols-3">
        <div><dt class="font-medium">Trámite</dt><dd>{{ $tramite->codigo }}</dd></div>
        <div><dt class="font-medium">Estado</dt><dd>{{ $tramite->estadoTramite?->nombre }}</dd></div>
        <div><dt class="font-medium">Modalidad</dt><dd>{{ $tramite->ausencia->modalidad_entrada === 'PREVIAMENTE_AUTORIZADA' ? 'Previamente autorizada' : 'Solicitud de autorización' }}</dd></div>
        <div><dt class="font-medium">Solicitante</dt><dd>{{ $tramite->creador?->persona?->nombre_completo ?? $tramite->creador?->name }}</dd></div>
        <div><dt class="font-medium">Unidad solicitante</dt><dd>{{ $tramite->unidadOrganizacional?->nombre }}</dd></div>
        <div><dt class="font-medium">Presentación</dt><dd>{{ $tramite->submitted_at?->format('d/m/Y H:i') ?? 'Pendiente' }}</dd></div>
        <div><dt class="font-medium">Funcionario</dt><dd>{{ $tramite->ausencia->funcionario?->nombre_completo }}</dd></div>
        <div><dt class="font-medium">Unidad de dotación</dt><dd>{{ $tramite->ausencia->unidadDotacion?->nombre }}</dd></div>
        <div><dt class="font-medium">Estamento y calidad</dt><dd>{{ $vinculo?->estamento?->nombre ?? 'Sin antecedente vigente' }} · {{ $vinculo?->calidadContractual?->nombre ?? 'Sin antecedente vigente' }}</dd></div>
        <div><dt class="font-medium">Cargo</dt><dd>{{ $vinculo?->cargo_funcion ?? 'Sin antecedente vigente' }}</dd></div>
        <div><dt class="font-medium">Motivo</dt><dd>{{ $tramite->ausencia->motivo?->nombre }}</dd></div>
        <div><dt class="font-medium">Período</dt><dd>{{ $tramite->ausencia->fecha_desde?->format('d/m/Y') }}–{{ $tramite->ausencia->fecha_hasta?->format('d/m/Y') }}</dd></div>
        <div><dt class="font-medium">Duración calendario</dt><dd>{{ $tramite->ausencia->fecha_desde && $tramite->ausencia->fecha_hasta ? $tramite->ausencia->fecha_desde->diffInDays($tramite->ausencia->fecha_hasta) + 1 : 'Pendiente' }} días</dd></div>
        <div class="sm:col-span-2 lg:col-span-3"><dt class="font-medium">Justificación</dt><dd class="whitespace-pre-wrap">{{ $tramite->ausencia->justificacion ?: 'Sin justificación registrada' }}</dd></div>
        @if($tramite->ausencia->candidatoRegistrado || $tramite->ausencia->candidato_nuevo_nombre)
            <div class="sm:col-span-2"><dt class="font-medium">Candidato propuesto</dt><dd>{{ $tramite->ausencia->candidatoRegistrado?->nombre_completo ?? $tramite->ausencia->candidato_nuevo_nombre }}</dd></div>
        @endif
        @if($tramite->ausencia->modalidad_entrada === 'PREVIAMENTE_AUTORIZADA')
            <div class="sm:col-span-2"><dt class="font-medium">Referencia de autorización previa</dt><dd>{{ $tramite->ausencia->referencia_autorizacion_previa }}</dd></div>
        @endif
    </dl>
</section>

@php
    $estado = $tramite->estadoTramite?->codigo;
    [$accion, $responsable] = match($estado) {
        'BORRADOR' => ['Completar antecedentes y enviar la ausencia.', 'Solicitante autorizado'],
        'DEVUELTA_PARA_CORRECCION' => ['Revisar la observación, corregir y reenviar.', 'Solicitante autorizado'],
        'ENVIADA_JEFATURA' => ['Resolver la autorización de la ausencia.', 'Jefatura competente vigente'],
        'ENVIADA_GESTION_PERSONAS' => ['Validar los antecedentes de la ausencia.', 'Gestión de Personas'],
        'APROBADA' => ['Consultar los antecedentes y, si corresponde, gestionar el respaldo.', 'Gestión de Personas'],
        default => ['Consultar la situación registrada.', 'Sin acción ordinaria indicada'],
    };
    if ($estado === 'ENVIADA_JEFATURA') {
        $autoridadVigente = app(\App\Services\Ausencias\AutoridadAusenciaService::class)->resolver($tramite->ausencia);
        $responsable = $autoridadVigente ? 'Jefatura competente vigente' : 'Sin jefatura competente habilitada actualmente';
    }
    $respaldoRelacionado = $tramite->ausencia?->respaldoAdministrativo;
@endphp
<x-proceso-contexto :etapa="$tramite->estadoTramite?->nombre" :siguiente="$accion" :responsable="$responsable">
    <div class="nexo-actions gap-3">
    @if(!request()->routeIs('ausencias.edit') && Gate::allows('editar-ausencia', $tramite))
        <x-nexo-acceso :href="route('ausencias.edit', $tramite)" titulo="Editar y enviar ausencia" :codigo="$tramite->codigo" />
    @endif
    @if(Gate::allows('autorizar-jefatura-ausencia', $tramite) || Gate::allows('validar-gp-ausencia', $tramite))
        <x-nexo-acceso :href="route('ausencias.decision', $tramite)" titulo="Revisar y decidir" :codigo="$tramite->codigo" />
    @endif
    @if($respaldoRelacionado && Gate::allows('view', $respaldoRelacionado))
        <x-nexo-acceso :href="route('respaldos.show', $respaldoRelacionado->tramite)" titulo="Respaldo registrado" :codigo="$respaldoRelacionado->tramite->codigo" />
    @elseif(!$respaldoRelacionado && $estado === 'APROBADA' && Gate::allows('create', \App\Models\RespaldoAdministrativo::class))
        <x-nexo-acceso :href="route('respaldos.create', ['buscar' => $tramite->codigo])" titulo="Consultar elegibilidad para registrar respaldo" />
    @endif
    @if($estado === 'APROBADA' && Gate::allows('ver-historial-ausencia', $tramite) && Gate::allows('create', [\App\Models\SolicitudRespaldo::class, $tramite->unidadOrganizacional]))
        <x-nexo-acceso :href="route('solicitudes-respaldo.create', ['ausencia' => $tramite->ausencia->id])" titulo="Preparar solicitud de respaldo vinculada" />
    @endif
    @foreach(\App\Models\SolicitudRespaldo::query()->where('tramite_ausencia_id', $tramite->ausencia?->id)->with(['tramite','unidadSolicitante'])->get() as $relacionada)
        @can('view', $relacionada)
            <x-nexo-acceso :href="route('solicitudes-respaldo.show', $relacionada)" titulo="Solicitud relacionada" :codigo="$relacionada->tramite->codigo" />
        @endcan
    @endforeach
    </div>
</x-proceso-contexto>

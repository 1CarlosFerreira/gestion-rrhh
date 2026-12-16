<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-semibold text-gray-800">Respaldo {{ $respaldo->tramite->codigo }}</h2></x-slot>
    <div class="mx-auto max-w-5xl space-y-5 px-4 py-6">
        <a class="text-brand-primary underline" href="{{ route('respaldos.index') }}">Volver al Banco</a>
        @if (session('status')) <p role="status" class="rounded bg-green-50 p-3 text-green-900">{{ session('status') }}</p> @endif
        @if ($errors->any()) <p role="alert" class="rounded bg-red-50 p-3 text-red-800">{{ $errors->first() }}</p> @endif
        <section class="grid gap-4 rounded bg-white p-5 shadow sm:grid-cols-2">
            <div><h3 class="font-semibold">Disponibilidad administrativa</h3><p>{{ $respaldo->tramite->estadoTramite->nombre }}</p><p class="text-sm text-gray-600">El término del período no cambia esta situación automáticamente.</p></div>
            <div><h3 class="font-semibold">Período autorizado</h3><p>{{ $respaldo->vigente->fecha_desde->format('d/m/Y') }} – {{ $respaldo->vigente->fecha_hasta->format('d/m/Y') }}</p><p class="text-sm text-gray-600">Una cobertura futura deberá quedar dentro de estas fechas.</p></div>
            <div><h3 class="font-semibold">Funcionario de origen</h3><p>{{ $respaldo->vigente->funcionario?->nombre_completo }}</p></div>
            <div><h3 class="font-semibold">Procedencia</h3><p>{{ $respaldo->origen === 'AUSENCIA' ? 'Ausencia aprobada' : 'Acto externo excepcional' }}</p>@if ($respaldo->ausencia)<p>{{ $respaldo->ausencia->tramite->codigo }}</p>@endif</div>
            @if ($respaldo->vigente->unidad)<div><h3 class="font-semibold">Unidad de origen</h3><p>{{ $respaldo->vigente->unidad->nombre }}</p></div>@endif
            @if ($respaldo->origen === 'EXTERNO')
                <div><h3 class="font-semibold">Acto administrativo</h3><p>{{ $respaldo->vigente->referencia_acto }} · {{ $respaldo->vigente->emisor_acto }} · {{ $respaldo->vigente->fecha_acto?->format('d/m/Y') }}</p></div>
                <div class="sm:col-span-2"><h3 class="font-semibold">Fundamento</h3><p>{{ $respaldo->vigente->fundamento }}</p></div>
            @endif
            @can('documents', $respaldo) @if ($respaldo->vigente->evidencia)<a class="text-brand-primary underline sm:col-span-2" href="{{ route('respaldos.evidence.download', [$respaldo->tramite, $respaldo->vigente->evidencia]) }}">Descargar evidencia vigente</a>@endif @endcan
            @can('history', $respaldo)<a class="text-brand-primary underline sm:col-span-2" href="{{ route('respaldos.history', $respaldo->tramite) }}">Ver historial y versiones</a>@endcan
        </section>
        @if ($respaldo->correccionPendiente)
            <section class="rounded bg-amber-50 p-5"><h3 class="font-semibold">Corrección externa pendiente</h3><p>La versión vigente permanece en uso hasta que se autorice la propuesta.</p><p>Período propuesto: {{ $respaldo->correccionPendiente->propuesta->fecha_desde->format('d/m/Y') }} – {{ $respaldo->correccionPendiente->propuesta->fecha_hasta->format('d/m/Y') }}</p>
                @can('documents', $respaldo) <a class="text-brand-primary underline" href="{{ route('respaldos.evidence.download', [$respaldo->tramite, $respaldo->correccionPendiente->propuesta->evidencia]) }}">Evidencia propuesta</a> @endcan
                @can('decide', $respaldo) @if ($respaldo->correccionPendiente->propuesto_por !== auth()->id())<form method="POST" action="{{ route('respaldos.correction.decide', $respaldo->tramite) }}" class="mt-3 flex flex-wrap gap-2">@csrf<input name="motivo" class="rounded border-gray-300" placeholder="Motivo para rechazo"><button name="decision" value="AUTORIZAR" class="rounded bg-brand-primary px-3 py-2 text-white">Autorizar corrección</button><button name="decision" value="RECHAZAR" class="rounded border px-3 py-2">Rechazar</button></form>@endif @endcan
            </section>
        @endif
        @if ($respaldo->origen === 'EXTERNO' && $respaldo->tramite->estadoTramite->codigo === 'PENDIENTE_AUTORIZACION')
            @can('decide', $respaldo) @if ($respaldo->tramite->created_by !== auth()->id())<section class="rounded bg-white p-5 shadow"><h3 class="font-semibold">Resolver propuesta externa</h3><form method="POST" action="{{ route('respaldos.decide', $respaldo->tramite) }}" class="mt-3 flex flex-wrap gap-2">@csrf<input name="motivo" class="rounded border-gray-300" placeholder="Motivo para rechazo"><button name="decision" value="AUTORIZAR" class="rounded bg-brand-primary px-3 py-2 text-white">Autorizar</button><button name="decision" value="RECHAZAR" class="rounded border px-3 py-2">Rechazar</button></form></section>@endif @endcan
        @endif
        @if ($respaldo->tramite->estadoTramite->codigo === 'DISPONIBLE') @can('correct', $respaldo)
            @if ($respaldo->origen === 'AUSENCIA')<section class="rounded bg-white p-5 shadow"><h3 class="font-semibold">Actualizar desde ausencia aprobada</h3><form method="POST" action="{{ route('respaldos.internal.correct', $respaldo->tramite) }}" class="mt-3 flex gap-2">@csrf<input required name="motivo" class="flex-1 rounded border-gray-300" placeholder="Motivo de corrección"><button class="rounded bg-brand-primary px-3 py-2 text-white">Registrar versión</button></form></section>
            @elseif (! $respaldo->correccionPendiente)<a class="inline-block rounded bg-brand-primary px-4 py-2 text-white" href="{{ route('respaldos.external.correct.form', $respaldo->tramite) }}">Proponer corrección externa</a>@endif
        @endcan @endif
    </div>
</x-app-layout>

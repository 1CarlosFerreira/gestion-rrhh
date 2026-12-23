<x-app-layout>
    <x-slot name="header">
        <nav aria-label="Ruta de navegación" class="mb-2 text-sm text-gray-500"><a href="{{ route('ausencias.index') }}" class="hover:text-brand-primary-dark">Ausencias</a><span class="mx-2" aria-hidden="true">/</span>{{ $tramite?->estadoTramite?->codigo === 'DEVUELTA_PARA_CORRECCION' ? 'Corregir ausencia' : ($tramite ? 'Editar borrador' : 'Nueva ausencia') }}</nav>
        <h1 class="text-xl font-semibold text-brand-text">{{ $tramite?->estadoTramite?->codigo === 'DEVUELTA_PARA_CORRECCION' ? 'Corregir ausencia devuelta' : ($tramite ? 'Editar borrador de ausencia' : 'Informar o solicitar una ausencia') }}</h1>
        <p class="mt-1 text-sm text-gray-600">Guarde los antecedentes antes de enviar. La jefatura y Gestión de Personas decidirán según la modalidad indicada.</p>
    </x-slot>

    @php
        $candidatoInicial = (string) old('candidato_persona_id', $detalle?->candidato_persona_id ?? '');
        $modoCandidato = $candidatoInicial !== '' ? 'registrado' : ((old('candidato_nuevo_rut', $detalle?->candidato_nuevo_rut) || old('candidato_nuevo_nombre', $detalle?->candidato_nuevo_nombre)) ? 'nuevo' : 'ninguno');
        $candidatoNombre = $detalle?->candidato_persona_id == $candidatoInicial ? $detalle?->candidatoRegistrado?->nombre_completo : null;
    @endphp

    <div class="nexo-module py-8">
        <div class="mx-auto max-w-4xl space-y-5 px-4 sm:px-6 lg:px-8">
            @if($tramite)
                <p class="rounded-lg border border-gray-200 bg-white px-4 py-3 text-sm text-gray-700">Estado actual: <strong>{{ $tramite->estadoTramite?->nombre }}</strong>. Al enviar, la solicitud continuará a jefatura o a Gestión de Personas según su modalidad y autoridad vigente.</p>
                @php($devolucion = $tramite->historial()->whereIn('action_code', ['DEVOLVER_JEFATURA', 'DEVOLVER_GP'])->latest('id')->first())
                @if($devolucion && $tramite->estadoTramite?->codigo === 'DEVUELTA_PARA_CORRECCION')
                    <p role="alert" class="rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">Observación de devolución: {{ $devolucion->observation }}</p>
                @endif
            @endif
            @if(session('status') && session('status_user_id') === auth()->id())
                <div role="status" class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800">{{ session('status') }}</div>
            @endif
            @if($errors->any())
                <div role="alert" class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800"><p class="font-semibold">Corrija lo siguiente. Los cambios pendientes todavía no se han guardado:</p><ul class="mt-2 list-disc pl-5">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
            @endif

            @if($tramite) @include('ausencias.partials.continuidad') @endif
            <form id="ausencia-form" method="POST" action="{{ $tramite ? route('ausencias.update', $tramite) : route('ausencias.store') }}"
                x-data="{
                    contexto: @js($solicitanteInicial), unidad: @js($dotacionInicial), fecha: @js($fechaInicial),
                    unidadesPorContexto: @js($unidadesPorContexto), funcionarioId: @js($funcionarioInicial), funcionarioNombre: @js($funcionarioNombre),
                    funcionarioAntecedente: @js($antecedenteInicial), candidatoId: @js($candidatoInicial), candidatoNombre: @js($candidatoNombre), modoCandidato: @js($modoCandidato),
                    modalidad: @js(old('modalidad_entrada', $detalle?->modalidad_entrada ?? 'SOLICITUD_AUTORIZACION')),
                    buscarFuncionario: '', buscarCandidato: '', funcionarios: [], candidatos: [], mensajeFuncionario: @js($funcionarioAdvertenciaInicial), mensajeCandidato: '', cargandoFuncionario: false,
                    guardado: @js((bool) $tramite), cambios: false, secuenciaBusqueda: 0, secuenciaValidacion: 0, paginaFuncionarios: 1, ultimaPaginaFuncionarios: 1,
                    funcionarioOriginalId: @js($detalle?->funcionario_id ? (string) $detalle->funcionario_id : ''),
                    funcionarioValido: @js($funcionarioValidoInicial), cambioFuncionarioConfirmado: false,
                    get unidades() { return this.unidadesPorContexto[this.contexto] || []; },
                    get faltaBusquedaFuncionario() { return !this.contexto ? 'Seleccione el contexto solicitante para buscar funcionarios.' : (!this.unidad ? 'Seleccione la unidad de dotación para buscar funcionarios.' : (!this.fecha ? 'Indique la fecha inicial para buscar funcionarios.' : '')); },
                    get requiereConfirmacion() { return Boolean(this.funcionarioOriginalId && this.funcionarioId && this.funcionarioId !== this.funcionarioOriginalId && !this.cambioFuncionarioConfirmado); },
                    cambiarContexto() { this.unidad = this.unidades.length === 1 ? String(this.unidades[0].id) : ''; this.revalidarFuncionario(); this.cambios = true; },
                    limpiarFuncionario() { this.funcionarioId = ''; this.funcionarioNombre = null; this.funcionarioAntecedente = null; this.funcionarioValido = false; this.cambioFuncionarioConfirmado = true; this.funcionarios = []; this.mensajeFuncionario = ''; this.secuenciaBusqueda++; this.secuenciaValidacion++; this.cambios = true; },
                    async revalidarFuncionario() {
                        this.secuenciaBusqueda++; this.funcionarios = []; this.cargandoFuncionario = false; this.secuenciaValidacion++;
                        if (!this.funcionarioId) return;
                        const turno = this.secuenciaValidacion;
                        this.funcionarioValido = false; this.cambios = true;
                        if (!this.contexto || !this.unidad || !this.fecha) { this.mensajeFuncionario = 'Seleccione contexto, unidad y fecha para verificar al funcionario guardado.'; return; }
                        this.mensajeFuncionario = 'Verificando el vínculo del funcionario seleccionado…';
                        const params = new URLSearchParams({ unidad_solicitante_id: this.contexto, unidad_dotacion_id: this.unidad, fecha_desde: this.fecha, funcionario_id: this.funcionarioId });
                        try {
                            const respuesta = await fetch(@js(route('ausencias.funcionarios')) + '?' + params, { headers: { Accept: 'application/json' } });
                            if (turno !== this.secuenciaValidacion) return;
                            if (!respuesta.ok) throw new Error();
                            const datos = await respuesta.json();
                            if (turno !== this.secuenciaValidacion) return;
                            const persona = datos.find(item => String(item.id) === this.funcionarioId);
                            if (persona) { this.funcionarioValido = true; this.funcionarioNombre = persona.nombre; this.funcionarioAntecedente = persona.antecedente; this.mensajeFuncionario = ''; }
                            else { this.mensajeFuncionario = 'El funcionario seleccionado no tiene vínculo vigente en esta unidad y fecha. Seleccione otro explícitamente o ajuste los datos.'; }
                        } catch (_) { if (turno === this.secuenciaValidacion) this.mensajeFuncionario = 'No se pudo verificar al funcionario. Intente nuevamente antes de guardar.'; }
                    },
                    async consultarFuncionarios(pagina = 1) {
                        const turno = ++this.secuenciaBusqueda;
                        this.funcionarios = [];
                        if (this.faltaBusquedaFuncionario) { this.mensajeFuncionario = this.faltaBusquedaFuncionario; this.cargandoFuncionario = false; return; }
                        this.cargandoFuncionario = true; this.mensajeFuncionario = '';
                        const params = new URLSearchParams({ unidad_solicitante_id: this.contexto, unidad_dotacion_id: this.unidad, fecha_desde: this.fecha, buscar: this.buscarFuncionario.trim(), pagina });
                        try {
                            const respuesta = await fetch(@js(route('ausencias.funcionarios')) + '?' + params, { headers: { Accept: 'application/json' } });
                            if (!respuesta.ok) throw new Error();
                            const datos = await respuesta.json();
                            if (turno !== this.secuenciaBusqueda) return;
                            this.funcionarios = datos.data;
                            this.paginaFuncionarios = datos.pagina;
                            this.ultimaPaginaFuncionarios = datos.ultima_pagina;
                            this.mensajeFuncionario = datos.data.length ? '' : 'No hay funcionarios coincidentes en esta unidad y fecha.';
                        } catch (_) { if (turno === this.secuenciaBusqueda) this.mensajeFuncionario = 'No se pudo consultar. Intente nuevamente.'; }
                        finally { if (turno === this.secuenciaBusqueda) this.cargandoFuncionario = false; }
                    },
                    async consultarCandidato() {
                        this.candidatos = []; this.candidatoId = ''; this.candidatoNombre = null; this.cambios = true;
                        if (this.buscarCandidato.trim().length < 8) { this.mensajeCandidato = 'Ingrese un RUT completo para buscar.'; return; }
                        try {
                            const respuesta = await fetch(@js(route('ausencias.candidatos')) + '?' + new URLSearchParams({ rut: this.buscarCandidato.trim() }), { headers: { Accept: 'application/json' } });
                            if (!respuesta.ok) throw new Error();
                            this.candidatos = await respuesta.json();
                            this.mensajeCandidato = this.candidatos.length ? '' : 'No se encontró una persona activa con ese RUT.';
                        } catch (_) { this.mensajeCandidato = 'No se pudo consultar. Intente nuevamente.'; }
                    },
                    cambiarCandidato() { this.candidatoId = ''; this.candidatoNombre = null; this.candidatos = []; this.cambios = true; }
                }" @input="if ($event.target.name) cambios = true" class="space-y-5">
                @csrf
                @if($tramite) @method('PUT') @endif

                <section class="rounded-xl border border-gray-100 bg-white p-5 shadow-sm sm:p-6" aria-labelledby="contexto-titulo">
                    <div class="mb-5"><h2 id="contexto-titulo" class="text-lg font-semibold text-gray-900">1. Funcionario y contexto</h2><p class="mt-1 text-sm text-gray-600">Seleccione al funcionario que estará ausente.</p></div>
                    <div class="grid gap-5 sm:grid-cols-2">
                        <div>
                            <label for="unidad_solicitante_id" class="block text-sm font-medium text-gray-700">Unidad solicitante <span class="text-red-700">*</span></label>
                            @if($contextos->count() === 1)
                                <p class="mt-2 rounded-lg bg-brand-primary-soft px-3 py-2 text-sm font-medium text-brand-primary-dark">{{ $contextos->first()->nombre }}</p>
                                <input type="hidden" name="unidad_solicitante_id" :value="contexto">
                            @else
                                <select id="unidad_solicitante_id" name="unidad_solicitante_id" x-model="contexto" @change="cambiarContexto()" required class="mt-1 w-full rounded-md border-gray-300 text-sm focus:border-brand-primary focus:ring-brand-primary">
                                    <option value="">Seleccione una unidad</option>
                                    @foreach($contextos as $unidad)
                                        <option value="{{ $unidad->id }}">{{ $unidad->nombre }}</option>
                                    @endforeach
                                </select>
                            @endif
                            <x-input-error :messages="$errors->get('unidad_solicitante_id')" class="mt-1" />
                        </div>
                        <div>
                            <label for="unidad_dotacion_id" class="block text-sm font-medium text-gray-700">Unidad de dotación <span class="text-red-700">*</span></label>
                            <template x-if="unidades.length === 1"><div><p class="mt-2 rounded-lg bg-gray-50 px-3 py-2 text-sm text-gray-800" x-text="unidades[0].nombre"></p><input type="hidden" name="unidad_dotacion_id" :value="unidad"></div></template>
                            <template x-if="unidades.length !== 1"><select id="unidad_dotacion_id" name="unidad_dotacion_id" x-model="unidad" @change="revalidarFuncionario()" required class="mt-1 w-full rounded-md border-gray-300 text-sm focus:border-brand-primary focus:ring-brand-primary"><option value="">Seleccione una unidad</option><template x-for="opcion in unidades" :key="opcion.id"><option :value="opcion.id" x-text="opcion.nombre"></option></template></select></template>
                            <x-input-error :messages="$errors->get('unidad_dotacion_id')" class="mt-1" />
                        </div>
                        <div>
                            <label for="fecha_desde" class="block text-sm font-medium text-gray-700">Inicio de la ausencia <span class="text-red-700">*</span></label>
                            <input id="fecha_desde" name="fecha_desde" type="date" x-model="fecha" @change="revalidarFuncionario()" required class="mt-1 w-full rounded-md border-gray-300 text-sm focus:border-brand-primary focus:ring-brand-primary">
                            <x-input-error :messages="$errors->get('fecha_desde')" class="mt-1" />
                        </div>
                        <div>
                            <label for="fecha_hasta" class="block text-sm font-medium text-gray-700">Término de la ausencia <span class="text-red-700">*</span></label>
                            <input id="fecha_hasta" name="fecha_hasta" type="date" value="{{ old('fecha_hasta', $detalle?->fecha_hasta?->toDateString() ?? '') }}" required class="mt-1 w-full rounded-md border-gray-300 text-sm focus:border-brand-primary focus:ring-brand-primary">
                            <x-input-error :messages="$errors->get('fecha_hasta')" class="mt-1" />
                        </div>
                    </div>
                    <div class="mt-5">
                        <label for="buscar_funcionario" class="block text-sm font-medium text-gray-700">Buscar funcionario <span class="text-red-700">*</span></label>
                        <div class="mt-1 flex gap-2"><input id="buscar_funcionario" type="search" x-model="buscarFuncionario" @input.debounce.350ms="consultarFuncionarios()" @focus="if (!funcionarios.length) consultarFuncionarios()" :disabled="Boolean(faltaBusquedaFuncionario)" autocomplete="off" placeholder="Nombre, apellido o RUT" class="min-w-0 flex-1 rounded-md border-gray-300 text-sm focus:border-brand-primary focus:ring-brand-primary disabled:opacity-50"><button type="button" @click="consultarFuncionarios()" :disabled="Boolean(faltaBusquedaFuncionario)" class="rounded-md border border-brand-primary/30 px-3 py-2 text-sm font-semibold text-brand-primary-dark disabled:opacity-50">Ver dotación</button></div>
                        <input type="hidden" name="funcionario_id" :value="funcionarioId">
                        <input type="hidden" name="confirmar_cambio_funcionario" :value="cambioFuncionarioConfirmado ? '1' : '0'">
                        <p class="mt-1 text-xs text-gray-500">La búsqueda se limita a la unidad y fecha indicadas.</p>
                        <p x-show="faltaBusquedaFuncionario" x-text="faltaBusquedaFuncionario" role="status" class="mt-1 text-sm text-gray-600"></p>
                        <p x-show="cargandoFuncionario" role="status" class="mt-2 text-sm text-gray-600">Buscando funcionarios…</p>
                        <p x-show="mensajeFuncionario" x-text="mensajeFuncionario" role="status" class="mt-2 text-sm text-gray-600"></p>
                        <div x-show="requiereConfirmacion" class="mt-3 rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900" role="alert"><p>El funcionario seleccionado es distinto al guardado. Confirme nuevamente el cambio antes de guardar.</p><button type="button" @click="cambioFuncionarioConfirmado = true; cambios = true" class="mt-2 font-semibold underline">Confirmar cambio de funcionario</button></div>
                        <ul x-show="funcionarios.length" class="mt-2 max-h-48 overflow-y-auto rounded-lg border border-gray-200" aria-label="Resultados de funcionarios"><template x-for="persona in funcionarios" :key="persona.id"><li><button type="button" @click="funcionarioId = String(persona.id); funcionarioNombre = persona.nombre; funcionarioAntecedente = persona.antecedente; funcionarioValido = true; cambioFuncionarioConfirmado = funcionarioId !== funcionarioOriginalId; secuenciaBusqueda++; secuenciaValidacion++; mensajeFuncionario = ''; funcionarios = []; cambios = true" class="w-full px-3 py-2 text-left text-sm hover:bg-brand-primary-soft focus:bg-brand-primary-soft"><span x-text="persona.nombre"></span><span class="ml-2 text-gray-500" x-text="persona.rut"></span></button></li></template></ul>
                        <div x-show="funcionarios.length && ultimaPaginaFuncionarios > 1" class="mt-2 flex items-center gap-3 text-sm"><button type="button" @click="consultarFuncionarios(paginaFuncionarios - 1)" :disabled="paginaFuncionarios <= 1 || cargandoFuncionario" class="underline disabled:opacity-50">Anterior</button><span x-text="`Página ${paginaFuncionarios} de ${ultimaPaginaFuncionarios}`"></span><button type="button" @click="consultarFuncionarios(paginaFuncionarios + 1)" :disabled="paginaFuncionarios >= ultimaPaginaFuncionarios || cargandoFuncionario" class="underline disabled:opacity-50">Siguiente</button></div>
                        <div x-show="funcionarioId" class="mt-3 rounded-lg border border-brand-primary/20 bg-brand-primary-soft p-3 text-sm"><p class="font-semibold text-brand-primary-dark" x-text="funcionarioNombre || 'Funcionario seleccionado'"></p><div class="mt-2 grid gap-1 text-gray-700 sm:grid-cols-2"><p>Unidad: <span x-text="funcionarioAntecedente?.unidad || 'Sin dato vigente'"></span></p><p>Estamento: <span x-text="funcionarioAntecedente?.estamento || 'Sin dato'"></span></p><p>Calidad: <span x-text="funcionarioAntecedente?.calidad || 'Sin dato'"></span></p><p>Cargo: <span x-text="funcionarioAntecedente?.cargo || 'Sin dato'"></span></p></div><button type="button" @click="limpiarFuncionario()" class="mt-2 text-sm font-medium text-brand-primary-dark underline">Cambiar funcionario</button></div>
                        <x-input-error :messages="$errors->get('funcionario_id')" class="mt-1" />
                    </div>
                </section>

                <section class="rounded-xl border border-gray-100 bg-white p-5 shadow-sm sm:p-6" aria-labelledby="ausencia-titulo">
                    <div class="mb-5"><h2 id="ausencia-titulo" class="text-lg font-semibold text-gray-900">2. Antecedentes de la ausencia</h2><p class="mt-1 text-sm text-gray-600">Complete lo conocido; el motivo institucional puede quedar pendiente en este borrador.</p></div>
                    <div class="grid gap-5 sm:grid-cols-2">
                        <div>
                            <label for="motivo_ausencia_id" class="block text-sm font-medium text-gray-700">Motivo institucional <span class="text-xs font-normal text-gray-500">Opcional en borrador</span></label>
                            @if($motivos->isEmpty())
                                <p class="mt-2 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-800">Todavía no hay motivos institucionales disponibles. Puede guardar el borrador sin motivo.</p>
                            @else
                                <select id="motivo_ausencia_id" name="motivo_ausencia_id" class="mt-1 w-full rounded-md border-gray-300 text-sm focus:border-brand-primary focus:ring-brand-primary"><option value="">Pendiente</option>@foreach($motivos as $motivo)<option value="{{ $motivo->id }}" @selected((string) old('motivo_ausencia_id', $detalle?->motivo_ausencia_id) === (string) $motivo->id)>{{ $motivo->nombre }}</option>@endforeach</select>
                            @endif
                            <x-input-error :messages="$errors->get('motivo_ausencia_id')" class="mt-1" />
                        </div>
                        <div>
                            <label for="modalidad_entrada" class="block text-sm font-medium text-gray-700">Modalidad <span class="text-red-700">*</span></label>
                            <select id="modalidad_entrada" name="modalidad_entrada" x-model="modalidad" required class="mt-1 w-full rounded-md border-gray-300 text-sm focus:border-brand-primary focus:ring-brand-primary"><option value="SOLICITUD_AUTORIZACION">Solicitar autorización</option><option value="PREVIAMENTE_AUTORIZADA">Informar ausencia previamente autorizada</option></select>
                            <x-input-error :messages="$errors->get('modalidad_entrada')" class="mt-1" />
                        </div>
                    </div>
                    <div x-show="modalidad === 'PREVIAMENTE_AUTORIZADA'" class="mt-5"><label for="referencia_autorizacion_previa" class="block text-sm font-medium text-gray-700">Referencia de autorización previa <span class="text-xs font-normal text-gray-500">Opcional en borrador</span></label><input id="referencia_autorizacion_previa" name="referencia_autorizacion_previa" type="text" maxlength="255" value="{{ old('referencia_autorizacion_previa', $detalle?->referencia_autorizacion_previa ?? '') }}" :disabled="modalidad !== 'PREVIAMENTE_AUTORIZADA'" class="mt-1 w-full rounded-md border-gray-300 text-sm focus:border-brand-primary focus:ring-brand-primary"><x-input-error :messages="$errors->get('referencia_autorizacion_previa')" class="mt-1" /></div>
                    <div class="mt-5"><label for="justificacion" class="block text-sm font-medium text-gray-700">Justificación y antecedentes <span class="text-xs font-normal text-gray-500">Opcional en borrador</span></label><textarea id="justificacion" name="justificacion" rows="4" maxlength="5000" class="mt-1 w-full rounded-md border-gray-300 text-sm focus:border-brand-primary focus:ring-brand-primary">{{ old('justificacion', $detalle?->justificacion ?? '') }}</textarea><x-input-error :messages="$errors->get('justificacion')" class="mt-1" /></div>
                </section>

                <section class="rounded-xl border border-gray-100 bg-white p-5 shadow-sm sm:p-6" aria-labelledby="candidato-titulo">
                    <div class="mb-5"><h2 id="candidato-titulo" class="text-lg font-semibold text-gray-900">3. Propuesta de candidato</h2><p class="mt-1 text-sm text-gray-600">Opcional. Esta propuesta no crea una contratación ni reserva.</p></div>
                    <label for="modo_candidato" class="block text-sm font-medium text-gray-700">¿Desea proponer un candidato?</label>
                    <select id="modo_candidato" x-model="modoCandidato" @change="cambiarCandidato()" class="mt-1 w-full rounded-md border-gray-300 text-sm focus:border-brand-primary focus:ring-brand-primary sm:max-w-md"><option value="ninguno">Sin candidato</option><option value="registrado">Persona registrada</option><option value="nuevo">Persona nueva</option></select>
                    <div x-show="modoCandidato === 'registrado'" class="mt-5"><label for="buscar_candidato" class="block text-sm font-medium text-gray-700">Buscar persona registrada por RUT completo</label><div class="mt-1 flex flex-wrap gap-2"><input id="buscar_candidato" type="search" x-model="buscarCandidato" autocomplete="off" class="min-w-0 flex-1 rounded-md border-gray-300 text-sm focus:border-brand-primary focus:ring-brand-primary" placeholder="12.345.678-5"><button type="button" @click="consultarCandidato()" class="rounded-md border border-brand-primary/30 px-4 py-2 text-sm font-semibold text-brand-primary-dark hover:bg-brand-primary-soft">Buscar</button></div><input type="hidden" name="candidato_persona_id" :value="modoCandidato === 'registrado' ? candidatoId : ''"><p x-show="mensajeCandidato" x-text="mensajeCandidato" role="status" class="mt-2 text-sm text-gray-600"></p><ul x-show="candidatos.length" class="mt-2 rounded-lg border border-gray-200" aria-label="Resultados de candidatos"><template x-for="persona in candidatos" :key="persona.id"><li><button type="button" @click="candidatoId = String(persona.id); candidatoNombre = persona.nombre; candidatos = []; cambios = true" class="w-full px-3 py-2 text-left text-sm hover:bg-brand-primary-soft"><span x-text="persona.nombre"></span><span class="ml-2 text-gray-500" x-text="persona.rut"></span></button></li></template></ul><p x-show="candidatoId" class="mt-3 rounded-lg bg-brand-primary-soft p-3 text-sm text-brand-primary-dark">Seleccionado: <span x-text="candidatoNombre || 'persona registrada'"></span></p><x-input-error :messages="$errors->get('candidato_persona_id')" class="mt-1" /></div>
                    <div x-show="modoCandidato === 'nuevo'" class="mt-5 grid gap-4 sm:grid-cols-2"><div><label for="candidato_nuevo_rut" class="block text-sm font-medium text-gray-700">RUT del candidato nuevo</label><input id="candidato_nuevo_rut" name="candidato_nuevo_rut" type="text" maxlength="20" value="{{ old('candidato_nuevo_rut', $detalle?->candidato_nuevo_rut ?? '') }}" :disabled="modoCandidato !== 'nuevo'" class="mt-1 w-full rounded-md border-gray-300 text-sm focus:border-brand-primary focus:ring-brand-primary"><x-input-error :messages="$errors->get('candidato_nuevo_rut')" class="mt-1" /></div><div><label for="candidato_nuevo_nombre" class="block text-sm font-medium text-gray-700">Nombre del candidato nuevo</label><input id="candidato_nuevo_nombre" name="candidato_nuevo_nombre" type="text" maxlength="255" value="{{ old('candidato_nuevo_nombre', $detalle?->candidato_nuevo_nombre ?? '') }}" :disabled="modoCandidato !== 'nuevo'" class="mt-1 w-full rounded-md border-gray-300 text-sm focus:border-brand-primary focus:ring-brand-primary"><x-input-error :messages="$errors->get('candidato_nuevo_nombre')" class="mt-1" /></div></div>
                </section>

                <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-gray-100 bg-white p-4 shadow-sm"><p class="text-sm text-gray-600" aria-live="polite" x-text="cambios ? 'Cambios pendientes de guardar' : (guardado ? 'Información guardada' : 'Borrador nuevo sin guardar')"></p><div class="flex flex-wrap items-center gap-3"><a href="{{ route('ausencias.index') }}" class="text-sm font-medium text-gray-600 hover:text-gray-900">Volver al listado</a><button type="submit" :disabled="!funcionarioValido || requiereConfirmacion" class="rounded-md bg-brand-primary px-5 py-2 text-sm font-semibold text-white hover:bg-brand-primary-dark focus:outline-none focus:ring-2 focus:ring-brand-primary focus:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50">{{ $tramite?->estadoTramite?->codigo === 'DEVUELTA_PARA_CORRECCION' ? 'Guardar correcciones' : 'Guardar borrador' }}</button>@if($tramite)<button type="submit" name="intencion" value="reenviar" :disabled="!funcionarioValido || requiereConfirmacion" class="rounded-md border border-brand-primary px-5 py-2 text-sm font-semibold text-brand-primary-dark disabled:cursor-not-allowed disabled:opacity-50">{{ $tramite->estadoTramite?->codigo === 'DEVUELTA_PARA_CORRECCION' ? 'Reenviar correcciones' : 'Enviar ausencia' }}</button>@endif</div></div>
            </form>
        </div>
    </div>
</x-app-layout>

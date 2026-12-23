@php
    $user = auth()->user();
    $puedeAusencias = $user->canAny(['ausencias.ver', 'ausencias.autorizar_jefatura', 'ausencias.validar_gp', 'ausencias.ver_historial']);
    $puedeReemplazos = $user->canAny(['reemplazos.crear', 'reemplazos.revisar', 'tramites.ver_unidades', 'tramites.ver_todos']);
    $puedeTrabajo = $puedeAusencias || $puedeReemplazos || $user->canAny(['solicitudes_respaldo.ver', 'solicitudes_respaldo.revisar', 'contratos_respaldo.ver', 'contratos_respaldo.revisar']);
    $rutaReemplazos = $user->can('reemplazos.revisar') ? 'gestion-personas.reemplazos.index' : ($user->can('tramites.ver_todos') ? 'admin.tramites.index' : 'dashboard');
    $grupos = [
        'INICIO' => [['Dashboard', route('dashboard'), 'panel', request()->routeIs('dashboard')]],
        'MI TRABAJO' => array_values(array_filter([
            $puedeTrabajo ? ['Tareas pendientes', route('trabajo.tareas'), 'lista', request()->routeIs('trabajo.tareas')] : null,
            $puedeTrabajo ? ['Solicitudes y seguimiento', route('trabajo.seguimiento'), 'lista', request()->routeIs('trabajo.seguimiento')] : null,
        ])),
        'GESTIÓN RRHH' => array_values(array_filter([
            $puedeAusencias ? ['Ausencias', route('ausencias.index'), 'calendario', request()->routeIs('ausencias.*')] : null,
            $user->can('viewAny', App\Models\RespaldoAdministrativo::class) ? ['Banco de respaldos', route('respaldos.index'), 'archivo', request()->routeIs('respaldos.*')] : null,
            $user->can('viewAny', App\Models\SolicitudRespaldo::class) ? ['Solicitudes de respaldo', route('solicitudes-respaldo.index'), 'lista', request()->routeIs('solicitudes-respaldo.*') && ! request()->routeIs('solicitudes-respaldo.recibidas')] : null,
            $user->active && $user->can('solicitudes_respaldo.ver_recibidas') ? ['Respaldos recibidos', route('solicitudes-respaldo.recibidas'), 'archivo', request()->routeIs('solicitudes-respaldo.recibidas')] : null,
            $user->can('viewAny', App\Models\ContratoRespaldo::class) ? ['Contrataciones', route('contratos-respaldo.index'), 'documento', request()->routeIs('contratos-respaldo.*')] : null,
            $puedeReemplazos ? ['Reemplazos V2/V3', route($rutaReemplazos), 'personas', request()->routeIs('reemplazos.*', 'gestion-personas.reemplazos.*', 'admin.tramites.*') && ! request()->routeIs('reemplazos.create')] : null,
            $user->can('crear-reemplazo') ? ['Nueva solicitud de reemplazo', route('reemplazos.create'), 'agregar', request()->routeIs('reemplazos.create')] : null,
        ])),
        'PERSONAS' => array_values(array_filter([
            $user->can('viewAny', App\Models\PersonaUnidadVinculo::class) ? ['Dotación', route('admin.dotacion.index'), 'personas', request()->routeIs('admin.dotacion.*')] : null,
            $user->can('personas.ver') ? ['Funcionarios y trayectoria', route('admin.personas.index'), 'personas', request()->routeIs('admin.personas.*')] : null,
        ])),
        'ADMINISTRACIÓN' => array_values(array_filter([
            $user->can('admin.usuarios') ? ['Usuarios y permisos', route('admin.usuarios.index'), 'seguridad', request()->routeIs('admin.usuarios.*')] : ($user->can('admin.roles_permisos') ? ['Usuarios y permisos', route('admin.roles-permisos.index'), 'seguridad', request()->routeIs('admin.roles-permisos.*')] : null),
            $user->can('estructura_organizacional.ver') ? ['Estructura organizacional', route('admin.estructura.index'), 'edificio', request()->routeIs('admin.estructura.*') && ! request()->routeIs('admin.estructura.organigrama')] : null,
            $user->can('estructura_organizacional.ver') ? ['Organigrama', route('admin.estructura.organigrama'), 'edificio', request()->routeIs('admin.estructura.organigrama')] : null,
            $user->canAny(['responsabilidades.ver', 'accesos_operativos.ver', 'calidades_contractuales.ver', 'tipos_unidad_organizacional.gestionar']) ? ['Configuración y catálogos', route($user->can('responsabilidades.ver') ? 'admin.responsabilidades.index' : ($user->can('accesos_operativos.ver') ? 'admin.accesos.index' : ($user->can('calidades_contractuales.ver') ? 'admin.calidades.index' : 'admin.tipos-organizacionales.index'))), 'ajustes', request()->routeIs('admin.responsabilidades.*', 'admin.accesos.*', 'admin.calidades.*', 'admin.tipos-organizacionales.*')] : null,
        ])),
    ];
    $iconos = [
        'panel' => 'M3 3h7v7H3z M14 3h7v7h-7z M3 14h7v7H3z M14 14h7v7h-7z',
        'lista' => 'M8 6h13 M8 12h13 M8 18h13 M3 6h.01 M3 12h.01 M3 18h.01',
        'calendario' => 'M3 5h18v16H3z M7 3v4 M17 3v4 M3 10h18',
        'archivo' => 'M3 4h18v5H3z M5 9v12h14V9 M10 13h4',
        'documento' => 'M6 3h9l4 4v14H6z M15 3v5h4 M9 12h7 M9 16h7',
        'personas' => 'M16 20v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2 M9 10a4 4 0 1 0 0-8 4 4 0 0 0 0 8 M18 10a3 3 0 0 1 0 6 M20 20v-2a4 4 0 0 0-2-3',
        'agregar' => 'M12 5v14 M5 12h14',
        'seguridad' => 'M12 2l9 4v6c0 6-4 9-9 10-5-1-9-4-9-10V6z M9 12l2 2 4-4',
        'edificio' => 'M4 21V4h16v17 M8 8h2 M14 8h2 M8 12h2 M14 12h2 M8 16h2 M14 16h2 M2 21h20',
        'ajustes' => 'M12 3v2 M12 19v2 M3 12h2 M19 12h2 M5.6 5.6L7 7 M17 17l1.4 1.4 M18.4 5.6L17 7 M7 17l-1.4 1.4 M12 16a4 4 0 1 0 0-8 4 4 0 0 0 0 8',
    ];
@endphp

<div x-cloak x-show="mobileOpen" class="fixed inset-0 z-40 bg-slate-950/50 lg:hidden" @click="mobileOpen = false" aria-hidden="true"></div>
<aside id="nexo-sidebar" class="fixed inset-y-0 left-0 z-50 flex flex-col border-r border-slate-200 bg-white shadow-xl transition-all duration-200 lg:shadow-none"
    :class="[mobileOpen ? 'translate-x-0' : '-translate-x-full lg:translate-x-0', sidebarOpen ? 'w-64' : 'w-64 lg:w-20']" aria-label="Navegación principal">
    <div class="flex h-16 shrink-0 items-center justify-between border-b border-slate-100 px-4">
        <a href="{{ route('dashboard') }}" class="flex min-w-0 items-center gap-3 rounded-md focus-visible:outline focus-visible:outline-2 focus-visible:outline-brand-primary-dark">
            <x-brand-logo variant="mark" alt="" class="h-9 w-9 shrink-0" />
            <span x-show="sidebarOpen || mobileOpen" class="truncate text-sm font-bold tracking-wide text-brand-primary-dark">NEXO RRHH</span>
        </a>
        <button type="button" class="rounded-md p-2 text-slate-600 hover:bg-slate-100 lg:hidden" @click="mobileOpen = false" aria-label="Cerrar navegación">✕</button>
    </div>
    <nav class="min-h-0 flex-1 overflow-y-auto px-3 py-4" aria-label="Secciones">
        @foreach($grupos as $titulo => $items)
            @if($items !== [])
                <section class="mb-5" aria-label="{{ $titulo }}">
                    <h2 x-show="sidebarOpen || mobileOpen" class="mb-2 px-3 text-[11px] font-bold tracking-widest text-slate-500">{{ $titulo }}</h2>
                    @foreach($items as [$nombre, $href, $icono, $activo])
                        <a href="{{ $href }}" title="{{ $nombre }}" @click="mobileOpen = false" @class([
                            'my-0.5 flex min-h-10 items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium transition focus-visible:outline focus-visible:outline-2 focus-visible:outline-brand-primary-dark',
                            'bg-brand-primary-soft text-brand-primary-dark ring-1 ring-brand-primary/20' => $activo,
                            'text-slate-600 hover:bg-slate-100 hover:text-slate-900' => ! $activo,
                        ]) @if($activo) aria-current="page" @endif>
                            <svg class="h-5 w-5 shrink-0" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="{{ $iconos[$icono] }}" /></svg>
                            <span x-show="sidebarOpen || mobileOpen" class="leading-tight">{{ $nombre }}</span>
                        </a>
                    @endforeach
                </section>
            @endif
        @endforeach
    </nav>
    <div class="border-t border-slate-100 p-3">
        <button type="button" class="hidden w-full items-center gap-3 rounded-lg px-3 py-2 text-sm text-slate-600 hover:bg-slate-100 lg:flex" @click="sidebarOpen = ! sidebarOpen; localStorage.setItem('nexo-sidebar-open', sidebarOpen ? '1' : '0')" :aria-expanded="sidebarOpen.toString()" aria-controls="nexo-sidebar" title="Contraer o expandir navegación">
            <svg class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="1.7" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 6h16 M4 12h16 M4 18h16" /></svg>
            <span x-show="sidebarOpen">Contraer menú</span>
        </button>
    </div>
</aside>

<header class="sticky top-0 z-30 flex h-16 items-center justify-between border-b border-slate-200 bg-white/95 px-4 backdrop-blur transition-all duration-200 sm:px-6" :class="sidebarOpen ? 'lg:ml-64' : 'lg:ml-20'">
    <div class="flex items-center gap-3">
        <button type="button" class="rounded-md p-2 text-brand-primary-dark hover:bg-brand-primary-soft focus-visible:outline focus-visible:outline-2 focus-visible:outline-brand-primary lg:hidden" @click="mobileOpen = true" aria-label="Abrir navegación" :aria-expanded="mobileOpen.toString()" aria-controls="nexo-sidebar">☰</button>
        <span class="text-sm font-semibold text-brand-primary-dark">Hospital de Illapel <span class="hidden text-slate-400 sm:inline">·</span> <span class="hidden text-slate-600 sm:inline">Gestión RRHH</span></span>
    </div>
    <div class="flex items-center gap-3 text-right">
        <div class="hidden leading-tight sm:block"><p class="max-w-48 truncate text-sm font-semibold text-slate-800">{{ $user->name }}</p><p class="text-xs text-slate-500">{{ $user->getRoleNames()->join(', ') ?: 'Sin rol' }}</p></div>
        <a href="{{ route('profile.edit') }}" class="rounded-md px-2 py-2 text-sm font-medium text-brand-primary-dark hover:bg-brand-primary-soft">Mi perfil</a>
        <form method="POST" action="{{ route('logout') }}">@csrf<button type="submit" class="rounded-md px-2 py-2 text-sm text-slate-600 hover:bg-slate-100">Cerrar sesión</button></form>
    </div>
</header>

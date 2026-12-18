@php
    $permisosAdministracion = ['admin.usuarios', 'admin.roles_permisos', 'responsabilidades.ver', 'accesos_operativos.ver', 'calidades_contractuales.ver'];
    $muestraAdministracion = auth()->user()->canAny($permisosAdministracion);
    $muestraOrganizacionConsulta = auth()->user()->can('estructura_organizacional.ver') && ! $muestraAdministracion;
@endphp

<nav x-data="{ open: false }" class="border-b border-gray-100 bg-white">
    <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
        <div class="flex h-16 justify-between">
            <div class="flex items-center gap-4 sm:gap-6">
                <a href="{{ route('dashboard') }}" class="flex shrink-0 items-center gap-2 rounded-md focus:outline-none focus:ring-2 focus:ring-brand-primary focus:ring-offset-2">
                    <x-brand-logo variant="mark" alt="" class="h-9 w-9" />
                    <span class="text-base font-semibold tracking-tight text-brand-text sm:hidden lg:inline">Gestión RRHH</span>
                </a>
                <div class="hidden items-center gap-4 sm:flex lg:gap-8">
                    <x-nav-link :href="route('dashboard')" :active="request()->routeIs('dashboard')">Inicio</x-nav-link>
                    @canany(['crear-ausencia', 'ausencias.autorizar_jefatura', 'ausencias.validar_gp', 'ausencias.ver_historial', 'crear-reemplazo', 'reemplazos.revisar', 'tramites.ver_todos', 'tramites.ver_unidades', 'respaldos.ver', 'solicitudes_respaldo.ver', 'solicitudes_respaldo.revisar', 'solicitudes_respaldo.ver_recibidas', 'contratos_respaldo.ver', 'contratos_respaldo.revisar'])
                        <x-dropdown align="left" width="w-64">
                            <x-slot name="trigger">
                            <button type="button" :aria-expanded="open" @keydown.escape.stop="open = false" @class([
                                'inline-flex items-center gap-1 border-b-2 px-1 pt-1 text-sm font-medium leading-5 focus:outline-none transition duration-150 ease-in-out',
                                'border-brand-primary text-gray-900 focus:border-brand-primary-dark' => request()->routeIs('reemplazos.*', 'gestion-personas.reemplazos.*', 'admin.tramites.*'),
                                'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300 focus:text-gray-700 focus:border-gray-300' => ! (request()->routeIs('reemplazos.*', 'gestion-personas.reemplazos.*', 'admin.tramites.*')),
                            ])>
                                Trámites<span aria-hidden="true">▾</span>
                            </button>
                            </x-slot>
                            <x-slot name="content">
                                <div @keydown.escape.stop="open = false">
                                    @can('tramites.ver_todos')
                                        <x-dropdown-link :href="route('admin.tramites.index')" :class="request()->routeIs('admin.tramites.*') ? 'bg-brand-primary-soft text-brand-primary-dark font-medium' : ''" :aria-current="request()->routeIs('admin.tramites.*') ? 'page' : null">Todos los trámites</x-dropdown-link>
                                    @endcan
                                    @can('tramites.ver_unidades')
                                        <x-dropdown-link :href="route('dashboard')">Solicitudes de mis unidades</x-dropdown-link>
                                    @endcan
                                    @can('crear-reemplazo')
                                        <x-dropdown-link :href="route('reemplazos.create')" :class="request()->routeIs('reemplazos.*') ? 'bg-brand-primary-soft text-brand-primary-dark font-medium' : ''" :aria-current="request()->routeIs('reemplazos.*') ? 'page' : null">Nueva solicitud de reemplazo</x-dropdown-link>
                                    @endcan
                                    @can('crear-ausencia')
                                        <x-dropdown-link :href="route('ausencias.index')" :class="request()->routeIs('ausencias.*') ? 'bg-brand-primary-soft text-brand-primary-dark font-medium' : ''">Gestión de Ausencias</x-dropdown-link>
                                        <x-dropdown-link :href="route('ausencias.create')">Nueva ausencia</x-dropdown-link>
                                    @endcan
                                    @canany(['ausencias.autorizar_jefatura', 'ausencias.validar_gp'])
                                        @cannot('crear-ausencia')
                                            <x-dropdown-link :href="route('ausencias.index')" :class="request()->routeIs('ausencias.*') ? 'bg-brand-primary-soft text-brand-primary-dark font-medium' : ''">Ausencias pendientes</x-dropdown-link>
                                        @endcannot
                                    @endcanany
                                    @can('reemplazos.revisar')
                                        <x-dropdown-link :href="route('gestion-personas.reemplazos.index')" :class="request()->routeIs('gestion-personas.reemplazos.*') ? 'bg-brand-primary-soft text-brand-primary-dark font-medium' : ''" :aria-current="request()->routeIs('gestion-personas.reemplazos.*') ? 'page' : null">Revisión de reemplazos</x-dropdown-link>
                                    @endcan
                                    @can('viewAny', App\Models\RespaldoAdministrativo::class)
                                        <x-dropdown-link :href="route('respaldos.index')" :class="request()->routeIs('respaldos.*') ? 'bg-brand-primary-soft text-brand-primary-dark font-medium' : ''">Banco de Respaldos</x-dropdown-link>
                                    @endcan
                                    @can('viewAny', App\Models\SolicitudRespaldo::class)
                                        <x-dropdown-link :href="route('solicitudes-respaldo.index')">Solicitudes de respaldos</x-dropdown-link>
                                    @endcan
                                    @can('solicitudes_respaldo.ver_recibidas')
                                        <x-dropdown-link :href="route('solicitudes-respaldo.recibidas')">Respaldos recibidos</x-dropdown-link>
                                    @endcan
                                    @can('viewAny', App\Models\ContratoRespaldo::class)
                                        <x-dropdown-link :href="route('contratos-respaldo.index')">Contratos desde respaldos</x-dropdown-link>
                                    @endcan
                                </div>
                            </x-slot>
                        </x-dropdown>
                    @endcanany
                    @if(auth()->user()->can('personas.ver') && auth()->user()->can('dotacion.ver_todas'))
                        <x-dropdown align="left" width="w-64">
                            <x-slot name="trigger">
                            <button type="button" :aria-expanded="open" @keydown.escape.stop="open = false" @class([
                                'inline-flex items-center gap-1 border-b-2 px-1 pt-1 text-sm font-medium leading-5 focus:outline-none transition duration-150 ease-in-out',
                                'border-brand-primary text-gray-900 focus:border-brand-primary-dark' => request()->routeIs('admin.personas.*', 'admin.dotacion.*'),
                                'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300 focus:text-gray-700 focus:border-gray-300' => ! (request()->routeIs('admin.personas.*', 'admin.dotacion.*')),
                            ])>
                                Personas<span aria-hidden="true">▾</span>
                            </button>
                            </x-slot>
                            <x-slot name="content">
                                <div @keydown.escape.stop="open = false">
                                    <x-dropdown-link :href="route('admin.personas.index')" :class="request()->routeIs('admin.personas.*') ? 'bg-brand-primary-soft text-brand-primary-dark font-medium' : ''" :aria-current="request()->routeIs('admin.personas.*') ? 'page' : null">Personas</x-dropdown-link>
                                    @can('dotacion.ver')
                                        <x-dropdown-link :href="route('admin.dotacion.index')" :class="request()->routeIs('admin.dotacion.*') ? 'bg-brand-primary-soft text-brand-primary-dark font-medium' : ''" :aria-current="request()->routeIs('admin.dotacion.*') ? 'page' : null">Dotación</x-dropdown-link>
                                    @endcan
                                </div>
                            </x-slot>
                        </x-dropdown>
                    @else
                        @can('dotacion.ver')
                            <x-nav-link :href="route('admin.dotacion.index')" :active="request()->routeIs('admin.dotacion.*')">Dotación</x-nav-link>
                        @endcan
                    @endif
                    @if ($muestraOrganizacionConsulta)
                        <x-dropdown align="left" width="w-64">
                            <x-slot name="trigger">
                                <button type="button" :aria-expanded="open" @keydown.escape.stop="open = false" @class([
                                    'inline-flex items-center gap-1 border-b-2 px-1 pt-1 text-sm font-medium leading-5 focus:outline-none transition duration-150 ease-in-out',
                                    'border-brand-primary text-gray-900 focus:border-brand-primary-dark' => request()->routeIs('admin.estructura.*'),
                                    'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300 focus:text-gray-700 focus:border-gray-300' => ! request()->routeIs('admin.estructura.*'),
                                ])>
                                    Organización<span aria-hidden="true">▾</span>
                                </button>
                            </x-slot>
                            <x-slot name="content">
                                <div @keydown.escape.stop="open = false">
                                    <x-dropdown-link :href="route('admin.estructura.index')" :class="request()->routeIs('admin.estructura.index') ? 'bg-brand-primary-soft text-brand-primary-dark font-medium' : ''">Estructura organizacional</x-dropdown-link>
                                    <x-dropdown-link :href="route('admin.estructura.organigrama')" :class="request()->routeIs('admin.estructura.organigrama') ? 'bg-brand-primary-soft text-brand-primary-dark font-medium' : ''">Organigrama</x-dropdown-link>
                                </div>
                            </x-slot>
                        </x-dropdown>
                    @endif
                    @if ($muestraAdministracion)
                        <x-dropdown align="left" width="w-64">
                            <x-slot name="trigger">
                            <button type="button" :aria-expanded="open" @keydown.escape.stop="open = false" @class([
                                'inline-flex items-center gap-1 border-b-2 px-1 pt-1 text-sm font-medium leading-5 focus:outline-none transition duration-150 ease-in-out',
                                'border-brand-primary text-gray-900 focus:border-brand-primary-dark' => request()->routeIs('admin.usuarios.*', 'admin.roles-permisos.*', 'admin.estructura.*', 'admin.tipos-organizacionales.*', 'admin.responsabilidades.*', 'admin.accesos.*', 'admin.calidades.*'),
                                'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300 focus:text-gray-700 focus:border-gray-300' => ! (request()->routeIs('admin.usuarios.*', 'admin.roles-permisos.*', 'admin.estructura.*', 'admin.tipos-organizacionales.*', 'admin.responsabilidades.*', 'admin.accesos.*', 'admin.calidades.*')),
                            ])>
                                Administración<span aria-hidden="true">▾</span>
                            </button>
                            </x-slot>
                            <x-slot name="content">
                                <div @keydown.escape.stop="open = false">
                                    @can('admin.usuarios')
                                        <x-dropdown-link :href="route('admin.usuarios.index')" :class="request()->routeIs('admin.usuarios.*') ? 'bg-brand-primary-soft text-brand-primary-dark font-medium' : ''" :aria-current="request()->routeIs('admin.usuarios.*') ? 'page' : null">Usuarios</x-dropdown-link>
                                    @endcan
                                    @can('admin.roles_permisos')
                                        <x-dropdown-link :href="route('admin.roles-permisos.index')" :class="request()->routeIs('admin.roles-permisos.*') ? 'bg-brand-primary-soft text-brand-primary-dark font-medium' : ''" :aria-current="request()->routeIs('admin.roles-permisos.*') ? 'page' : null">Roles y permisos</x-dropdown-link>
                                    @endcan
                                    @can('estructura_organizacional.ver')
                                        <x-dropdown-link :href="route('admin.estructura.index')" :class="request()->routeIs('admin.estructura.*', 'admin.tipos-organizacionales.*') ? 'bg-brand-primary-soft text-brand-primary-dark font-medium' : ''" :aria-current="request()->routeIs('admin.estructura.*', 'admin.tipos-organizacionales.*') ? 'page' : null">Estructura organizacional</x-dropdown-link>
                                    @endcan
                                    @can('responsabilidades.ver')
                                        <x-dropdown-link :href="route('admin.responsabilidades.index')" :class="request()->routeIs('admin.responsabilidades.*') ? 'bg-brand-primary-soft text-brand-primary-dark font-medium' : ''" :aria-current="request()->routeIs('admin.responsabilidades.*') ? 'page' : null">Responsables</x-dropdown-link>
                                    @endcan
                                    @can('accesos_operativos.ver')
                                        <x-dropdown-link :href="route('admin.accesos.index')" :class="request()->routeIs('admin.accesos.*') ? 'bg-brand-primary-soft text-brand-primary-dark font-medium' : ''" :aria-current="request()->routeIs('admin.accesos.*') ? 'page' : null">Accesos operativos</x-dropdown-link>
                                    @endcan
                                    @can('calidades_contractuales.ver')
                                        <x-dropdown-link :href="route('admin.calidades.index')" :class="request()->routeIs('admin.calidades.*') ? 'bg-brand-primary-soft text-brand-primary-dark font-medium' : ''" :aria-current="request()->routeIs('admin.calidades.*') ? 'page' : null">Calidades contractuales</x-dropdown-link>
                                    @endcan
                                </div>
                            </x-slot>
                        </x-dropdown>
                    @endif
                </div>
            </div>
            <div class="hidden items-center sm:flex">
                <x-dropdown align="right" width="w-64">
                    <x-slot name="trigger">
                        <button type="button" :aria-expanded="open" @keydown.escape.stop="open = false" @class([
                                'inline-flex items-center gap-1 border-b-2 px-1 pt-1 text-sm font-medium leading-5 focus:outline-none transition duration-150 ease-in-out',
                                'border-brand-primary text-gray-900 focus:border-brand-primary-dark' => request()->routeIs('profile.*'),
                                'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300 focus:text-gray-700 focus:border-gray-300' => ! (request()->routeIs('profile.*')),
                            ])>
                                <span class="max-w-24 truncate lg:max-w-48">{{ Auth::user()->name }}</span><span aria-hidden="true">▾</span>
                            </button>
                    </x-slot>
                    <x-slot name="content">
                        <div @keydown.escape.stop="open = false">
                            <div class="border-b border-gray-100 px-4 py-3 break-words">
                                <div class="text-sm font-medium text-gray-800">{{ Auth::user()->name }}</div>
                                <div class="text-xs text-gray-500">{{ Auth::user()->getRoleNames()->join(', ') ?: 'Sin rol asignado' }}</div>
                            </div>
                            <x-dropdown-link :href="route('profile.edit')" :class="request()->routeIs('profile.*') ? 'bg-brand-primary-soft text-brand-primary-dark font-medium' : ''">Mi perfil</x-dropdown-link>
                            <form method="POST" action="{{ route('logout') }}">
                                @csrf
                                <button type="submit" class="block w-full px-4 py-2 text-start text-sm text-gray-700 hover:bg-gray-100 focus:outline-none focus:bg-gray-100">Cerrar sesión</button>
                            </form>
                        </div>
                    </x-slot>
                </x-dropdown>
            </div>
            <button type="button" @click="open = ! open" :aria-expanded="open" aria-controls="navigation-mobile" class="rounded-md p-2 text-gray-600 hover:bg-brand-primary-soft hover:text-brand-primary-dark focus:outline-none focus:ring-2 focus:ring-brand-primary sm:hidden" aria-label="Abrir menú">☰</button>
        </div>
    </div>
    <div id="navigation-mobile" x-show="open" @keydown.escape.stop="open = false" style="display: none;" class="border-t px-4 py-3 sm:hidden">
        <x-responsive-nav-link :href="route('dashboard')" :active="request()->routeIs('dashboard')">Inicio</x-responsive-nav-link>
                @can('viewAny', App\Models\RespaldoAdministrativo::class)<x-responsive-nav-link :href="route('respaldos.index')" :active="request()->routeIs('respaldos.*')">Banco de Respaldos</x-responsive-nav-link>@endcan
        @can('viewAny', App\Models\SolicitudRespaldo::class)<x-responsive-nav-link :href="route('solicitudes-respaldo.index')" :active="request()->routeIs('solicitudes-respaldo.*')">Solicitudes de respaldos</x-responsive-nav-link>@endcan
        @can('solicitudes_respaldo.ver_recibidas')<x-responsive-nav-link :href="route('solicitudes-respaldo.recibidas')" :active="request()->routeIs('solicitudes-respaldo.recibidas')">Respaldos recibidos</x-responsive-nav-link>@endcan
        @canany(['crear-ausencia', 'ausencias.autorizar_jefatura', 'ausencias.validar_gp', 'ausencias.ver_historial', 'crear-reemplazo', 'reemplazos.revisar', 'tramites.ver_todos', 'tramites.ver_unidades'])
            <section class="mt-3 border-t border-gray-100 pt-3">
                <h2 class="px-3 pb-1 text-xs font-semibold uppercase tracking-wide text-gray-500">Trámites</h2>
                @can('tramites.ver_todos')
                    <x-responsive-nav-link :href="route('admin.tramites.index')" :active="request()->routeIs('admin.tramites.*')">Todos los trámites</x-responsive-nav-link>
                @endcan
                @can('tramites.ver_unidades')
                    <x-responsive-nav-link :href="route('dashboard')" :active="request()->routeIs('dashboard')">Solicitudes de mis unidades</x-responsive-nav-link>
                @endcan
                @can('crear-reemplazo')
                    <x-responsive-nav-link :href="route('reemplazos.create')" :active="request()->routeIs('reemplazos.*')">Nueva solicitud de reemplazo</x-responsive-nav-link>
                @endcan
                @can('crear-ausencia')
                    <x-responsive-nav-link :href="route('ausencias.index')" :active="request()->routeIs('ausencias.index', 'ausencias.edit')">Gestión de Ausencias</x-responsive-nav-link>
                    <x-responsive-nav-link :href="route('ausencias.create')" :active="request()->routeIs('ausencias.create')">Nueva ausencia</x-responsive-nav-link>
                @endcan
                @canany(['ausencias.autorizar_jefatura', 'ausencias.validar_gp'])
                    @cannot('crear-ausencia')
                        <x-responsive-nav-link :href="route('ausencias.index')" :active="request()->routeIs('ausencias.*')">Ausencias pendientes</x-responsive-nav-link>
                    @endcannot
                @endcanany
                @can('reemplazos.revisar')
                    <x-responsive-nav-link :href="route('gestion-personas.reemplazos.index')" :active="request()->routeIs('gestion-personas.reemplazos.*')">Revisión de reemplazos</x-responsive-nav-link>
                @endcan
            </section>
        @endcanany
        @if(auth()->user()->can('personas.ver') && auth()->user()->can('dotacion.ver_todas'))
            <section class="mt-3 border-t border-gray-100 pt-3">
                <h2 class="px-3 pb-1 text-xs font-semibold uppercase tracking-wide text-gray-500">Personas</h2>
                <x-responsive-nav-link :href="route('admin.personas.index')" :active="request()->routeIs('admin.personas.*')">Personas</x-responsive-nav-link>
                @can('dotacion.ver')
                    <x-responsive-nav-link :href="route('admin.dotacion.index')" :active="request()->routeIs('admin.dotacion.*')">Dotación</x-responsive-nav-link>
                @endcan
            </section>
        @else
            @can('dotacion.ver')
                <x-responsive-nav-link :href="route('admin.dotacion.index')" :active="request()->routeIs('admin.dotacion.*')">Dotación</x-responsive-nav-link>
            @endcan
        @endif
        @if ($muestraOrganizacionConsulta)
            <section class="mt-3 border-t border-gray-100 pt-3">
                <h2 class="px-3 pb-1 text-xs font-semibold uppercase tracking-wide text-gray-500">Organización</h2>
                <x-responsive-nav-link :href="route('admin.estructura.index')" :active="request()->routeIs('admin.estructura.index')">Estructura organizacional</x-responsive-nav-link>
                <x-responsive-nav-link :href="route('admin.estructura.organigrama')" :active="request()->routeIs('admin.estructura.organigrama')">Organigrama</x-responsive-nav-link>
            </section>
        @endif
        @if ($muestraAdministracion)
            <section class="mt-3 border-t border-gray-100 pt-3">
                <h2 class="px-3 pb-1 text-xs font-semibold uppercase tracking-wide text-gray-500">Administración</h2>
                @can('admin.usuarios')
                    <x-responsive-nav-link :href="route('admin.usuarios.index')" :active="request()->routeIs('admin.usuarios.*')">Usuarios</x-responsive-nav-link>
                @endcan
                @can('admin.roles_permisos')
                    <x-responsive-nav-link :href="route('admin.roles-permisos.index')" :active="request()->routeIs('admin.roles-permisos.*')">Roles y permisos</x-responsive-nav-link>
                @endcan
                @can('estructura_organizacional.ver')
                    <x-responsive-nav-link :href="route('admin.estructura.index')" :active="request()->routeIs('admin.estructura.*', 'admin.tipos-organizacionales.*')">Estructura organizacional</x-responsive-nav-link>
                @endcan
                @can('responsabilidades.ver')
                    <x-responsive-nav-link :href="route('admin.responsabilidades.index')" :active="request()->routeIs('admin.responsabilidades.*')">Responsables</x-responsive-nav-link>
                @endcan
                @can('accesos_operativos.ver')
                    <x-responsive-nav-link :href="route('admin.accesos.index')" :active="request()->routeIs('admin.accesos.*')">Accesos operativos</x-responsive-nav-link>
                @endcan
                @can('calidades_contractuales.ver')
                    <x-responsive-nav-link :href="route('admin.calidades.index')" :active="request()->routeIs('admin.calidades.*')">Calidades contractuales</x-responsive-nav-link>
                @endcan
            </section>
        @endif
        <section class="mt-3 border-t border-gray-100 pt-3">
            <h2 class="px-3 pb-1 text-xs font-semibold uppercase tracking-wide text-gray-500">Usuario</h2>
            <div class="px-3 py-2 break-words">
                <div class="text-sm font-medium text-gray-800">{{ Auth::user()->name }}</div>
                <div class="text-xs text-gray-500">{{ Auth::user()->getRoleNames()->join(', ') ?: 'Sin rol asignado' }}</div>
            </div>
            <x-responsive-nav-link :href="route('profile.edit')" :active="request()->routeIs('profile.*')">Mi perfil</x-responsive-nav-link>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" class="block w-full px-4 py-2 text-left text-base text-gray-600 hover:bg-gray-50 focus:outline-none focus:bg-gray-100">Cerrar sesión</button>
            </form>
        </section>
    </div>
</nav>

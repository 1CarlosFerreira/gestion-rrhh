<?php

namespace App\Http\Controllers;

use App\Actions\Tramites\ConsultarTramites;
use App\Models\Persona;
use App\Models\Tramite;
use App\Models\UnidadOrganizacional;
use App\Models\User;
use App\Services\Accesos\AccesoOperativoService;
use App\Services\Ausencias\ConsultarBandejasAusencia;
use App\Services\Reemplazos\AlcanceSolicitudReemplazoService;
use App\Services\SolicitudesContrato\ContextoSolicitudContratoService;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Spatie\Permission\Models\Role;

class DashboardController extends Controller
{
    public function __invoke(Request $request, AccesoOperativoService $accesos, AlcanceSolicitudReemplazoService $alcanceReemplazos, ContextoSolicitudContratoService $contexto, ConsultarBandejasAusencia $bandejasAusencia): View
    {
        $user = $request->user();
        $esAdministrador = $user->hasRole('Administrador');
        $panelAusencias = null;
        if ($user->active && ! $esAdministrador) {
            $puedeEditar = $user->hasRole('Solicitante') && $user->can('ausencias.ver') && $user->can('ausencias.editar');
            $puedeAutorizar = $user->can('ausencias.autorizar_jefatura');
            $puedeValidar = $user->hasRole('Gestión de Personas') && $user->can('ausencias.validar_gp');
            if ($puedeEditar || $puedeAutorizar || $puedeValidar) {
                $porCompletar = $puedeEditar ? $bandejasAusencia->ids($user, 'por_completar') : [];
                $correcciones = $porCompletar === [] ? [] : $bandejasAusencia->consulta($porCompletar)
                    ->whereHas('estadoTramite', fn ($query) => $query->where('codigo', 'DEVUELTA_PARA_CORRECCION'))
                    ->pluck('tramites.id')->all();
                $porDecidir = $puedeAutorizar ? $bandejasAusencia->ids($user, 'por_decidir') : [];
                $porValidar = $puedeValidar ? $bandejasAusencia->ids($user, 'por_validar') : [];
                $enTramite = $puedeEditar ? $bandejasAusencia->ids($user, 'en_tramite') : [];
                $panelAusencias = [
                    'atencion' => count(array_unique([...$correcciones, ...$porDecidir, ...$porValidar])),
                    'en_tramite' => count($enTramite),
                    'tareas' => collect([
                        ['nombre' => 'Corregir solicitudes', 'cantidad' => count($correcciones), 'bandeja' => 'por_completar', 'estado' => 'DEVUELTA_PARA_CORRECCION', 'visible' => $puedeEditar],
                        ['nombre' => 'Autorizar ausencias', 'cantidad' => count($porDecidir), 'bandeja' => 'por_decidir', 'estado' => null, 'visible' => $puedeAutorizar],
                        ['nombre' => 'Validar ausencias', 'cantidad' => count($porValidar), 'bandeja' => 'por_validar', 'estado' => null, 'visible' => $puedeValidar],
                    ])->filter(fn ($tarea) => $tarea['visible'])->values(),
                ];
            }
        }
        $panelGestionPersonas = null;
        $misTramites = collect();
        $tramitesRequierenAtencion = collect();
        $resumenMisTramites = ['requieren_atencion' => 0, 'en_tramitacion' => 0, 'abiertos' => 0];
        if ($user->active && $user->can('tramites.ver_unidades')) {
            $unidadesAutorizadas = $alcanceReemplazos->unidadesAutorizadas($user, today())->pluck('id');
            $tramitesAbiertos = Tramite::query()
                ->whereHas('tipoTramite', fn ($query) => $query->whereIn('codigo', ConsultarTramites::TIPOS_GENERICOS))
                ->whereNull('finalized_at');
            $contexto->filtrarVisibles($tramitesAbiertos, $user, today(), $unidadesAutorizadas);
            $requierenAtencion = fn ($query) => $query
                ->whereHas('estadoTramite', fn ($estado) => $estado->whereIn('codigo', ['BORRADOR', 'DEVUELTA_PARA_CORRECCION']))
                ->when(! $user->hasRole('Solicitante') || ! $user->can('reemplazos.crear'), fn ($query) => $query->whereRaw('1 = 0'));
            $resumenMisTramites['abiertos'] = (clone $tramitesAbiertos)->count();
            $resumenMisTramites['requieren_atencion'] = (clone $tramitesAbiertos)->tap($requierenAtencion)->count();
            $resumenMisTramites['en_tramitacion'] = $resumenMisTramites['abiertos'] - $resumenMisTramites['requieren_atencion'];
            $misTramites = (clone $tramitesAbiertos)
                ->with(['tipoTramite', 'estadoTramite', 'unidadOrganizacional', 'creador', 'reemplazo.funcionario'])
                ->latest('updated_at')
                ->limit(5)
                ->get();
            $tramitesRequierenAtencion = (clone $tramitesAbiertos)
                ->tap($requierenAtencion)
                ->with(['tipoTramite', 'estadoTramite', 'unidadOrganizacional', 'creador'])
                ->latest('updated_at')
                ->limit(5)
                ->get();
        }

        if (! $esAdministrador && $user->can('reemplazos.revisar')) {
            $unidadesAccesibles = $accesos->unidadesAccesibles($user, today())->pluck('id');
            $consultaReemplazos = Tramite::query()
                ->whereHas('tipoTramite', fn ($query) => $query->where('codigo', 'REEMPLAZO'));
            if (! $user->can('reemplazos.alcance_global')) {
                $contexto->filtrarVisibles($consultaReemplazos, $user, today(), $unidadesAccesibles);
            }
            $estadosIndicadores = [
                'pendientes' => 'ENVIADA_GESTION_PERSONAS',
                'en_revision' => 'EN_REVISION',
                'para_documento' => 'LISTA_GENERAR_DOCUMENTO',
            ];
            $estadosAtencion = ['ENVIADA_GESTION_PERSONAS', 'EN_REVISION'];
            if ($user->can('reemplazos.generar_documento')) {
                $estadosAtencion[] = 'LISTA_GENERAR_DOCUMENTO';
            }

            $panelGestionPersonas = [
                'reemplazos' => [
                    'indicadores' => collect($estadosIndicadores)->map(fn (string $estado, string $clave): int => $clave === 'para_documento' && ! $user->can('reemplazos.generar_documento')
                        ? 0
                        : (clone $consultaReemplazos)->whereHas('estadoTramite', fn ($query) => $query->where('codigo', $estado))->count()),
                    'requieren_atencion' => (clone $consultaReemplazos)
                        ->whereHas('estadoTramite', fn ($query) => $query->whereIn('codigo', $estadosAtencion))
                        ->with(['estadoTramite', 'unidadOrganizacional', 'reemplazo.funcionario', 'reemplazo.reemplazante'])
                        ->orderBy('submitted_at')
                        ->orderBy('created_at')
                        ->limit(5)
                        ->get(),
                ],
            ];
        }

        if (! $esAdministrador) {
            return view('dashboard', compact('misTramites', 'tramitesRequierenAtencion', 'resumenMisTramites', 'panelGestionPersonas', 'panelAusencias') + ['esAdministrador' => false, 'esGestionPersonas' => $panelGestionPersonas !== null]);
        }

        return view('dashboard', [
            'esAdministrador' => true,
            'esGestionPersonas' => false,
            'panelGestionPersonas' => null,
            'panelAusencias' => null,
            'misTramites' => $misTramites,
            'tramitesRequierenAtencion' => $tramitesRequierenAtencion,
            'resumenMisTramites' => $resumenMisTramites,
            'resumen' => [
                'personas' => ['total' => Persona::query()->count(), 'activas' => Persona::query()->where('active', true)->count()],
                'usuarios' => ['total' => User::query()->count(), 'activos' => User::query()->where('active', true)->count()],
                'unidades' => ['total' => UnidadOrganizacional::query()->count(), 'activas' => UnidadOrganizacional::query()->where('activo', true)->count()],
                'roles' => ['total' => Role::query()->count()],
            ],
            'usuariosActivosSinRoles' => User::query()->where('active', true)->doesntHave('roles')->count(),
        ]);
    }
}

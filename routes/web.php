<?php

use App\Http\Controllers\Admin\CalidadContractualController;
use App\Http\Controllers\Admin\DotacionController;
use App\Http\Controllers\Admin\EstructuraOrganizacionalController;
use App\Http\Controllers\Admin\PersonaController;
use App\Http\Controllers\Admin\RolePermissionController;
use App\Http\Controllers\Admin\TipoUnidadOrganizacionalController;
use App\Http\Controllers\Admin\TramiteController;
use App\Http\Controllers\Admin\TrayectoriaPersonaController;
use App\Http\Controllers\Admin\UnidadResponsableController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Admin\UserUnidadAccesoController;
use App\Http\Controllers\AnulacionTransitoriaController;
use App\Http\Controllers\AusenciaController;
use App\Http\Controllers\AusenciaDocumentoController;
use App\Http\Controllers\CentroTrabajoController;
use App\Http\Controllers\ContratoDocumentoController;
use App\Http\Controllers\ContratoRespaldoController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\GestionPersonasReemplazoController;
use App\Http\Controllers\IncorporacionContratoController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ReemplazoController;
use App\Http\Controllers\ReemplazoDocumentoController;
use App\Http\Controllers\ReemplazoFormalizacionController;
use App\Http\Controllers\RespaldoAdministrativoController;
use App\Http\Controllers\SolicitudRespaldoController;
use App\Http\Controllers\TramiteAdjuntoController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/login');

Route::get('/dashboard', DashboardController::class)->middleware(['auth', 'verified'])->name('dashboard');
Route::get('/trabajo/tareas', [CentroTrabajoController::class, 'tareas'])->middleware(['auth', 'verified'])->name('trabajo.tareas');
Route::get('/trabajo/seguimiento', [CentroTrabajoController::class, 'seguimiento'])->middleware(['auth', 'verified'])->name('trabajo.seguimiento');

Route::middleware('auth')->group(function (): void {
    Route::prefix('contratos-respaldo')->name('contratos-respaldo.')->group(function (): void {
        Route::get('/{contrato}/documentos/previsualizar', [ContratoDocumentoController::class, 'preview'])->name('documentos.preview');
        Route::post('/{contrato}/documentos', [ContratoDocumentoController::class, 'generate'])->name('documentos.generate');
        Route::post('/{contrato}/documentos/seguimiento', [ContratoDocumentoController::class, 'track'])->name('documentos.track');
        Route::post('/{contrato}/documentos/formalizar', [ContratoDocumentoController::class, 'formalize'])->name('documentos.formalizar');
        Route::post('/{contrato}/incorporacion/confirmar', [IncorporacionContratoController::class, 'confirmar'])->name('incorporacion.confirmar');
        Route::post('/{contrato}/incorporacion/retrasar', [IncorporacionContratoController::class, 'retrasar'])->name('incorporacion.retrasar');
        Route::post('/{contrato}/incorporacion/no-presentacion', [IncorporacionContratoController::class, 'noPresentacion'])->name('incorporacion.no-presentacion');
        Route::post('/{contrato}/documentos/firma', [ContratoDocumentoController::class, 'signed'])->name('documentos.signed');
        Route::post('/{contrato}/documentos/devolver', [ContratoDocumentoController::class, 'returnForCorrection'])->name('documentos.return');
        Route::get('/{contrato}/documentos/{documento}', [ContratoDocumentoController::class, 'document'])->name('documentos.view');
        Route::get('/{contrato}/documentos/adjuntos/{adjunto}', [ContratoDocumentoController::class, 'attachment'])->name('documentos.attachment');
        Route::get('/', [ContratoRespaldoController::class, 'index'])->name('index');
        Route::post('/', [ContratoRespaldoController::class, 'store'])->name('store');
        Route::get('/{contrato}', [ContratoRespaldoController::class, 'show'])->name('show');
        Route::put('/{contrato}', [ContratoRespaldoController::class, 'update'])->name('update');
        Route::post('/{contrato}/enviar', [ContratoRespaldoController::class, 'send'])->name('send');
        Route::post('/{contrato}/decision', [ContratoRespaldoController::class, 'decide'])->name('decide');
        Route::post('/{contrato}/cancelar', [ContratoRespaldoController::class, 'cancel'])->name('cancel');
    });
    Route::prefix('solicitudes-respaldo')->name('solicitudes-respaldo.')->group(function (): void {
        Route::get('/', [SolicitudRespaldoController::class, 'index'])->name('index');
        Route::get('/crear', [SolicitudRespaldoController::class, 'create'])->name('create');
        Route::post('/', [SolicitudRespaldoController::class, 'store'])->name('store');
        Route::get('/recibidas', [SolicitudRespaldoController::class, 'received'])->name('recibidas');
        Route::get('/asignacion-directa', [SolicitudRespaldoController::class, 'direct'])->name('direct');
        Route::post('/asignacion-directa', [SolicitudRespaldoController::class, 'storeDirect'])->name('direct.store');
        Route::post('/asignaciones/{asignacion}/liberar', [SolicitudRespaldoController::class, 'release'])->name('release');
        Route::get('/{solicitud}', [SolicitudRespaldoController::class, 'show'])->name('show');
        Route::get('/{solicitud}/editar', [SolicitudRespaldoController::class, 'edit'])->name('edit');
        Route::put('/{solicitud}', [SolicitudRespaldoController::class, 'update'])->name('update');
        Route::post('/{solicitud}/enviar', [SolicitudRespaldoController::class, 'send'])->name('send');
        Route::post('/{solicitud}/decision', [SolicitudRespaldoController::class, 'decide'])->name('decide');
        Route::post('/{solicitud}/cancelar', [SolicitudRespaldoController::class, 'cancel'])->name('cancel');
        Route::post('/{solicitud}/asignaciones', [SolicitudRespaldoController::class, 'assign'])->name('assign');
    });
    Route::prefix('respaldos')->name('respaldos.')->group(function (): void {
        Route::get('/', [RespaldoAdministrativoController::class, 'index'])->name('index');
        Route::get('/crear', [RespaldoAdministrativoController::class, 'create'])->name('create');
        Route::get('/externo/crear', [RespaldoAdministrativoController::class, 'createExternal'])->name('external.create');
        Route::post('/externo', [RespaldoAdministrativoController::class, 'storeExternal'])->name('external.store');
        Route::post('/ausencias/{ausencia}', [RespaldoAdministrativoController::class, 'storeInternal'])->name('internal.store');
        Route::get('/{tramite}', [RespaldoAdministrativoController::class, 'show'])->name('show');
        Route::get('/{tramite}/historial', [RespaldoAdministrativoController::class, 'history'])->name('history');
        Route::post('/{tramite}/decision', [RespaldoAdministrativoController::class, 'decide'])->name('decide');
        Route::post('/{tramite}/correccion-interna', [RespaldoAdministrativoController::class, 'correctInternal'])->name('internal.correct');
        Route::get('/{tramite}/correccion-externa', [RespaldoAdministrativoController::class, 'correctExternalForm'])->name('external.correct.form');
        Route::post('/{tramite}/correccion-externa', [RespaldoAdministrativoController::class, 'correctExternal'])->name('external.correct');
        Route::post('/{tramite}/correccion-decision', [RespaldoAdministrativoController::class, 'decideCorrection'])->name('correction.decide');
        Route::get('/{tramite}/evidencias/{adjunto}', [RespaldoAdministrativoController::class, 'download'])->name('evidence.download');
    });
    Route::get('/ausencias', [AusenciaController::class, 'index'])->name('ausencias.index');
    Route::get('/ausencias/crear', [AusenciaController::class, 'create'])->name('ausencias.create');
    Route::get('/ausencias/{tramite}/resumen', [AusenciaController::class, 'resumen'])->name('ausencias.resumen');
    Route::post('/ausencias', [AusenciaController::class, 'store'])->name('ausencias.store');
    Route::get('/ausencias/funcionarios', [AusenciaController::class, 'funcionarios'])->middleware('throttle:60,1')->name('ausencias.funcionarios');
    Route::get('/ausencias/candidatos', [AusenciaController::class, 'candidatos'])->middleware('throttle:30,1')->name('ausencias.candidatos');
    Route::get('/ausencias/{tramite}/editar', [AusenciaController::class, 'edit'])->name('ausencias.edit');
    Route::put('/ausencias/{tramite}', [AusenciaController::class, 'update'])->name('ausencias.update');
    Route::post('/ausencias/{tramite}/enviar', [AusenciaController::class, 'enviar'])->name('ausencias.enviar');
    Route::get('/ausencias/{tramite}/decision', [AusenciaController::class, 'decision'])->name('ausencias.decision');
    Route::get('/ausencias/{tramite}/documentos/previsualizar', [AusenciaDocumentoController::class, 'preview'])->name('ausencias.documentos.preview');
    Route::post('/ausencias/{tramite}/documentos', [AusenciaDocumentoController::class, 'generate'])->name('ausencias.documentos.generate');
    Route::post('/ausencias/{tramite}/documentos/seguimiento', [AusenciaDocumentoController::class, 'track'])->name('ausencias.documentos.track');
    Route::get('/ausencias/{tramite}/documentos/adjuntos/{adjunto}', [AusenciaDocumentoController::class, 'attachment'])->name('ausencias.documentos.attachment');
    Route::get('/ausencias/{tramite}/documentos/{documento}', [AusenciaDocumentoController::class, 'document'])->name('ausencias.documentos.view');
    Route::get('/ausencias/{tramite}/historial', [AusenciaController::class, 'historial'])->name('ausencias.historial');
    Route::post('/ausencias/{tramite}/decision', [AusenciaController::class, 'decidir'])->name('ausencias.decidir');
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');

    Route::get('/reemplazos/crear', [ReemplazoController::class, 'create'])->name('reemplazos.create');
    Route::post('/reemplazos/{tramite}/anular', [AnulacionTransitoriaController::class, 'annul'])->name('reemplazos.annul');
    Route::post('/reemplazos/{tramite}/solicitar-anulacion', [AnulacionTransitoriaController::class, 'request'])->name('reemplazos.request-annulment');
    Route::post('/reemplazos', [ReemplazoController::class, 'store'])->name('reemplazos.store');
    Route::get('/reemplazos/funcionarios', [ReemplazoController::class, 'funcionarios'])->name('reemplazos.funcionarios');
    Route::get('/reemplazos/personas', [ReemplazoController::class, 'personas'])->middleware('throttle:60,1')->name('reemplazos.personas');
    Route::get('/reemplazos/{tramite}', [ReemplazoController::class, 'show'])->name('reemplazos.show');
    Route::get('/reemplazos/{tramite}/editar', [ReemplazoController::class, 'edit'])->name('reemplazos.edit');
    Route::put('/reemplazos/{tramite}', [ReemplazoController::class, 'update'])->name('reemplazos.update');
    Route::put('/reemplazos/{tramite}/enviar', [ReemplazoController::class, 'send'])->name('reemplazos.send');
    Route::post('/reemplazos/{tramite}/respaldo-transitorio', [ReemplazoController::class, 'registrarRespaldo'])->name('reemplazos.respaldo-transitorio.store');
    Route::post('/reemplazos/{tramite}/documento', [ReemplazoDocumentoController::class, 'store'])->name('reemplazos.documentos.store');
    Route::get('/reemplazos/{tramite}/documentos/{documento}/descargar', [ReemplazoDocumentoController::class, 'download'])->name('reemplazos.documentos.download');
    Route::post('/reemplazos/{tramite}/formalizar', [ReemplazoFormalizacionController::class, 'store'])->name('reemplazos.formalizaciones.store');
    Route::post('/reemplazos/{tramite}/adjuntos', [TramiteAdjuntoController::class, 'store'])->name('reemplazos.adjuntos.store');
    Route::post('/reemplazos/{tramite}/adjuntos/{adjunto}/version', [TramiteAdjuntoController::class, 'version'])->name('reemplazos.adjuntos.version');
    Route::get('/reemplazos/{tramite}/adjuntos/{adjunto}/descargar', [TramiteAdjuntoController::class, 'download'])->name('reemplazos.adjuntos.download');
    Route::get('/reemplazos/{tramite}/adjuntos/{adjunto}/ver', [TramiteAdjuntoController::class, 'view'])->name('reemplazos.adjuntos.view');
    Route::patch('/reemplazos/{tramite}/adjuntos/{adjunto}/anular', [TramiteAdjuntoController::class, 'annul'])->name('reemplazos.adjuntos.annul');

    Route::prefix('gestion-personas/reemplazos')->name('gestion-personas.reemplazos.')->group(function (): void {
        Route::get('/', [GestionPersonasReemplazoController::class, 'index'])->name('index');
        Route::get('/{tramite}', [GestionPersonasReemplazoController::class, 'show'])->name('show');
        Route::post('/{tramite}/iniciar', [GestionPersonasReemplazoController::class, 'start'])->name('start');
        Route::put('/{tramite}/revision', [GestionPersonasReemplazoController::class, 'save'])->name('save');
        Route::post('/{tramite}/devolver', [GestionPersonasReemplazoController::class, 'return'])->name('return');
        Route::put('/{tramite}/aprobar', [GestionPersonasReemplazoController::class, 'approve'])->name('approve');
    });

    Route::middleware('can:admin.usuarios')->prefix('admin')->name('admin.')->group(function (): void {
        Route::get('/usuarios', [UserController::class, 'index'])->name('usuarios.index');
        Route::get('/personas/{persona}/usuario/crear', [UserController::class, 'createForPersona'])->name('usuarios.create-for-persona');
        Route::post('/personas/{persona}/usuario', [UserController::class, 'storeForPersona'])->name('usuarios.store-for-persona');
        Route::get('/usuarios/{user}/perfil-acceso', [UserController::class, 'editAccessProfile'])->name('usuarios.perfil-acceso.edit');
        Route::patch('/usuarios/{user}/email', [UserController::class, 'updateEmail'])->name('usuarios.email.update');
        Route::patch('/usuarios/{user}/password', [UserController::class, 'resetPassword'])->name('usuarios.password.update');
        Route::put('/usuarios/{user}/roles', [UserController::class, 'updateRoles'])->name('usuarios.roles.update');
        Route::patch('/usuarios/{user}/activo', [UserController::class, 'toggleActive'])->name('usuarios.activo');
    });

    Route::middleware('can:admin.roles_permisos')->prefix('admin')->name('admin.roles-permisos.')->group(function (): void {
        Route::get('/roles-permisos', [RolePermissionController::class, 'index'])->name('index');
        Route::get('/roles-permisos/crear', [RolePermissionController::class, 'create'])->name('create');
        Route::post('/roles-permisos', [RolePermissionController::class, 'store'])->name('store');
        Route::get('/roles-permisos/{role}/editar', [RolePermissionController::class, 'edit'])->name('edit');
        Route::put('/roles-permisos/{role}', [RolePermissionController::class, 'update'])->name('update');
    });

    Route::prefix('admin')->name('admin.')->group(function (): void {
        Route::get('/tramites', [TramiteController::class, 'index'])
            ->middleware('can:tramites.ver_todos')
            ->name('tramites.index');

        Route::get('/estructura-organizacional', [EstructuraOrganizacionalController::class, 'index'])->name('estructura.index');
        Route::get('/estructura-organizacional/organigrama', [EstructuraOrganizacionalController::class, 'organigrama'])->name('estructura.organigrama');
        Route::get('/estructura-organizacional/crear', [EstructuraOrganizacionalController::class, 'create'])->name('estructura.create');
        Route::post('/estructura-organizacional', [EstructuraOrganizacionalController::class, 'store'])->name('estructura.store');
        Route::get('/estructura-organizacional/{unidad}/editar', [EstructuraOrganizacionalController::class, 'edit'])->name('estructura.edit');
        Route::put('/estructura-organizacional/{unidad}', [EstructuraOrganizacionalController::class, 'update'])->name('estructura.update');
        Route::patch('/estructura-organizacional/{unidad}/activo', [EstructuraOrganizacionalController::class, 'toggle'])->name('estructura.toggle');

        Route::get('/tipos-organizacionales', [TipoUnidadOrganizacionalController::class, 'index'])->name('tipos-organizacionales.index');
        Route::post('/tipos-organizacionales', [TipoUnidadOrganizacionalController::class, 'store'])->name('tipos-organizacionales.store');
        Route::put('/tipos-organizacionales/{tipo}', [TipoUnidadOrganizacionalController::class, 'update'])->name('tipos-organizacionales.update');

        Route::get('/responsabilidades', [UnidadResponsableController::class, 'index'])->name('responsabilidades.index');
        Route::get('/responsabilidades/crear', [UnidadResponsableController::class, 'create'])->name('responsabilidades.create');
        Route::post('/responsabilidades', [UnidadResponsableController::class, 'store'])->name('responsabilidades.store');
        Route::get('/responsabilidades/{responsabilidad}/editar', [UnidadResponsableController::class, 'edit'])->name('responsabilidades.edit');
        Route::put('/responsabilidades/{responsabilidad}', [UnidadResponsableController::class, 'update'])->name('responsabilidades.update');

        Route::patch('/responsabilidades/{responsabilidad}/cerrar', [UnidadResponsableController::class, 'close'])->name('responsabilidades.close');
        Route::get('/accesos-operativos', [UserUnidadAccesoController::class, 'index'])->name('accesos.index');
        Route::get('/accesos-operativos/crear', [UserUnidadAccesoController::class, 'create'])->name('accesos.create');
        Route::post('/accesos-operativos', [UserUnidadAccesoController::class, 'store'])->name('accesos.store');
        Route::get('/accesos-operativos/{acceso}/editar', [UserUnidadAccesoController::class, 'edit'])->name('accesos.edit');
        Route::put('/accesos-operativos/{acceso}', [UserUnidadAccesoController::class, 'update'])->name('accesos.update');
        Route::patch('/accesos-operativos/{acceso}/cerrar', [UserUnidadAccesoController::class, 'close'])->name('accesos.close');
        Route::get('/calidades-contractuales', [CalidadContractualController::class, 'index'])->name('calidades.index');
        Route::post('/calidades-contractuales', [CalidadContractualController::class, 'store'])->name('calidades.store');
        Route::put('/calidades-contractuales/{calidad}', [CalidadContractualController::class, 'update'])->name('calidades.update');
        Route::patch('/calidades-contractuales/{calidad}/activo', [CalidadContractualController::class, 'toggle'])->name('calidades.toggle');

        Route::middleware('can:dotacion.ver')->group(function (): void {
            Route::get('/dotacion', [DotacionController::class, 'index'])->name('dotacion.index');
            Route::get('/dotacion/personas/{persona}', [DotacionController::class, 'persona'])->name('dotacion.persona');
        });
        Route::middleware('can:dotacion.gestionar')->group(function (): void {
            Route::get('/dotacion/crear', [DotacionController::class, 'create'])->name('dotacion.create');
            Route::post('/dotacion', [DotacionController::class, 'store'])->name('dotacion.store');
            Route::get('/dotacion/{vinculo}/continuar', [DotacionController::class, 'continue'])->name('dotacion.continue');
            Route::get('/dotacion/{vinculo}/editar', [DotacionController::class, 'edit'])->name('dotacion.edit');
            Route::put('/dotacion/{vinculo}', [DotacionController::class, 'update'])->name('dotacion.update');
            Route::patch('/dotacion/{vinculo}/cerrar', [DotacionController::class, 'close'])->name('dotacion.close');
        });

        Route::middleware('can:personas.ver')->group(function (): void {
            Route::get('/personas', [PersonaController::class, 'index'])->name('personas.index');
            Route::middleware('can:personas.gestionar')->group(function (): void {
                Route::get('/personas/crear', [PersonaController::class, 'create'])->name('personas.create');
                Route::post('/personas', [PersonaController::class, 'store'])->name('personas.store');
                Route::get('/personas/{persona}/editar', [PersonaController::class, 'edit'])->name('personas.edit');
                Route::put('/personas/{persona}', [PersonaController::class, 'update'])->name('personas.update');
                Route::patch('/personas/{persona}/activo', [PersonaController::class, 'toggleActive'])->name('personas.activo');
            });
            Route::get('/personas/{persona}', [PersonaController::class, 'show'])->name('personas.show');
            Route::get('/personas/{persona}/trayectoria', TrayectoriaPersonaController::class)->name('personas.trayectoria');
        });
    });
});

require __DIR__.'/auth.php';

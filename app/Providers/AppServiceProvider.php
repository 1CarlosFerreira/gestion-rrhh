<?php

namespace App\Providers;

use App\Actions\Reemplazos\AnularSolicitudTransitoriaAction;
use App\Models\CalidadContractual;
use App\Models\ContratoRespaldo;
use App\Models\PersonaUnidadVinculo;
use App\Models\RespaldoAdministrativo;
use App\Models\SolicitudRespaldo;
use App\Models\Tramite;
use App\Models\UnidadOrganizacional;
use App\Models\UnidadResponsable;
use App\Models\UserUnidadAcceso;
use App\Policies\CalidadContractualPolicy;
use App\Policies\ContratoRespaldoPolicy;
use App\Policies\PersonaUnidadVinculoPolicy;
use App\Policies\RespaldoAdministrativoPolicy;
use App\Policies\SolicitudRespaldoPolicy;
use App\Policies\TramiteAusenciaPolicy;
use App\Policies\TramitePolicy;
use App\Policies\TramiteReemplazoPolicy;
use App\Policies\UnidadOrganizacionalPolicy;
use App\Policies\UnidadResponsablePolicy;
use App\Policies\UserUnidadAccesoPolicy;
use App\Services\Ausencias\AusenciaTransitionGuard;
use App\Services\Reemplazos\ReemplazoTransitionGuard;
use App\Services\Respaldos\ContratoRespaldoTransitionGuard;
use App\Services\Respaldos\OperacionContratoRespaldo;
use App\Services\Respaldos\OperacionSolicitudRespaldo;
use App\Services\Respaldos\OperacionTransicionRespaldo;
use App\Services\Respaldos\RespaldoTransitionGuard;
use App\Services\Respaldos\SolicitudRespaldoTransitionGuard;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(AnularSolicitudTransitoriaAction::class);
        $this->app->scoped(OperacionTransicionRespaldo::class);
        $this->app->scoped(OperacionSolicitudRespaldo::class);
        $this->app->scoped(OperacionContratoRespaldo::class);
        $this->app->tag([ReemplazoTransitionGuard::class, AusenciaTransitionGuard::class, RespaldoTransitionGuard::class, SolicitudRespaldoTransitionGuard::class, ContratoRespaldoTransitionGuard::class], 'tramite.transition.guards');
    }

    public function boot(): void
    {
        Gate::policy(Tramite::class, TramitePolicy::class);
        Gate::policy(RespaldoAdministrativo::class, RespaldoAdministrativoPolicy::class);
        Gate::policy(SolicitudRespaldo::class, SolicitudRespaldoPolicy::class);
        Gate::policy(ContratoRespaldo::class, ContratoRespaldoPolicy::class);
        Gate::define('crear-ausencia', TramiteAusenciaPolicy::class.'@create');
        Gate::define('ver-ausencia', TramiteAusenciaPolicy::class.'@view');
        Gate::define('editar-ausencia', TramiteAusenciaPolicy::class.'@update');
        Gate::define('autorizar-jefatura-ausencia', TramiteAusenciaPolicy::class.'@authorizeChief');
        Gate::define('validar-gp-ausencia', TramiteAusenciaPolicy::class.'@validatePeopleManagement');
        Gate::define('ver-historial-ausencia', TramiteAusenciaPolicy::class.'@viewHistory');
        Gate::define('generar-documento-ausencia', TramiteAusenciaPolicy::class.'@generateDocument');
        Gate::define('ver-documento-ausencia', TramiteAusenciaPolicy::class.'@viewGeneratedDocument');
        Gate::define('ver-resumen-ausencia', TramiteAusenciaPolicy::class.'@viewSummary');
        Gate::define('anular-reemplazo', TramiteReemplazoPolicy::class.'@annul');
        Gate::define('solicitar-anulacion-reemplazo', TramiteReemplazoPolicy::class.'@requestAnnulment');
        Gate::define('crear-reemplazo', TramiteReemplazoPolicy::class.'@create');
        Gate::define('ver-reemplazo', TramiteReemplazoPolicy::class.'@view');
        Gate::define('editar-reemplazo', TramiteReemplazoPolicy::class.'@update');
        Gate::define('revisar-reemplazo', TramiteReemplazoPolicy::class.'@review');
        Gate::define('generar-documento-reemplazo', TramiteReemplazoPolicy::class.'@generateDocument');
        Gate::define('formalizar-reemplazo', TramiteReemplazoPolicy::class.'@formalize');
        Gate::policy(CalidadContractual::class, CalidadContractualPolicy::class);
        Gate::policy(PersonaUnidadVinculo::class, PersonaUnidadVinculoPolicy::class);
        Gate::policy(UnidadOrganizacional::class, UnidadOrganizacionalPolicy::class);
        Gate::policy(UnidadResponsable::class, UnidadResponsablePolicy::class);
        Gate::policy(UserUnidadAcceso::class, UserUnidadAccesoPolicy::class);
    }
}

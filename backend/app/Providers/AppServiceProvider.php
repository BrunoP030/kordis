<?php

namespace App\Providers;

use App\Models\ClinicalRecord;
use App\Models\PacienteAlergia;
use App\Models\Patient;
use App\Observers\AuditoriaObserver;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Log de auditoria dos dados de saúde (ver App\Observers\AuditoriaObserver).
        Patient::observe(AuditoriaObserver::class);
        ClinicalRecord::observe(AuditoriaObserver::class);
        PacienteAlergia::observe(AuditoriaObserver::class);
    }
}

<?php

namespace Modules\DiagnosticoFibro\Providers;

use App\Contracts\Prontuario\ForneceAvaliacaoAssinada;
use Illuminate\Support\ServiceProvider;
use Modules\DiagnosticoFibro\Services\DfibAvaliacaoParaLaudo;
use Modules\DiagnosticoFibro\Services\Crm\CrmDeclaradoManual;
use Modules\DiagnosticoFibro\Services\Crm\VerificaCrm;

class DiagnosticoFibroServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../Config/config.php', 'diagnosticofibro');
        $this->loadTranslationsFrom(__DIR__.'/../Resources/lang', 'diagnosticofibro');
        $this->loadMigrationsFrom(__DIR__.'/../Database/Migrations');
        // UC-DPESL-03: a avaliação não vai na cópia que a pessoa pede; o aviso diz que há prontuário. Só este módulo cita a tabela dele.
        config(['dados_da_pessoa.fora_da_copia' => (array) config('dados_da_pessoa.fora_da_copia', []) + ['dfib_avaliacoes' => ['contact_id', 'prontuário de saúde']]]);
    }

    public function register(): void
    {
        $this->app->register(RouteServiceProvider::class);
        // US-DFIB-005: único driver é a declaração da clínica; a consulta ao CFM está pendente.
        $this->app->bind(VerificaCrm::class, CrmDeclaradoManual::class);
        // US-DFIB-017: avaliação assinada oferecida ao laudo biopsicossocial (contrato do núcleo, sem importar o Fisio).
        $this->app->bind(ForneceAvaliacaoAssinada::class, DfibAvaliacaoParaLaudo::class);
    }
}

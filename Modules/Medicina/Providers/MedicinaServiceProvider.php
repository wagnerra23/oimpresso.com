<?php

namespace Modules\Medicina\Providers;

use Illuminate\Support\ServiceProvider;

class MedicinaServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../Config/config.php', 'medicina');
        $this->loadTranslationsFrom(__DIR__ . '/../Resources/lang', 'medicina');
        // ADR 0461 lote 2: tabelas med_* novas e vazias — sem efeito em empresa sem o pacote.
        $this->loadMigrationsFrom(__DIR__ . '/../Database/Migrations');
        // ADR 0472 (US-LC-018): documento deste módulo assinado pelo serviço único da linha de cuidado.
        $this->callAfterResolving(\Modules\LinhaCuidado\Services\Assinatura\AlvosAssinaveis::class, static fn (\Modules\LinhaCuidado\Services\Assinatura\AlvosAssinaveis $alvos) => $alvos->registrar('medicina-registro', \Modules\Medicina\Services\RegistroAssinavel::class));
        // US-MED-004: laudo, exames, encaminhamento e atestado pelo mesmo serviço de assinatura.
        $this->callAfterResolving(\Modules\LinhaCuidado\Services\Assinatura\AlvosAssinaveis::class, static fn (\Modules\LinhaCuidado\Services\Assinatura\AlvosAssinaveis $alvos) => $alvos->registrar('medicina-documento', \Modules\Medicina\Services\DocumentoAssinavel::class));
        // US-MED-004 · ADR 0461 D7: a seção do médico no laudo conjunto lê o laudo médico por contrato.
        // Só preenche se a seção ainda não tem fonte (a config é do ServicoSocial).
        if (interface_exists(\Modules\ServicoSocial\Contracts\FonteDaSecao::class)) {
            $this->callAfterResolving(\Modules\ServicoSocial\Services\FontesDaSecao::class, static function (): void {
                if (config('servicosocial.secoes.medico') !== null && config('servicosocial.secoes.medico.fonte') === null) {
                    config(['servicosocial.secoes.medico.fonte' => \Modules\Medicina\Services\SecaoMedicaDoLaudo::class]);
                }
            });
        }
    }

    public function register(): void
    {
        $this->app->register(RouteServiceProvider::class);
    }
}

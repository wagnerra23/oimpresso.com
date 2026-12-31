<?php

declare(strict_types=1);

namespace Modules\NfeBrasil\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;
use Modules\NfeBrasil\Jobs\BuscarDfesRecebidosJob;
use Modules\NfeBrasil\Models\NfeCertificado;
use Modules\NfeBrasil\Models\NfeCertificadoDaLoja;

/**
 * US-NFE-051 · Command despacha BuscarDfesRecebidosJob pra cada business com cert ativo.
 *
 * Uso:
 *   php artisan nfebrasil:dist-dfe-puxar              # todos businesses com cert ativo
 *   php artisan nfebrasil:dist-dfe-puxar --business=4 # business específico
 *   php artisan nfebrasil:dist-dfe-puxar --sync       # roda sincronamente (não fila)
 *
 * Schedule: daily 06:15 BRT (após jana:health-check).
 */
class PuxarDfesRecebidosCommand extends Command
{
    protected $signature = 'nfebrasil:dist-dfe-puxar
        {--business= : Business ID específico (omite pra todos)}
        {--sync : Executa sincronamente sem fila}';

    protected $description = 'Puxa lote DistribuicaoDFe SEFAZ pra um ou todos businesses com cert ativo.';

    public function handle(): int
    {
        if (! Schema::hasTable('nfe_certificados')) {
            $this->error('Tabela nfe_certificados ausente — rode migrations.');
            return self::FAILURE;
        }

        $businessId = $this->option('business');
        $sync = (bool) $this->option('sync');

        $businessIds = $businessId
            ? [(int) $businessId]
            : NfeCertificado::where('ativo', true)->pluck('business_id')->all();

        // R-NFE-053: empresa em que só a loja tem certificado também busca, sem a parte da empresa.
        $soLoja = $businessId ? [] : NfeCertificadoDaLoja::where('ativo', true)->distinct()->pluck('business_id')->diff($businessIds)->values()->all();

        if (empty($businessIds) && $soLoja === []) {
            $this->info('Nenhum business com cert ativo.');
            return self::SUCCESS;
        }

        foreach ([...$businessIds, ...$soLoja] as $bid) {
            foreach ([...(in_array($bid, $soLoja, true) ? [] : [null]), ...BuscarDfesRecebidosJob::lojas((int) $bid)] as $loja) {
                $job = new BuscarDfesRecebidosJob($bid, $loja);
                $qual = "  business={$bid}" . ($loja === null ? '' : " loja={$loja}");
                if ($sync) {
                    $job->handle(app(\Modules\NfeBrasil\Services\Manifestacao\DistribuicaoDfeService::class));
                    $this->line("{$qual} processado sync");
                } else {
                    dispatch($job);
                    $this->line("{$qual} dispatched");
                }
            }
        }

        $this->info(sprintf('%d business(es) processados.', count($businessIds)));
        return self::SUCCESS;
    }
}

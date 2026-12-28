<?php

declare(strict_types=1);

namespace Modules\Financeiro\Listeners;

use Modules\Financeiro\Jobs\ReguaCobrancaJob;
use Modules\Financeiro\Services\ReguaCobrancaConfig;
use Modules\PaymentGateway\Events\RetornoCnabAplicado;

/**
 * O retorno do banco foi lido: roda a régua da empresa outra vez, para sair o lembrete que esperava por ele
 * ({@see \Modules\Financeiro\Services\EsperaDoBanco}). O que já saiu hoje não repete: a linha por título, etapa e
 * canal é única.
 *
 * Só com a régua ligada e em horário de falar com cliente. Antes das 9h quem roda é a própria régua do dia.
 */
class RefazerReguaAposRetorno
{
    private const DAS = 9;

    private const ATE = 20;

    private const ESPERA_MINUTOS = 10;

    public function handle(RetornoCnabAplicado $evento): void
    {
        $hora = now()->hour;
        if ($hora < self::DAS || $hora >= self::ATE || ! app(ReguaCobrancaConfig::class)->de($evento->businessId)['ativo']) {
            return;
        }

        // A baixa dos pagamentos deste mesmo arquivo corre em fila: a régua só vem depois dela.
        ReguaCobrancaJob::dispatch($evento->businessId)->delay(now()->addMinutes(self::ESPERA_MINUTOS));
    }
}

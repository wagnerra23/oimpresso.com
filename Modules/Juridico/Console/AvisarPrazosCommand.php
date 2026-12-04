<?php

declare(strict_types=1);

namespace Modules\Juridico\Console;

use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Modules\Juridico\Entities\Prazo;
use Modules\Juridico\Services\AvisoDePrazo;
use Modules\Juridico\Services\JuridicoAcesso;

/**
 * Véspera do prazo (US-JURIDICO-007): avisa pelo WhatsApp o associado dos prazos que vencem amanhã e que o
 * advogado marcou para avisar. Uma empresa por vez, com o `business_id` explícito (Tier 0 · ADR 0093); só empresa
 * com o pacote do Juridico. Quem decide se sai é {@see AvisoDePrazo::avisar()} (pedido do associado,
 * `juridico.avisos.ligado`, contrato do WhatsApp). Idempotente: o mesmo prazo não avisa duas vezes na véspera.
 */
class AvisarPrazosCommand extends Command
{
    protected $signature = 'juridico:avisar-prazos {--business= : só esta empresa} {--data= : hoje (Y-m-d), para conferir}';

    protected $description = 'Avisa o associado pelo WhatsApp na véspera dos prazos marcados para aviso, só com o pedido dele.';

    public function handle(AvisoDePrazo $avisos, JuridicoAcesso $acesso): int
    {
        $hoje = $this->option('data') !== null
            ? CarbonImmutable::createFromFormat('Y-m-d', (string) $this->option('data'), 'America/Sao_Paulo')
            : CarbonImmutable::now('America/Sao_Paulo');
        if ($hoje === false) {
            $this->error('Data inválida: use Y-m-d.');

            return self::FAILURE;
        }
        $amanha = $hoje->addDay()->toDateString();

        $empresas = Prazo::withoutGlobalScopes() // SUPERADMIN: varredura do comando sem sessão; empresa explícita abaixo.
            ->where('avisar_associado', true)->whereNull('cumprido_em')->whereDate('vence_em', $amanha)
            ->when($this->option('business') !== null, fn ($q) => $q->where('business_id', (int) $this->option('business')))
            ->distinct()->pluck('business_id')->map(static fn ($b) => (int) $b)->all();

        foreach ($empresas as $biz) {
            if (! $acesso->pacoteAtivo($biz)) {
                continue;
            }
            $enviados = 0;
            $barrados = 0;
            $prazos = Prazo::withoutGlobalScopes() // SUPERADMIN: só a empresa da vez (explícita).
                ->where('business_id', $biz)->where('avisar_associado', true)->whereNull('cumprido_em')
                ->whereDate('vence_em', $amanha)->orderBy('id')->get();
            foreach ($prazos as $prazo) {
                $avisos->avisar($prazo, 'vespera')['enviado'] ? $enviados++ : $barrados++;
            }
            $this->line("empresa {$biz}: {$enviados} enviado(s), {$barrados} sem envio");
        }

        return self::SUCCESS;
    }
}

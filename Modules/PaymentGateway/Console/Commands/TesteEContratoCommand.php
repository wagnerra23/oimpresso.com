<?php

declare(strict_types=1);

namespace Modules\PaymentGateway\Console\Commands;

use Illuminate\Console\Command;
use Modules\PaymentGateway\Jobs\CancelarCobrancasDaVendaJob;
use Modules\PaymentGateway\Services\CobrancaDoTesteComContrato;

/**
 * SÓ LEITURA. Conta os clientes que têm contrato de mensalidade e cobrança do fim do teste ao mesmo tempo (US-RB-086).
 * Mostra só números de identificação e a situação: nenhum nome, valor ou documento. Não corrige nada.
 */
class TesteEContratoCommand extends Command
{
    protected $signature = 'paymentgateway:teste-e-contrato {--json : saída em JSON}';

    protected $description = 'Conta (sem mudar nada) os clientes com contrato de mensalidade e cobrança do fim do teste';

    public function handle(CobrancaDoTesteComContrato $acerto): int
    {
        $pares = $acerto->pares();
        $doTeste = $pares->where('do_teste', true);
        $abertas = $doTeste->whereIn('status', CancelarCobrancasDaVendaJob::ABERTAS);
        $pagas = $doTeste->where('status', 'paga')->where('sem_destino', false);
        $resumo = [
            'clientes_com_as_duas' => $abertas->merge($pagas)->pluck('empresa')->unique()->count(),
            'em_aberto' => $abertas->count(),
            'pagas' => $pagas->count(),
            'canceladas' => $doTeste->where('status', 'cancelada')->count(),
            'pagas_depois_de_canceladas' => $doTeste->where('sem_destino', true)->count(),
            'compras_na_tela' => $pares->where('do_teste', false)->count(),
        ];
        if ($this->option('json')) {
            $this->line((string) json_encode($resumo + ['lista' => $doTeste->values()->all()], JSON_PRETTY_PRINT));

            return self::SUCCESS;
        }
        $this->table(['Cobrança', 'Empresa', 'Situação', 'Foi para sem destino'],
            $doTeste->map(fn (array $p): array => [$p['cobranca'], $p['empresa'], $p['status'], $p['sem_destino'] ? 'sim' : 'não'])->all());
        foreach ($resumo as $nome => $total) {
            $this->line("{$nome}: {$total}");
        }

        return self::SUCCESS;
    }
}

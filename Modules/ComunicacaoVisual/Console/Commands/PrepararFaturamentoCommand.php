<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Console\Commands;

use Illuminate\Console\Command;
use Modules\ComunicacaoVisual\Services\ProdutosDoFaturamento;

/**
 * comunicacao-visual:preparar-faturamento {business} — deixa a empresa pronta para o faturamento da OS.
 *
 * Garante os dois produtos do core que o `OsViraVenda` procura pelo SKU da config (CV-MATERIAL e
 * CV-SERVICO), sem controle de estoque, com NCM/CFOP vazios e a natureza fiscal pendente para o
 * contador. Idempotente: rodar de novo não duplica nem altera produto que já existe.
 *
 * NÃO liga a flag `comunicacao-visual.faturamento.ligado`, não emite nota e não mexe em valor.
 * Ligar o faturamento segue o checklist do BRIEFING da CV ("Antes de ligar o faturamento").
 *
 * Tier 0 (ADR 0093): a empresa vem do argumento; o comando não lê sessão.
 *
 *   php artisan comunicacao-visual:preparar-faturamento 98
 */
class PrepararFaturamentoCommand extends Command
{
    protected $signature = 'comunicacao-visual:preparar-faturamento
        {business : business_id da gráfica}';

    protected $description = 'Garante os produtos CV-MATERIAL e CV-SERVICO (sem estoque, fiscal pendente do contador) para o faturamento da OS da Comunicação Visual.';

    public function handle(ProdutosDoFaturamento $produtos): int
    {
        $businessId = (int) $this->argument('business');
        if ($businessId <= 0) {
            $this->error('Informe o business_id da gráfica (inteiro maior que zero).');

            return self::FAILURE;
        }

        try {
            $resultado = $produtos->garantir($businessId);
        } catch (\DomainException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->table(
            ['Papel', 'SKU', 'Produto', 'Situação', 'Estoque', 'Natureza fiscal'],
            array_map(fn (array $r) => [
                $r['papel'] === 'servico' ? 'serviço (NFS-e)' : 'material (NF-e)',
                $r['sku'],
                '#'.$r['product_id'],
                $r['criado'] ? 'criado agora' : 'já existia (não alterado)',
                $r['controla_estoque'] ? 'CONTROLA — desligue no cadastro' : 'sem controle',
                $r['natureza'] ?? 'NfeBrasil ausente',
            ], $resultado),
        );

        $comEstoque = array_filter($resultado, fn (array $r) => $r['controla_estoque']);
        if ($comEstoque !== []) {
            $this->error('Produto com controle de estoque: o faturamento recusa. Desligue o controle no cadastro do produto.');

            return self::FAILURE;
        }

        $this->line('Pendente do contador: NCM, CFOP, natureza (mercadoria × serviço) e item da LC 116 dos dois produtos.');

        return self::SUCCESS;
    }
}

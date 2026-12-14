<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Acoes;

use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Services\Motor\Fontes\MargemOrcamentoFonte;
use Modules\Forja\Services\Motor\Fontes\MargemProdutoFonte;

/**
 * Margem · `revisar_preco_produto`: PROPOSTA de preço novo do produto vendido abaixo do custo
 * (MargemProdutoFonte). Rascunho interno; nada sai da empresa.
 *
 * `preparar()` relê o custo e o preço cadastrados HOJE da variação (só se o produto é da empresa) e
 * monta o texto exato:
 * - preço cadastrado abaixo de custo ÷ (1 − margem mínima) → preço sugerido, arredondado para cima
 *   no centavo;
 * - preço cadastrado que já cobre → o prejuízo veio do desconto na venda: o rascunho diz até onde o
 *   desconto pode ir sem vender abaixo do custo.
 * Produto sem custo cadastrado = nada a propor.
 *
 * REGRA MESTRE: a proposta fica em `forja_motor_rascunhos`; o cadastro NÃO é tocado. Quem muda o
 * preço é o usuário, no cadastro do produto (que pode ler a proposta pelo contrato `RascunhosDoGerente`).
 */
final class PropostaDePrecoProdutoAcao extends RascunhoDoGerente
{
    public const ACAO = MargemProdutoFonte::ACAO;

    public function __construct(private readonly MargemProdutoFonte $fonte = new MargemProdutoFonte()) {}

    public function acaoTipo(): string
    {
        return self::ACAO;
    }

    protected function alvoTipo(): string
    {
        return 'variacao';
    }

    protected function ondeAplicar(): string
    {
        return 'Proposta guardada. O preço do produto continua o mesmo até alguém mudar no cadastro.';
    }

    public function preparar(int $businessId, Tarefa $t): array
    {
        $exp = (array) $t->explicacao;
        $variationId = (int) ($exp['variation_id'] ?? 0);
        $v = $this->fonte->precoAtual($businessId, $variationId);
        if ($v === null) {
            return $this->dispensada('O produto não está mais no cadastro desta empresa.');
        }
        if ($v['custo'] <= 0) {
            return $this->dispensada('O produto está sem custo de compra cadastrado: sem o custo não dá para propor preço.');
        }

        $minima = MargemOrcamentoFonte::minima((float) config('projectmgmt.motor.margem_minima', 0.20));
        $proposto = self::precoMinimo($v['custo'], $minima);
        $produto = trim((string) ($exp['produto'] ?? '')) !== '' ? (string) $exp['produto'] : 'produto';
        $vendas = (int) ($exp['vendas'] ?? 0);
        $perda = round((float) ($exp['perda'] ?? $t->rs_em_jogo), 2);
        $menor = round((float) ($exp['menor_preco'] ?? 0), 2);
        $preco = round($v['preco'], 2);
        $custo = round($v['custo'], 2);
        $porDesconto = $preco >= $proposto;

        $linhas = [
            sprintf('Proposta de preço: %s.', $produto),
            sprintf('Custo de compra cadastrado: %s. Preço de venda cadastrado: %s.', self::rs($custo), self::rs($preco)),
            sprintf('Nos últimos 30 dias, %d %s abaixo do custo (menor preço: %s), com %s de prejuízo.', $vendas, $vendas === 1 ? 'venda saiu' : 'vendas saíram', self::rs($menor), self::rs($perda)),
        ];
        if ($porDesconto) {
            $linhas[] = sprintf('O preço cadastrado já cobre o custo com a margem mínima de %s: o prejuízo veio do desconto na venda. Sugestão: não vender abaixo de %s.', self::pct($minima), self::rs($custo));
        } else {
            $linhas[] = sprintf('Preço sugerido: %s, para a margem mínima de %s (%s a mais).', self::rs($proposto), self::pct($minima), self::rs(round($proposto - $preco, 2)));
        }
        $linhas[] = 'Quem muda o preço é você, no cadastro do produto. O motor não altera nada.';

        return $this->pronto(implode("\n", $linhas), [
            'variation_id'   => $variationId,
            'product_id'     => (int) ($exp['product_id'] ?? 0),
            'tipo'           => $porDesconto ? 'desconto' : 'preco',
            'custo'          => $custo,
            'preco_atual'    => $preco,
            'preco_proposto' => $porDesconto ? null : $proposto,
            'preco_piso'     => $custo,
            'margem_minima'  => $minima,
            'perda_30d'      => $perda,
            'vendas'         => $vendas,
        ], $variationId);
    }

    /** custo ÷ (1 − mínima), arredondado para CIMA no centavo (nunca abaixo da margem). */
    public static function precoMinimo(float $custo, float $minima): float
    {
        $minima = MargemOrcamentoFonte::minima($minima);

        return ceil(round($custo / (1 - $minima) * 100, 6)) / 100;
    }
}

<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Acoes;

use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Services\Motor\Fontes\MargemOrcamentoFonte;

/**
 * Margem · `revisar_margem_orcamento`: PROPOSTA de preço novo do orçamento com margem abaixo da
 * mínima (MargemOrcamentoFonte). Rascunho interno; nada sai da empresa.
 *
 * `preparar()` relê o orçamento da própria empresa agora (mesma conta da fonte: receita = subtotal −
 * desconto, custo = Σ custo previsto dos itens) e monta o texto exato: como está, o subtotal que
 * chega à margem mínima e quanto sobe. Orçamento fechado, cancelado, já repreçado ou com item sem
 * custo = nada a propor.
 *
 * REGRA MESTRE: a proposta fica em `forja_motor_rascunhos`; o orçamento NÃO é tocado. Quem muda o
 * preço é o usuário, no orçamento (a tela pode ler a proposta pelo contrato `RascunhosDoGerente`).
 */
final class PropostaDePrecoOrcamentoAcao extends RascunhoDoGerente
{
    public const ACAO = MargemOrcamentoFonte::ACAO;

    public function __construct(private readonly MargemOrcamentoFonte $fonte = new MargemOrcamentoFonte()) {}

    public function acaoTipo(): string
    {
        return self::ACAO;
    }

    protected function alvoTipo(): string
    {
        return 'orcamento';
    }

    protected function ondeAplicar(): string
    {
        return 'Proposta guardada. O preço do orçamento continua o mesmo até alguém mudar no próprio orçamento.';
    }

    public function preparar(int $businessId, Tarefa $t): array
    {
        $exp = (array) $t->explicacao;
        $id = (int) ($exp['orcamento_id'] ?? 0);
        $minima = MargemOrcamentoFonte::minima((float) ($exp['margem_minima'] ?? config('projectmgmt.motor.margem_minima', 0.20)));

        $o = $this->fonte->situacao($businessId, $id, $minima);
        if ($o === null) {
            return $this->dispensada('O orçamento não está mais no sistema.');
        }
        if (! $o['aberto']) {
            return $this->dispensada(sprintf('O orçamento %s não está mais aberto (%s): não há preço a rever.', $o['numero'], $o['status']));
        }
        $conta = $o['conta'];
        if ($conta === null) {
            return $this->dispensada(sprintf('O orçamento %s tem item sem custo agora: sem o custo não dá para propor preço.', $o['numero']));
        }
        if ($conta['margem'] >= $minima || $conta['falta'] <= 0) {
            return $this->dispensada(sprintf('O orçamento %s já está na margem mínima.', $o['numero']));
        }

        $subtotalNovo = round($conta['preco_minimo'] + $o['desconto'], 2);
        $aumento = round($subtotalNovo - $o['subtotal'], 2);
        $percentual = $o['subtotal'] > 0 ? $aumento / $o['subtotal'] : 0.0;
        $cliente = trim((string) ($exp['cliente'] ?? ''));

        $linhas = [
            sprintf('Proposta de preço do orçamento %s%s.', $o['numero'], $cliente !== '' ? ' ('.$cliente.')' : ''),
            $o['desconto'] > 0
                ? sprintf('Hoje: subtotal %s, desconto %s, preço final %s. Custo previsto %s: margem de %s.', self::rs($o['subtotal']), self::rs($o['desconto']), self::rs($conta['receita']), self::rs($conta['custo']), self::pct($conta['margem']))
                : sprintf('Hoje: preço %s. Custo previsto %s: margem de %s.', self::rs($conta['receita']), self::rs($conta['custo']), self::pct($conta['margem'])),
            sprintf('Para a margem mínima de %s: subtotal de %s, %s a mais (+%s).', self::pct($minima), self::rs($subtotalNovo), self::rs($aumento), self::pct($percentual)),
        ];
        if ($o['desconto'] >= $conta['falta']) {
            $linhas[] = sprintf('Outra saída: baixar o desconto para %s.', self::rs(round($o['desconto'] - $conta['falta'], 2)));
        }
        $linhas[] = 'Quem muda o preço é você, no orçamento. O motor não altera nada.';

        return $this->pronto(implode("\n", $linhas), [
            'orcamento_id'      => $id,
            'numero'            => $o['numero'],
            'status'            => $o['status'],
            'subtotal_atual'    => $o['subtotal'],
            'desconto'          => $o['desconto'],
            'receita_atual'     => $conta['receita'],
            'custo'             => $conta['custo'],
            'margem_atual'      => round($conta['margem'], 4),
            'margem_minima'     => $minima,
            'subtotal_proposto' => $subtotalNovo,
            'aumento'           => $aumento,
        ], $id);
    }
}

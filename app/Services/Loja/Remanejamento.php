<?php

declare(strict_types=1);

namespace App\Services\Loja;

/**
 * Peça parada numa loja que falta na outra, e o recolhimento da coleção (chave `remanejamento`). Só sugere: quem
 * grava é a rota de sempre das transferências, como pendente, e nada sai da loja até alguém concluir.
 *
 * REGRA DA SUGESTÃO, por tamanho e cor, olhando os últimos N dias:
 *   precisa = a loja está zerada e vendeu no período → precisa do que vendeu, menos o que já está chegando;
 *   sobra   = o saldo livre da loja menos o que ela mesma vendeu no período;
 *   quem precisa de mais é atendida primeiro, e recebe de quem tem mais sobra. Só peças inteiras.
 */
final class Remanejamento
{
    public const DIAS_PADRAO = 30;

    public function __construct(private readonly SaldosDaRede $saldos) {}

    /**
     * @param  array<int, string>  $lojas  id => nome, só as do usuário
     * @return list<array> uma transferência por par de lojas
     */
    public function sugerir(int $biz, array $lojas, int $dias, ?string $colecao = null): array
    {
        $lojas = array_diff_key($lojas, array_flip(app(\App\Services\Suprimentos\LocalForaDaVenda::class)->locais($biz))); // US-ESTOQUE-020
        $rede = $this->saldos->ler($biz, array_keys($lojas), $dias, $colecao === null ? null : fn ($q) => $q->where('p.colecao', $colecao));
        $pares = [];
        foreach ($rede as $variacao => $peca) {
            $precisa = [];
            $sobra = [];
            foreach ($peca['lojas'] as $loja => $x) {
                $falta = $x['saldo'] <= 0 ? (int) ceil($x['vendeu'] - $x['chegando']) : 0;
                if ($falta > 0) {
                    $precisa[$loja] = $falta;
                }
                if (floor($x['livre'] - max(0.0, $x['vendeu'])) > 0) {
                    $sobra[$loja] = (int) floor($x['livre'] - max(0.0, $x['vendeu']));
                }
            }
            arsort($precisa);
            foreach ($precisa as $destino => $falta) {
                arsort($sobra);
                foreach ($sobra as $origem => $tem) {
                    $qtd = min($falta, $tem);
                    if ($qtd <= 0) {
                        break;
                    }
                    $pares["{$origem}:{$destino}"][] = $this->linha($variacao, $peca, $qtd) + [
                        'saldo_origem' => $peca['lojas'][$origem]['saldo'], 'vendeu_origem' => $peca['lojas'][$origem]['vendeu'],
                        'vendeu_destino' => $peca['lojas'][$destino]['vendeu'],
                    ];
                    $falta -= $qtd;
                    $sobra[$origem] -= $qtd;
                    if ($falta <= 0) {
                        break;
                    }
                }
            }
        }

        return $this->transferencias($pares, $lojas);
    }

    /**
     * Recolher a coleção: o saldo livre de cada loja vai para o destino. O que está reservado ou já em outra
     * transferência fica fora.
     *
     * @param  array<int, string>  $lojas
     * @return list<array>
     */
    public function recolher(int $biz, array $lojas, string $colecao, int $destino): array
    {
        $pares = [];
        // US-ESTOQUE-020: o depósito de defeito pode receber a coleção, mas o que está nele não é recolhido.
        $origens = array_diff_key($lojas, array_flip(app(\App\Services\Suprimentos\LocalForaDaVenda::class)->locais($biz)));
        foreach ($this->saldos->ler($biz, array_keys($origens), self::DIAS_PADRAO, fn ($q) => $q->where('p.colecao', $colecao)) as $variacao => $peca) {
            foreach ($peca['lojas'] as $origem => $x) {
                if ($origem !== $destino && $x['livre'] > 0) {
                    $pares["{$origem}:{$destino}"][] = $this->linha($variacao, $peca, $x['livre']) + ['saldo_origem' => $x['saldo'], 'vendeu_origem' => $x['vendeu'], 'vendeu_destino' => null];
                }
            }
        }

        return $this->transferencias($pares, $lojas);
    }

    public function linha(int $variacao, array $peca, float|int $qtd): array
    {
        return ['variation_id' => $variacao, 'product_id' => $peca['produto'], 'produto' => $peca['nome'], 'grade' => $peca['grade'], 'sku' => $peca['sku'],
            'unit_id' => $peca['unidade'], 'custo' => $peca['custo'], 'quantidade' => $qtd];
    }

    /**
     * Junta as linhas por par de lojas ("origem:destino"), no formato da tela.
     *
     * @return list<array{origem: array{id: int, nome: string}, destino: array{id: int, nome: string}, pecas: float|int, linhas: list<array>}>
     */
    public function transferencias(array $pares, array $lojas): array
    {
        $saida = [];
        foreach ($pares as $par => $linhas) {
            [$origem, $destino] = array_map('intval', explode(':', (string) $par));
            $saida[] = [
                'origem' => ['id' => $origem, 'nome' => $lojas[$origem]], 'destino' => ['id' => $destino, 'nome' => $lojas[$destino]],
                'pecas' => array_sum(array_column($linhas, 'quantidade')), 'linhas' => $linhas,
            ];
        }
        usort($saida, fn ($a, $b) => [$b['pecas'], $a['origem']['nome'], $a['destino']['nome']] <=> [$a['pecas'], $b['origem']['nome'], $b['destino']['nome']]);

        return $saida;
    }
}

<?php

declare(strict_types=1);

namespace App\Services\Loja;

use Illuminate\Support\Facades\DB;

/**
 * Tamanho que acabou ou está acabando, com a reposição já montada (chave `aviso_de_tamanho`, IA-P07). Conta simples, sem IA:
 *
 *   vende por dia = vendido em 30 dias ÷ 30;  dura = saldo livre ÷ vende por dia;
 *   acabou = sem saldo livre;  acabando = dura menos de 7 dias;
 *   pedir  = o vendido em 30 dias − saldo livre − o que já está a caminho ou pedido, para cima.
 *
 * Só entra tamanho que vendeu na loja: tamanho que ninguém compra não é falta. Só lê.
 */
final class AvisoDeTamanho
{
    public const REGRA = 'aviso_de_tamanho';

    public const DIAS = 30;

    public const COBERTURA = 7;

    public function __construct(private readonly SaldosDaRede $saldos, private readonly MinimoEMaximo $minimos) {}

    /**
     * @param  array<int, string>  $lojas
     * @return array{acabou: int, acabando: int, lojas: list<array{loja: array{id: int, nome: string}, pecas: float|int, linhas: list<array>}>}
     */
    public function montar(int $biz, array $lojas): array
    {
        $lojas = array_diff_key($lojas, array_flip(app(\App\Services\Suprimentos\LocalForaDaVenda::class)->locais($biz))); // US-ESTOQUE-020
        $ids = array_keys($lojas);
        $vendeu = DB::table('transaction_sell_lines as l')->join('transactions as t', 't.id', '=', 'l.transaction_id')->where('t.business_id', $biz)->where('t.type', 'sell')
            ->where('t.status', 'final')->whereIn('t.location_id', $ids)->where('t.transaction_date', '>=', now()->subDays(self::DIAS))->whereRaw('l.quantity > l.quantity_returned')->select('l.variation_id');
        $rede = $this->saldos->ler($biz, $ids, self::DIAS, fn ($q) => $q->whereIn('v.id', $vendeu));
        $comprando = $this->minimos->comprando($biz, $ids, array_keys($rede));
        $porLoja = [];
        $conta = ['acabou' => 0, 'acabando' => 0];
        foreach ($rede as $variacao => $peca) {
            foreach ($peca['lojas'] as $loja => $x) {
                if ($x['vendeu'] <= 0) {
                    continue;
                }
                $livre = max(0.0, $x['livre']);
                $dura = $livre / ($x['vendeu'] / self::DIAS);
                if ($dura >= self::COBERTURA) {
                    continue;
                }
                $situacao = $livre <= 0 ? 'acabou' : 'acabando';
                $conta[$situacao]++;
                $aCaminho = round($x['chegando'] + ($comprando["{$loja}:{$variacao}"] ?? 0.0), 4);
                $porLoja[$loja][] = ['variation_id' => $variacao, 'product_id' => $peca['produto'], 'produto' => $peca['nome'], 'grade' => $peca['grade'], 'sku' => $peca['sku'],
                    'situacao' => $situacao, 'saldo' => $livre, 'vendeu' => $x['vendeu'], 'dura' => (int) floor($dura), 'a_caminho' => $aCaminho,
                    'quantidade' => (int) max(0, ceil(round($x['vendeu'] - $livre - $aCaminho, 4)))];
            }
        }
        $saida = [];
        foreach ($porLoja as $loja => $linhas) {
            usort($linhas, fn ($a, $b) => [$a['situacao'] === 'acabou' ? 0 : 1, $b['vendeu'], $a['produto']] <=> [$b['situacao'] === 'acabou' ? 0 : 1, $a['vendeu'], $b['produto']]);
            $saida[] = ['loja' => ['id' => $loja, 'nome' => $lojas[$loja]], 'pecas' => array_sum(array_column($linhas, 'quantidade')), 'linhas' => $linhas];
        }

        return $conta + ['lojas' => $saida];
    }
}

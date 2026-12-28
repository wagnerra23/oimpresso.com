<?php

declare(strict_types=1);

namespace App\Services\Loja;

use Illuminate\Support\Carbon;

/**
 * As contas da tela "Desempenho da coleção" (chave `colecao`), sobre o {@see MovimentoDaColecao}.
 *
 *   giro    = vendido ÷ recebido, em %; sem recebido não há giro (nulo), nunca zero;
 *   margem  = (receita − custo) ÷ receita, em %;
 *   dias    = desde a primeira entrada da peça na loja (compra, estoque inicial ou transferência);
 *   parada  = tem saldo, entrou há mais de N dias e o giro está abaixo de X%, inclusive a que nunca vendeu.
 */
final class DesempenhoDaColecao
{
    public const DIAS_PADRAO = 45;

    public const GIRO_PADRAO = 40;

    public function __construct(private readonly MovimentoDaColecao $movimento) {}

    /**
     * @param  array<int, string>  $lojas  id => nome, só as que o usuário pode ver
     * @param  array{colecao: ?string, dias: int, giro: float}  $filtro
     */
    public function montar(int $biz, array $lojas, array $filtro, bool $verCusto, ?Carbon $hoje = null): array
    {
        $hoje = ($hoje ?? Carbon::now())->copy()->startOfDay();
        $linhas = $this->movimento->linhas($biz, array_keys($lojas), $filtro['colecao']);
        $resumir = fn (array $grupo) => $this->resumo($grupo, $hoje, $verCusto);

        $porLoja = [];
        foreach ($this->agrupar($linhas, fn ($l) => $l['colecao']) as $colecao => $daColecao) {
            $lojasDaColecao = [];
            foreach ($this->agrupar($daColecao, fn ($l) => (string) $l['loja']) as $loja => $grupo) {
                $lojasDaColecao[] = ['loja' => (int) $loja, 'nome' => $lojas[(int) $loja]] + $resumir($grupo);
            }
            usort($lojasDaColecao, fn ($a, $b) => [$b['vendido'], $a['nome']] <=> [$a['vendido'], $b['nome']]);
            $porLoja[] = ['colecao' => (string) $colecao] + $resumir($daColecao) + ['lojas' => $lojasDaColecao];
        }
        usort($porLoja, fn ($a, $b) => [$a['dias'] ?? PHP_INT_MAX, $a['colecao']] <=> [$b['dias'] ?? PHP_INT_MAX, $b['colecao']]);

        $produtos = [];
        foreach ($this->agrupar($linhas, fn ($l) => (string) $l['produto']) as $produto => $grupo) {
            $r = $resumir($grupo);
            $paradas = array_values(array_filter($grupo, fn ($l) => $l['saldo'] > 0));
            $produtos[] = ['produto' => (int) $produto, 'nome' => $grupo[0]['nome'], 'colecao' => $grupo[0]['colecao']] + $r + [
                'encalhado' => $this->encalhado($r, $filtro), 'com_saldo' => $this->comSaldo($paradas),
            ];
        }
        $vendidos = array_values(array_filter($produtos, fn ($p) => $p['vendido'] > 0));
        usort($vendidos, fn ($a, $b) => [$b['vendido'], $b['receita'], $a['produto']] <=> [$a['vendido'], $a['receita'], $b['produto']]);
        $encalhados = array_values(array_filter($produtos, fn ($p) => $p['encalhado']));
        usort($encalhados, fn ($a, $b) => [$b['saldo'], $a['giro'] ?? 0, $a['produto']] <=> [$a['saldo'], $b['giro'] ?? 0, $b['produto']]);

        return [
            'total' => $resumir($linhas),
            'colecoes' => $porLoja,
            'grade' => $this->porGrade($linhas, $resumir),
            'mais_vendidos' => array_slice($vendidos, 0, 10),
            'encalhados' => array_slice($encalhados, 0, 200),
            'encalhados_total' => count($encalhados),
        ];
    }

    /** A mesma soma aberta por tamanho e cor, só por tamanho e só por cor. */
    private function porGrade(array $linhas, callable $resumir): array
    {
        $saida = [];
        $leituras = [
            'tamanho_cor' => fn ($t, $c) => implode(' / ', array_filter([$t, $c], fn ($x) => $x !== '')),
            'tamanho' => fn ($t, $c) => $t,
            'cor' => fn ($t, $c) => $c,
        ];
        foreach ($leituras as $leitura => $rotulo) {
            $grupos = [];
            foreach ($linhas as $l) {
                [$tamanho, $cor] = TamanhoECor::separar($l['grade']);
                $grupos[mb_strtolower($rotulo($tamanho, $cor))][] = $l + ['tamanho' => $tamanho, 'cor' => $cor, 'rotulo' => $rotulo($tamanho, $cor)];
            }
            $lista = array_map(fn ($g) => ['rotulo' => $g[0]['rotulo'] === '' ? 'Sem tamanho e cor' : $g[0]['rotulo'],
                'ordem' => TamanhoECor::ordem($g[0]['tamanho']).'|'.$g[0]['cor']] + $resumir($g), array_values($grupos));
            usort($lista, fn ($a, $b) => $leitura === 'cor' ? strcmp($a['rotulo'], $b['rotulo']) : strcmp($a['ordem'], $b['ordem']));
            $saida[$leitura] = array_map(fn ($x) => array_diff_key($x, ['ordem' => 1]), $lista);
        }

        return $saida;
    }

    /** @param  list<array>  $grupo */
    private function resumo(array $grupo, Carbon $hoje, bool $verCusto): array
    {
        $soma = fn (string $c) => array_sum(array_column($grupo, $c));
        $recebido = round($soma('recebido'), 4);
        $vendido = round($soma('vendido'), 4);
        $receita = round($soma('receita'), 2);
        $custo = round($soma('custo'), 2);
        $primeira = array_filter(array_column($grupo, 'primeira'));

        return [
            'recebido' => $recebido, 'vendido' => $vendido, 'saldo' => round($soma('saldo'), 4),
            'giro' => $recebido > 0 ? round($vendido / $recebido * 100, 1) : null,
            'receita' => $receita,
            // Sem permissão de ver custo, nem o custo nem a margem saem do servidor.
            'custo' => $verCusto ? $custo : null,
            'margem' => $verCusto && $receita > 0 ? round(($receita - $custo) / $receita * 100, 1) : null,
            'dias' => $primeira === [] ? null : (int) Carbon::parse(min($primeira))->diffInDays($hoje, true),
        ];
    }

    private function encalhado(array $r, array $filtro): bool
    {
        return $r['saldo'] > 0 && $r['dias'] !== null && $r['dias'] > $filtro['dias'] && ($r['giro'] ?? 0.0) < $filtro['giro'];
    }

    /** "M/Preto 4, G/Preto 2": o que ficou parado, somando as lojas. */
    private function comSaldo(array $linhas): string
    {
        $por = [];
        foreach ($linhas as $l) {
            $por[$l['grade']] = ($por[$l['grade']] ?? 0) + $l['saldo'];
        }
        arsort($por);
        $partes = [];
        foreach ($por as $grade => $saldo) {
            $partes[] = trim($grade.' '.rtrim(rtrim(number_format($saldo, 2, ',', ''), '0'), ','));
        }

        return implode(', ', array_slice($partes, 0, 8)).(count($partes) > 8 ? '…' : '');
    }

    /** @return array<string, list<array>> */
    private function agrupar(array $linhas, callable $chave): array
    {
        $grupos = [];
        foreach ($linhas as $l) {
            $grupos[$chave($l)][] = $l;
        }

        return $grupos;
    }
}

<?php

declare(strict_types=1);

namespace App\Services\Loja;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * O que a conversa da Jana consulta sobre as peças (caso IA-P05, UC-VLOJ-577 e 578): vendido e saldo por peça, tamanho,
 * cor, coleção ou categoria. A conta é a mesma da tela Mais vendidas ({@see VendasDasPecas}). Só lê.
 * Tier 0: empresa e lojas sempre recebidas de quem conferiu a pessoa.
 */
final class PerguntasDeVenda
{
    public const AGRUPAR = ['peca', 'tamanho', 'peca_e_tamanho', 'cor', 'colecao', 'categoria'];

    public const PERIODOS = ['hoje', 'ontem', 'fim_de_semana', 'esta_semana', 'ultimos_7_dias', 'este_mes', 'mes_passado', 'ultimos_30_dias'];

    public function __construct(private readonly VendasDasPecas $vendas) {}

    /** @return array{0: Carbon, 1: Carbon} */
    public static function periodo(string $nome, ?string $de = null, ?string $ate = null): array
    {
        $hoje = Carbon::today();
        if ($de !== null && $ate !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', $de) === 1 && preg_match('/^\d{4}-\d{2}-\d{2}$/', $ate) === 1 && $de <= $ate) {
            return [Carbon::parse($de), Carbon::parse($ate)];
        }
        // Sábado e domingo mais recentes que já começaram.
        $sabado = $hoje->copy()->subDays(($hoje->dayOfWeek + 1) % 7);

        return match ($nome) {
            'hoje' => [$hoje, $hoje->copy()],
            'ontem' => [$hoje->copy()->subDay(), $hoje->copy()->subDay()],
            'fim_de_semana' => [$sabado, $sabado->copy()->addDay()->min($hoje)],
            'esta_semana' => [$hoje->copy()->startOfWeek(CarbonInterface::MONDAY), $hoje],
            'este_mes' => [$hoje->copy()->startOfMonth(), $hoje],
            'mes_passado' => [$hoje->copy()->subMonthNoOverflow()->startOfMonth(), $hoje->copy()->subMonthNoOverflow()->endOfMonth()->startOfDay()],
            'ultimos_30_dias' => [$hoje->copy()->subDays(29), $hoje],
            default => [$hoje->copy()->subDays(6), $hoje],
        };
    }

    /**
     * @param  list<int>  $lojas
     * @param  array{peca?: ?string, tamanho?: ?string, colecao?: ?string}  $filtros
     * @return array{linhas: list<array{nome: string, vendidas: float, valor: float, saldo: float}>, total: array{vendidas: float, valor: float, saldo: float}, outras: int}
     */
    public function responder(int $biz, array $lojas, CarbonInterface $de, CarbonInterface $ate, string $por, array $filtros, int $limite = 10): array
    {
        $filtro = function ($q) use ($filtros) {
            foreach (['peca' => 'p.name', 'colecao' => 'p.colecao'] as $campo => $coluna) {
                if (($t = trim((string) ($filtros[$campo] ?? ''))) !== '') {
                    $q->where($coluna, 'like', '%'.addcslashes($t, '%_\\').'%');
                }
            }
        };
        $vendeu = $this->vendas->porPeca($biz, $lojas, $de, $ate, $filtro);
        $fichas = DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')->leftJoin('categories as c', 'c.id', '=', 'p.category_id')->where('p.business_id', $biz)->whereNull('v.deleted_at')
            ->leftJoinSub(DB::table('variation_location_details')->whereIn('location_id', $lojas)->groupBy('variation_id')->selectRaw('variation_id, SUM(qty_available) as saldo'), 's', 's.variation_id', '=', 'v.id')
            ->where($filtro)->where(fn ($q) => $q->whereIn('v.id', array_keys($vendeu) ?: [0])->orWhere('s.saldo', '>', 0))
            ->get(['v.id', 'v.name as grade', 'p.name', 'p.colecao', 'c.name as categoria', 's.saldo']);
        $quer = mb_strtoupper(trim((string) ($filtros['tamanho'] ?? '')));
        $grupos = [];
        $total = ['vendidas' => 0.0, 'valor' => 0.0, 'saldo' => 0.0];
        foreach ($fichas as $f) {
            [$tamanho, $cor] = TamanhoECor::separar((string) $f->grade);
            if ($quer !== '' && mb_strtoupper($tamanho) !== $quer) {
                continue;
            }
            $nome = match ($por) {
                'tamanho' => $tamanho ?: 'Sem tamanho', 'cor' => $cor ?: 'Sem cor', 'colecao' => (string) ($f->colecao ?: 'Sem coleção'), 'categoria' => (string) ($f->categoria ?: 'Sem categoria'),
                'peca_e_tamanho' => trim($f->name.' '.($f->grade === 'DUMMY' ? '' : $f->grade)), default => (string) $f->name,
            };
            $x = ['vendidas' => $vendeu[(int) $f->id]['pecas'] ?? 0.0, 'valor' => $vendeu[(int) $f->id]['valor'] ?? 0.0, 'saldo' => max(0.0, (float) $f->saldo)];
            $g = $grupos[mb_strtoupper($nome)] ?? ['nome' => $nome, 'vendidas' => 0.0, 'valor' => 0.0, 'saldo' => 0.0];
            foreach ($x as $k => $n) {
                $g[$k] = round($g[$k] + $n, 4);
                $total[$k] = round($total[$k] + $n, 4);
            }
            $grupos[mb_strtoupper($nome)] = $g;
        }
        $linhas = array_values($grupos);
        usort($linhas, fn ($a, $b) => [$b['vendidas'], $b['valor'], $a['nome']] <=> [$a['vendidas'], $a['valor'], $b['nome']]);

        return ['linhas' => array_slice($linhas, 0, $limite), 'total' => $total, 'outras' => max(0, count($linhas) - $limite)];
    }
}

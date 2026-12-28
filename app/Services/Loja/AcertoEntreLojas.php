<?php

declare(strict_types=1);

namespace App\Services\Loja;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Quanto uma loja deve à outra, e o fechamento do período (caso M08, chave `acerto_entre_lojas`, UC-VLOJ-670 a 679).
 *
 * Só registro gerencial: não lança dinheiro, título nem conta. As operações vêm de {@see OperacoesEntreLojas}.
 *
 * Em aberto = tudo o que existe hoje, menos o que já foi acertado. Por isso o acertado não se refaz: a operação que chega depois, a que
 * mudou e a que foi apagada entram no próximo acerto, só pela diferença. Desfaz-se só o último, e as operações dele voltam a ficar abertas.
 *
 * A conta é sempre por loja. A tela junta por CNPJ, porque entre lojas do mesmo CNPJ ninguém deve a ninguém no papel.
 *
 * Conferência: o que as lojas têm a receber menos o que têm a pagar soma zero.
 *
 * Tier 0: a empresa é sempre explícita.
 */
final class AcertoEntreLojas
{
    public const CHAVE = 'acerto_entre_lojas';

    public function __construct(private readonly OperacoesEntreLojas $operacoes, private readonly CnpjDaLoja $cnpjs) {}

    /**
     * @param  list<int>|null  $minhas  só as operações que envolvem estas lojas; nulo = todas
     * @return array<string, mixed>
     */
    public function tela(int $biz, ?string $de, ?string $ate, ?int $ver, bool $mesmoCnpj, ?array $minhas): array
    {
        $acertos = $this->acertos($biz);
        $fechado = $ver === null ? null : (array_column($acertos, null, 'id')[$ver] ?? abort(404));
        [$de, $ate] = $fechado !== null ? [$fechado['de'], $fechado['ate']] : [$this->inicio($biz, $de), $ate ?? Carbon::today()->toDateString()];
        $linhas = $fechado !== null ? $this->doAcerto($biz, (int) $ver) : $this->emAberto($biz, $de, $ate);
        $visiveis = $minhas === null ? $linhas : array_values(array_filter($linhas, fn (array $l) => array_intersect([$l['deve'], $l['recebe']], $minhas) !== []));

        return ['filtros' => ['de' => $de, 'ate' => $ate, 'ver' => $ver, 'mesmo_cnpj' => $mesmoCnpj], 'inicioFixo' => $acertos !== [] || $fechado !== null, 'hoje' => Carbon::today()->toDateString(),
            'aberto' => $fechado === null, 'acertos' => $acertos, 'resumo' => $this->resumir($biz, $visiveis, $mesmoCnpj),
            // O que o botão fecha é a rede inteira, com as lojas do mesmo CNPJ junto: a pessoa vê o tamanho antes.
            'fechar' => $fechado === null && $minhas === null ? ['operacoes' => count($linhas), 'movimentado' => array_sum(array_map(fn (array $l) => abs($l['valor']), $linhas)) / 100] : null];
    }

    /** Fecha o período. `$operacoes` e `$movimentado` são o que a pessoa viu: se mudou, recusa. */
    public function acertar(int $biz, ?string $de, string $ate, int $operacoes, float $movimentado, int $userId): int
    {
        return DB::transaction(function () use ($biz, $de, $ate, $operacoes, $movimentado, $userId) {
            DB::table('business')->where('id', $biz)->lockForUpdate()->value('id'); // um acerto por vez na empresa
            $ultimo = $this->ultimo($biz);
            if ($ultimo !== null && $ate <= $ultimo->ate) {
                throw new LojaException('Já acertado até '.Carbon::parse($ultimo->ate)->format('d/m/Y').'. O que chegou depois entra no próximo: escolha uma data maior.');
            }
            $de = $this->inicio($biz, $de);
            if ($ate < $de) {
                throw new LojaException('A data final é antes do começo do período.');
            }
            $linhas = $this->emAberto($biz, $de, $ate);
            if ($linhas === []) {
                throw new LojaException('Nada a acertar neste período.');
            }
            if (count($linhas) !== $operacoes || array_sum(array_map(fn (array $l) => abs($l['valor']), $linhas)) !== (int) round($movimentado * 100)) {
                throw new LojaException('Os números mudaram enquanto a tela estava aberta. Recarregue, confira e acerte de novo.');
            }
            $id = (int) DB::table('loja_acertos_entre_lojas')->insertGetId(['business_id' => $biz, 'de' => $ultimo === null ? $de : Carbon::parse($ultimo->ate)->addDay()->toDateString(), 'ate' => $ate,
                'created_by' => $userId, 'created_at' => now(), 'updated_at' => now()]);
            foreach (array_chunk($linhas, 500) as $parte) {
                DB::table('loja_acerto_entre_lojas_itens')->insert(array_map(fn (array $l) => ['business_id' => $biz, 'acerto_id' => $id, 'chave' => $l['chave'], 'tipo' => $l['tipo'], 'dia' => $l['dia'],
                    'deve' => $l['deve'], 'recebe' => $l['recebe'], 'valor' => $l['valor'] / 100, 'documento' => $l['documento'], 'created_at' => now(), 'updated_at' => now()], $parte));
            }

            return $id;
        });
    }

    /** Só o último se desfaz: o seguinte já conta com este fechado. */
    public function desfazer(int $biz, int $id, int $userId): void
    {
        DB::transaction(function () use ($biz, $id, $userId) {
            DB::table('business')->where('id', $biz)->lockForUpdate()->value('id');
            $a = DB::table('loja_acertos_entre_lojas')->where('business_id', $biz)->where('id', $id)->first();
            abort_if($a === null, 404);
            if ($a->desfeito_em !== null) {
                throw new LojaException('Este acerto já foi desfeito.');
            }
            if ((int) $this->ultimo($biz)?->id !== $id) {
                throw new LojaException('Há outro acerto depois deste. Desfaça primeiro o mais novo.');
            }
            DB::table('loja_acertos_entre_lojas')->where('id', $id)->update(['desfeito_em' => now(), 'desfeito_por' => $userId, 'updated_at' => now()]);
        });
    }

    /**
     * O que existe até `$ate` e ainda não foi acertado, em centavos.
     *
     * @return list<array{chave: string, tipo: string, dia: string, deve: int, recebe: int, valor: int, documento: string, depois: bool}>
     */
    private function emAberto(int $biz, string $de, string $ate): array
    {
        $vivas = $this->operacoes->desde($biz, $de);
        $ultimo = $this->ultimo($biz)?->ate;
        $acertado = DB::table('loja_acerto_entre_lojas_itens as i')->join('loja_acertos_entre_lojas as a', 'a.id', '=', 'i.acerto_id')->where('i.business_id', $biz)->where('a.business_id', $biz)
            ->whereNull('a.desfeito_em')->groupBy('i.chave', 'i.tipo', 'i.deve', 'i.recebe')
            ->selectRaw('i.chave, i.tipo, i.deve, i.recebe, MIN(i.dia) as dia, MIN(i.documento) as documento, SUM(i.valor) as valor')->get()->keyBy('chave');
        $saida = [];
        foreach ($vivas as $chave => $o) {
            $falta = $o['valor'] - (int) round((float) ($acertado[$chave]->valor ?? 0) * 100);
            if ($falta !== 0 && $o['dia'] <= $ate) {
                $saida[] = ['valor' => $falta] + $o + ['depois' => $ultimo !== null && $o['dia'] <= $ultimo];
            }
        }
        // O que foi acertado e não existe mais (venda ou devolução apagada) volta com o sinal trocado.
        foreach ($acertado as $chave => $a) {
            $valor = (int) round((float) $a->valor * 100);
            if (! isset($vivas[$chave]) && $valor !== 0) {
                $saida[] = ['valor' => -$valor, 'chave' => (string) $chave, 'tipo' => (string) $a->tipo, 'dia' => (string) $a->dia, 'deve' => (int) $a->deve, 'recebe' => (int) $a->recebe,
                    'documento' => mb_substr('Desfeito: '.$a->documento, 0, 120), 'depois' => true];
            }
        }
        usort($saida, fn (array $a, array $b) => [$a['dia'], $a['chave']] <=> [$b['dia'], $b['chave']]);

        return $saida;
    }

    /** @return list<array<string, mixed>> */
    private function doAcerto(int $biz, int $id): array
    {
        return DB::table('loja_acerto_entre_lojas_itens')->where('business_id', $biz)->where('acerto_id', $id)->orderBy('dia')->orderBy('id')->get()
            ->map(fn (object $i) => ['chave' => (string) $i->chave, 'tipo' => (string) $i->tipo, 'dia' => (string) $i->dia, 'deve' => (int) $i->deve, 'recebe' => (int) $i->recebe,
                'valor' => (int) round((float) $i->valor * 100), 'documento' => (string) $i->documento, 'depois' => false])->values()->all();
    }

    /**
     * Junta por CNPJ (ou por loja, se pedirem), um saldo por par, e confere que a soma de todos dá zero.
     *
     * @param  list<array<string, mixed>>  $linhas
     * @return array<string, mixed>
     */
    private function resumir(int $biz, array $linhas, bool $porLoja): array
    {
        $lojas = $this->cnpjs->todas($biz);
        $donos = [];
        $de = [];
        foreach ($lojas as $id => $l) {
            $k = $porLoja ? "loja-{$id}" : 'cnpj-'.($l['cnpj'] ?? 'nenhum');
            $de[$id] = $k;
            $donos[$k]['nomes'][] = $l['nome'];
            $donos[$k]['cnpj'] = $l['cnpj'];
        }
        $pares = [];
        $saldos = [];
        $escondidas = 0;
        foreach ($linhas as $l) {
            [$a, $b] = [$de[$l['deve']] ?? "loja-{$l['deve']}", $de[$l['recebe']] ?? "loja-{$l['recebe']}"];
            if ($a === $b) {
                $escondidas++;

                continue;
            }
            $saldos[$a] = ($saldos[$a] ?? 0) - $l['valor'];
            $saldos[$b] = ($saldos[$b] ?? 0) + $l['valor'];
            // O par é um só, nos dois sentidos: o que B deve à A abate o que A deve à B.
            [$x, $y, $sinal] = strcmp($a, $b) < 0 ? [$a, $b, 1] : [$b, $a, -1];
            $pares["{$x}|{$y}"]['valor'] = ($pares["{$x}|{$y}"]['valor'] ?? 0) + $sinal * $l['valor'];
            $pares["{$x}|{$y}"]['linhas'][] = ['tipo' => $l['tipo'], 'dia' => $l['dia'], 'documento' => $l['documento'], 'deve' => $lojas[$l['deve']]['nome'] ?? 'Loja excluída',
                'recebe' => $lojas[$l['recebe']]['nome'] ?? 'Loja excluída', 'valor' => $l['valor'] / 100, 'depois' => $l['depois']];
        }
        if (array_sum($saldos) !== 0) {
            throw new LogicException('Acerto entre lojas: a soma dos saldos não deu zero.');
        }
        $nome = function (string $k) use ($donos): string {
            $n = $donos[$k]['nomes'] ?? ['Loja excluída'];

            return count($n) <= 2 ? implode(' e ', $n) : $n[0].' e mais '.(count($n) - 1);
        };
        $lista = [];
        foreach ($pares as $k => $p) {
            [$x, $y] = explode('|', $k);
            [$deve, $recebe] = $p['valor'] >= 0 ? [$x, $y] : [$y, $x];
            $lista[] = ['id' => $k, 'deve' => $nome($deve), 'recebe' => $nome($recebe), 'valor' => abs($p['valor']) / 100, 'linhas' => $p['linhas']];
        }
        usort($lista, fn (array $a, array $b) => $b['valor'] <=> $a['valor']);
        $porDono = array_map(fn (string $k, int $v) => ['nome' => $nome($k), 'cnpj' => CnpjDaLoja::escrito($donos[$k]['cnpj'] ?? null), 'saldo' => $v / 100], array_keys($saldos), $saldos);
        usort($porDono, fn (array $a, array $b) => $b['saldo'] <=> $a['saldo']);

        return ['pares' => $lista, 'lojas' => $porDono, 'soma' => array_sum($saldos) / 100, 'escondidas' => $escondidas, 'umCnpjSo' => count(array_unique(array_column($lojas, 'cnpj'))) <= 1,
            'semCnpj' => array_filter(array_column($lojas, 'cnpj')) === [], 'tipos' => OperacoesEntreLojas::TIPOS];
    }

    /** O começo da conta: o do primeiro acerto valendo; antes dele, o que a pessoa escolher (o mês corrente, se nada). */
    private function inicio(int $biz, ?string $de): string
    {
        $primeiro = DB::table('loja_acertos_entre_lojas')->where('business_id', $biz)->whereNull('desfeito_em')->min('de');

        return $primeiro === null ? ($de ?? Carbon::today()->startOfMonth()->toDateString()) : substr((string) $primeiro, 0, 10);
    }

    private function ultimo(int $biz): ?object
    {
        return DB::table('loja_acertos_entre_lojas')->where('business_id', $biz)->whereNull('desfeito_em')->orderByDesc('ate')->orderByDesc('id')->first();
    }

    /** @return list<array{id: int, de: string, ate: string, quem: ?string, quando: string, operacoes: int, desfaz: bool}> os que valem, o mais novo primeiro */
    private function acertos(int $biz): array
    {
        return DB::table('loja_acertos_entre_lojas as a')->leftJoin('users as u', 'u.id', '=', 'a.created_by')->where('a.business_id', $biz)->whereNull('a.desfeito_em')->orderByDesc('a.ate')->orderByDesc('a.id')->limit(60)
            ->get(['a.id', 'a.de', 'a.ate', 'a.created_at', 'u.first_name', DB::raw('(SELECT COUNT(*) FROM loja_acerto_entre_lojas_itens i WHERE i.acerto_id = a.id) as n')])->values()
            ->map(fn (object $a, int $i) => ['id' => (int) $a->id, 'de' => (string) $a->de, 'ate' => (string) $a->ate, 'quem' => $a->first_name, 'quando' => substr((string) $a->created_at, 0, 10),
                'operacoes' => (int) $a->n, 'desfaz' => $i === 0])->all();
    }
}

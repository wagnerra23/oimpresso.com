<?php

declare(strict_types=1);

namespace App\Services\Loja;

use App\Contracts\Fiscal\RascunhosDeNota;
use Illuminate\Support\Facades\DB;

/**
 * Transferência entre lojas de CNPJ diferente, com nota (caso M09, chave `transferencia_com_nota`, UC-VLOJ-660 a 667).
 *
 *  - mesmo CNPJ: não há nota nem linha aqui;
 *  - mesma raiz, CNPJ diferente: nota de transferência (5.152/6.152) em rascunho, pelo custo, uma por envio;
 *  - raiz diferente: são empresas diferentes. Não é transferência; a tela explica e nada é preparado.
 *
 * O rascunho nasce quando a mercadoria sai (em trânsito ou concluída) e acompanha a edição até ser transmitido. Quem recebe confere com
 * ele: a diferença fica anotada, e a nota não muda sozinha.
 *
 * Lê o que está gravado: chamar duas vezes dá no mesmo. Tier 0: empresa sempre explícita.
 */
final class NotaDaTransferencia
{
    public const CHAVE = 'transferencia_com_nota';

    private const ORIGEM = 'transferencia';

    public function __construct(private readonly RegrasDaLoja $regras, private readonly NotasDaLoja $notas, private readonly CnpjDaLoja $cnpjs,
        private readonly RascunhosDeNota $rascunhos) {}

    public function ligada(int $biz): bool
    {
        return $this->regras->ligada($biz, self::CHAVE);
    }

    /** Deixa o rascunho como a transferência está agora. */
    public function acompanhar(int $biz, int $id, ?int $userId): void
    {
        if (! $this->ligada($biz)) {
            return;
        }
        $t = $this->consulta($biz)->where('s.id', $id)->first();
        if ($t === null || $this->ehFalta($biz, $id)) {
            $this->notas->descartar($biz, self::ORIGEM, $id);

            return;
        }
        $lojas = $this->cnpjs->todas($biz);
        [$de, $para] = [$lojas[(int) $t->origem]['cnpj'] ?? null, $lojas[(int) $t->destino]['cnpj'] ?? null];
        if (! in_array($t->situacao, ['in_transit', 'final'], true) || ($de === $para && $de !== null)) {
            $this->notas->descartar($biz, self::ORIGEM, $id);

            return;
        }
        if (! CnpjDaLoja::mesmoTitular($de, $para)) {
            if ($de !== null && $para !== null) {
                $this->notas->fora($biz, self::ORIGEM, $id, 'As lojas são de empresas diferentes ('.CnpjDaLoja::escrito($de).' e '.CnpjDaLoja::escrito($para)
                    .'): entre elas não existe transferência. É venda, ou outra operação que o contador indicar, com nota própria.');
            } // sem CNPJ no cadastro das duas: nada a dizer ainda, a lista mostra a falta

            return;
        }
        // A nota diz o que saiu: na contagem as linhas mudam (a falta vai para outro documento), e a nota não.
        $chegou = $t->entrada === 'received';
        $pecas = $chegou && $this->jaPreparada($biz, $id) ? $this->rascunhos->itens($biz, self::ORIGEM, $id) : $this->pecas($id);
        $this->notas->preparar($biz, ['origem' => self::ORIGEM, 'origem_id' => $id, 'tipo' => RascunhosDeNota::TRANSFERENCIA, 'titulo' => "Transferência {$t->ref_no}", 'location_id' => (int) $t->origem,
            'destino_location_id' => (int) $t->destino, 'user_id' => $userId, 'itens' => $pecas]);
        if ($chegou) {
            $this->conferir($biz, $id, $this->porVariacao($this->pecas($id)), $userId, false);
        }
    }

    /** Com a nota transmitida, a transferência não muda de peça nem some. */
    public function trava(int $biz, int $id): ?string
    {
        return $this->ligada($biz) ? $this->notas->trava($biz, self::ORIGEM, $id, 'desta transferência') : null;
    }

    /**
     * O que a nota diz, para quem vai contar. Só das que têm nota.
     *
     * @param  list<int>  $ids
     * @return array<int, array<string, mixed>>
     */
    public function daChegada(int $biz, array $ids): array
    {
        return $this->ligada($biz) ? $this->notas->ver($biz, self::ORIGEM, $ids) : [];
    }

    /**
     * O que foi contado, por peça. Lido ANTES de receber: a linha que não chegou some.
     *
     * @param  array<int, float>  $conferidas  linha => quantidade
     * @return array<int, float> variação => quantidade
     */
    public function contado(int $biz, int $id, array $conferidas): array
    {
        $soma = [];
        foreach (DB::table('transaction_sell_lines as l')->join('transactions as t', 't.id', '=', 'l.transaction_id')->where('t.business_id', $biz)->where('t.id', $id)->get(['l.id', 'l.variation_id']) as $l) {
            $soma[(int) $l->variation_id] = round(($soma[(int) $l->variation_id] ?? 0) + ($conferidas[(int) $l->id] ?? 0), 4);
        }

        return $soma;
    }

    /**
     * Compara o que chegou com o que a nota diz e guarda o resultado. Devolve a frase para a tela; nulo = sem nota.
     *
     * @param  array<int, float>  $chegou  variação => quantidade
     */
    public function conferir(int $biz, int $id, array $chegou, ?int $userId, bool $contada = true): ?string
    {
        $daNota = $this->ligada($biz) ? $this->pedidoDaNota($biz, $id) : null;
        $jaConferida = $daNota !== null && DB::table('loja_notas')->where('business_id', $biz)->where('origem', self::ORIGEM)->where('origem_id', $id)->whereNotNull('conferida_em')->exists();
        if ($daNota === null || ($jaConferida && ! $contada)) {
            return null;
        }
        $nomes = DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')->where('p.business_id', $biz)->whereIn('v.id', array_keys($daNota + $chegou))
            ->get(['v.id', 'v.name as grade', 'p.name', 'p.type'])->mapWithKeys(fn (object $v) => [(int) $v->id => $v->type === 'variable' ? $v->name.' '.$v->grade : (string) $v->name]);
        $diferencas = [];
        foreach (array_keys($daNota + $chegou) as $v) {
            [$n, $c] = [$daNota[$v] ?? 0.0, $chegou[$v] ?? 0.0];
            if (abs($n - $c) > 0.00001) {
                $diferencas[] = ['peca' => (string) ($nomes[$v] ?? 'Peça'), 'na_nota' => $n, 'chegou' => $c];
            }
        }
        $this->notas->conferida($biz, self::ORIGEM, $id, ['na_nota' => round(array_sum($daNota), 4), 'chegou' => round(array_sum($chegou), 4), 'contada' => $contada, 'diferencas' => $diferencas], $userId);

        return $diferencas === [] ? 'Confere com a nota.' : 'Não confere com a nota: '.implode('; ', array_map(fn (array $d) => "{$d['peca']}: a nota diz ".MovimentoEntreLojas::qtd($d['na_nota']).' e chegaram '.MovimentoEntreLojas::qtd($d['chegou']), $diferencas))
            .'. A nota não muda sozinha: avise a loja de origem.';
    }

    /**
     * As transferências entre CNPJs diferentes, a mais nova primeiro.
     *
     * @param  list<int>  $lojas  as da pessoa
     * @return list<array<string, mixed>>
     */
    public function lista(int $biz, array $lojas, string $de, string $ate): array
    {
        $cnpjs = $this->cnpjs->todas($biz);
        $linhas = $this->consulta($biz)->where(fn ($q) => $q->whereIn('s.location_id', $lojas)->orWhereIn('e.location_id', $lojas))
            ->whereBetween('s.transaction_date', [$de.' 00:00:00', $ate.' 23:59:59'])->whereIn('s.status', ['in_transit', 'final'])
            ->whereNotIn('s.id', DB::table('transferencia_faltas')->where('business_id', $biz)->whereNotNull('falta_transferencia_id')->select('falta_transferencia_id'))
            ->orderByDesc('s.transaction_date')->orderByDesc('s.id')->limit(300)->get()
            ->filter(fn (object $t) => ($cnpjs[(int) $t->origem]['cnpj'] ?? null) !== ($cnpjs[(int) $t->destino]['cnpj'] ?? null))->values();
        $notas = $this->notas->ver($biz, self::ORIGEM, $linhas->map(fn (object $t) => (int) $t->id)->values()->all());

        return $linhas->map(fn (object $t) => ['id' => (int) $t->id, 'ref' => (string) $t->ref_no, 'data' => substr((string) $t->transaction_date, 0, 10), 'chegou' => $t->entrada === 'received',
            'origem' => $cnpjs[(int) $t->origem]['nome'] ?? '', 'cnpj_origem' => CnpjDaLoja::escrito($cnpjs[(int) $t->origem]['cnpj'] ?? null),
            'destino' => $cnpjs[(int) $t->destino]['nome'] ?? '', 'cnpj_destino' => CnpjDaLoja::escrito($cnpjs[(int) $t->destino]['cnpj'] ?? null),
            'nota' => $notas[(int) $t->id] ?? null])->all();
    }

    /** A pessoa alcança esta transferência? */
    public function daPessoa(int $biz, int $id, array $lojas): bool
    {
        return $this->consulta($biz)->where('s.id', $id)->where(fn ($q) => $q->whereIn('s.location_id', $lojas)->orWhereIn('e.location_id', $lojas))->exists();
    }

    /** @return \Illuminate\Database\Query\Builder */
    private function consulta(int $biz)
    {
        return DB::table('transactions as s')->join('transactions as e', fn ($j) => $j->on('e.transfer_parent_id', '=', 's.id')->where('e.type', 'purchase_transfer'))
            ->where('s.business_id', $biz)->where('s.type', 'sell_transfer')
            ->select('s.id', 's.ref_no', 's.transaction_date', 's.status as situacao', 'e.status as entrada', 's.location_id as origem', 'e.location_id as destino');
    }

    private function ehFalta(int $biz, int $id): bool
    {
        return DB::table('transferencia_faltas')->where('business_id', $biz)->where('falta_transferencia_id', $id)->exists();
    }

    private function jaPreparada(int $biz, int $id): bool
    {
        return DB::table('loja_notas')->where('business_id', $biz)->where('origem', self::ORIGEM)->where('origem_id', $id)->where('situacao', 'preparada')->exists();
    }

    /** @return list<array{product_id: int, variation_id: int, quantidade: float, valor_unitario: float}> pelo custo gravado na transferência */
    private function pecas(int $id): array
    {
        return DB::table('transaction_sell_lines')->where('transaction_id', $id)->orderBy('id')->get(['product_id', 'variation_id', 'quantity', 'unit_price'])
            ->filter(fn (object $l) => (float) $l->quantity > 0)
            ->map(fn (object $l) => ['product_id' => (int) $l->product_id, 'variation_id' => (int) $l->variation_id, 'quantidade' => (float) $l->quantity, 'valor_unitario' => (float) $l->unit_price])->values()->all();
    }

    /** @return array<int, float>|null variação => quantidade que a nota diz */
    private function pedidoDaNota(int $biz, int $id): ?array
    {
        $itens = $this->jaPreparada($biz, $id) ? $this->rascunhos->itens($biz, self::ORIGEM, $id) : [];

        return $itens === [] ? null : $this->porVariacao($itens);
    }

    /**
     * @param  list<array{product_id: int, variation_id: int, quantidade: float, valor_unitario: float}>  $pecas
     * @return array<int, float>
     */
    private function porVariacao(array $pecas): array
    {
        $soma = [];
        foreach ($pecas as $p) {
            $soma[$p['variation_id']] = round(($soma[$p['variation_id']] ?? 0) + $p['quantidade'], 4);
        }

        return $soma;
    }
}

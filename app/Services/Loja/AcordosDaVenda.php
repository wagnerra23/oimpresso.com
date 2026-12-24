<?php

declare(strict_types=1);

namespace App\Services\Loja;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Venda cujas parcelas viraram um acordo (renegociação): a dívida passou para as parcelas novas, e a venda só fica
 * paga quando TODAS elas são recebidas. Só lê, por tabela, porque o núcleo não importa o módulo Financeiro.
 *
 * Vale só para renegociação (`fin_titulo_renegociacoes`): o agrupamento comum segue como sempre.
 */
final class AcordosDaVenda
{
    private const NIVEIS = 12;

    public static function disponivel(): bool
    {
        return Schema::hasTable('fin_titulo_renegociacoes');
    }

    /**
     * Quanto de cada título já conta como recebido porque o acordo em que ele entrou foi todo pago.
     *
     * @param  list<int>  $tituloIds
     * @return array<int, int> título => centavos
     */
    public function quitadoPorAcordo(int $businessId, array $tituloIds): array
    {
        if ($tituloIds === [] || ! self::disponivel()) {
            return [];
        }
        $itens = $this->itens($businessId)->whereIn('i.titulo_id', $tituloIds)->get(['i.titulo_id', 'i.agrupamento_id', 'i.valor']);
        $pagos = [];
        $saida = [];
        foreach ($itens as $i) {
            $id = (int) $i->agrupamento_id;
            $pagos[$id] ??= $this->pago($businessId, $id);
            if ($pagos[$id]) {
                $saida[(int) $i->titulo_id] = ($saida[(int) $i->titulo_id] ?? 0) + (int) round((float) $i->valor * 100);
            }
        }

        return $saida;
    }

    /**
     * As vendas que estão atrás de uma parcela de acordo, também quando o acordo foi renegociado de novo.
     *
     * @return list<int>
     */
    public function vendasDaParcela(int $businessId, ?string $origemChave): array
    {
        $grupos = self::grupoDaChave($origemChave) === null || ! self::disponivel() ? [] : [self::grupoDaChave($origemChave)];
        $vendas = [];
        for ($nivel = 0; $nivel < self::NIVEIS && $grupos !== []; $nivel++) {
            $titulos = $this->itens($businessId)->whereIn('i.agrupamento_id', $grupos)
                ->join('fin_titulos as t', fn ($j) => $j->on('t.id', '=', 'i.titulo_id')->on('t.business_id', '=', 'i.business_id'))
                ->get(['t.origem', 't.origem_id', 't.origem_chave', 't.titulo_pai_id']);
            $grupos = [];
            foreach ($titulos as $t) {
                // O pedaço de uma baixa em partes (manual, com pai) leva à venda pelo pai.
                for ($n = 0; $n < self::NIVEIS && $t !== null && $t->origem !== 'venda' && $t->titulo_pai_id !== null; $n++) {
                    $t = DB::table('fin_titulos')->where('business_id', $businessId)->where('id', $t->titulo_pai_id)->first(['origem', 'origem_id', 'origem_chave', 'titulo_pai_id']);
                }
                if ($t !== null && $t->origem === 'venda' && $t->origem_id) {
                    $vendas[(int) $t->origem_id] = (int) $t->origem_id;
                } elseif ($t !== null && ($g = self::grupoDaChave($t->origem_chave)) !== null) {
                    $grupos[$g] = $g;
                }
            }
            $grupos = array_values($grupos);
        }

        return array_values($vendas);
    }

    /** `agrupamento:12` ou `agrupamento:12:p3` → 12. */
    private static function grupoDaChave(?string $chave): ?int
    {
        return $chave !== null && preg_match('/^agrupamento:(\d+)(:|$)/', $chave, $m) === 1 ? (int) $m[1] : null;
    }

    /** Todas as parcelas novas recebidas; a que entrou em outro acordo só conta se aquele também foi pago. */
    private function pago(int $businessId, int $agrupamentoId, int $nivel = 0): bool
    {
        $parcelas = DB::table('fin_titulos')->where('business_id', $businessId)->whereNull('deleted_at')->where('status', '!=', 'cancelado')
            ->where('origem_chave', 'like', "agrupamento:{$agrupamentoId}:%")->get(['id', 'status']);
        if ($nivel >= self::NIVEIS || $parcelas->isEmpty() || $parcelas->contains(fn ($p) => $p->status !== 'quitado')) {
            return false;
        }
        $outros = $this->itens($businessId)->whereIn('i.titulo_id', $parcelas->pluck('id')->all())->distinct()->pluck('i.agrupamento_id');

        return $outros->every(fn ($id) => $this->pago($businessId, (int) $id, $nivel + 1));
    }

    /** Parcelas trocadas em acordos vivos. */
    private function itens(int $businessId): \Illuminate\Database\Query\Builder
    {
        return DB::table('fin_titulo_agrupamento_itens as i')
            ->join('fin_titulo_agrupamentos as g', fn ($j) => $j->on('g.id', '=', 'i.agrupamento_id')->on('g.business_id', '=', 'i.business_id'))
            ->join('fin_titulo_renegociacoes as r', fn ($j) => $j->on('r.agrupamento_id', '=', 'g.id')->on('r.business_id', '=', 'g.business_id'))
            ->where('i.business_id', $businessId)->whereNull('g.desfeito_em')->whereNull('i.estorno_baixa_id')->where('i.tipo', 'receber');
    }
}

<?php

declare(strict_types=1);

namespace App\Services\Loja;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** O que a atendente vê do autoatendimento: quem chamou, o que liberar, o que conferir e o que receber. Só lê. Tier 0: empresa e lojas recebidas. */
final class PainelDoAutoatendimento
{
    /** @param list<int> $lojas @return array{chamadas: list<array<string, mixed>>, retiradas: list<array<string, mixed>>, pedidos: list<array<string, mixed>>} */
    public function agora(int $biz, array $lojas): array
    {
        $terminais = DB::table('loja_terminais as t')->join('business_locations as l', 'l.id', '=', 't.location_id')->where('t.business_id', $biz)->whereIn('t.location_id', $lojas)->get(['t.id', 't.nome', 'l.name as loja', 't.chamou_em'])->keyBy('id');
        $onde = fn (int $id): string => $terminais[$id]->nome.', '.$terminais[$id]->loja;

        return [
            'chamadas' => $terminais->whereNotNull('chamou_em')->sortBy('chamou_em')->map(fn (object $t) => ['id' => (int) $t->id, 'onde' => $onde((int) $t->id), 'desde' => (string) $t->chamou_em])->values()->all(),
            'retiradas' => DB::table('loja_auto_itens as i')->join('loja_auto_pedidos as p', 'p.id', '=', 'i.pedido_id')->join('variations as v', 'v.id', '=', 'i.variation_id')->join('products as d', 'd.id', '=', 'v.product_id')
                ->where('p.business_id', $biz)->whereIn('p.location_id', $lojas)->where('p.situacao', 'montando')->where('i.tirar', 1)->orderBy('i.updated_at')->get(['i.id', 'p.terminal_id', 'd.name', 'v.name as grade'])
                ->map(fn (object $i) => ['id' => (int) $i->id, 'onde' => $onde((int) $i->terminal_id), 'peca' => Autoatendimento::nome($i)])->all(),
            'pedidos' => DB::table('loja_auto_pedidos')->where('business_id', $biz)->whereIn('location_id', $lojas)->where('situacao', 'aguardando')->orderBy('id')->limit(100)->get()
                ->map(fn (object $p) => ['id' => (int) $p->id, 'codigo' => (string) $p->codigo, 'onde' => $onde((int) $p->terminal_id), 'total' => (float) $p->total, 'conferir' => $p->conferir && $p->conferido_em === null, 'expira_em' => (string) $p->expira_em])->all(),
        ];
    }

    /** Como foi hoje: pagos, largados e o que a conferência achou. @param list<int> $lojas @return array<string, int|float> */
    public function doDia(int $biz, array $lojas): array
    {
        $r = DB::table('loja_auto_pedidos')->where('business_id', $biz)->whereIn('location_id', $lojas)->where('created_at', '>=', Carbon::today())
            ->selectRaw("COALESCE(SUM(situacao = 'pago'), 0) as pagos, COALESCE(SUM(IF(situacao = 'pago', total, 0)), 0) as valor, COALESCE(SUM(situacao IN ('expirado', 'abandonado')), 0) as largados,
                COALESCE(SUM(conferido_em IS NOT NULL), 0) as conferidos, COALESCE(SUM(conferencia = 'diferente'), 0) as diferentes, COALESCE(SUM(JSON_LENGTH(retiradas)), 0) as retiradas")->first();

        return ['pagos' => (int) $r->pagos, 'valor' => round((float) $r->valor, 2), 'largados' => (int) $r->largados, 'conferidos' => (int) $r->conferidos, 'diferentes' => (int) $r->diferentes, 'retiradas' => (int) $r->retiradas];
    }

    /** O pedido aberto no caixa. Diz se tem CPF, não qual. @return array<string, mixed> */
    public function detalhe(object $p): array
    {
        $biz = (int) $p->business_id;
        // Fechado, vale o que foi reservado: é o preço que o cliente viu.
        $itens = $p->remessa_id !== null
            ? DB::table('consignacao_remessa_itens as i')->join('variations as v', 'v.id', '=', 'i.variation_id')->join('products as d', 'd.id', '=', 'i.product_id')->where('i.business_id', $biz)->where('i.remessa_id', $p->remessa_id)->orderBy('i.id')
                ->get(['d.name', 'v.name as grade', 'v.sub_sku', 'i.quantidade', 'i.preco_unitario'])
            : collect();

        return ['id' => (int) $p->id, 'codigo' => $p->codigo, 'situacao' => (string) $p->situacao, 'total' => (float) $p->total, 'conferir' => (bool) $p->conferir && $p->conferido_em === null, 'com_cpf' => $p->cpf !== null,
            'expira_em' => $p->expira_em, 'motivo' => $p->motivo, 'venda_id' => $p->venda_id === null ? null : (int) $p->venda_id,
            'retiradas' => array_map(fn (array $r) => ['nome' => $r['nome'], 'por' => $r['por'], 'quando' => $r['quando']], (array) json_decode((string) $p->retiradas, true)),
            'itens' => $itens->map(fn (object $i) => ['nome' => Autoatendimento::nome($i), 'sku' => (string) $i->sub_sku, 'quantidade' => (float) $i->quantidade, 'total' => round((float) $i->quantidade * (float) $i->preco_unitario, 2)])->all()];
    }

    /** @param list<int> $lojas */
    public function lojaDoItem(int $biz, int $item, array $lojas): bool
    {
        return DB::table('loja_auto_itens as i')->join('loja_auto_pedidos as p', 'p.id', '=', 'i.pedido_id')->where('p.business_id', $biz)->whereIn('p.location_id', $lojas)->where('i.id', $item)->exists();
    }
}

<?php

declare(strict_types=1);

namespace App\Services\Suprimentos\Assuntos;

use App\Services\Suprimentos\MovimentoInterno;
use App\Services\Suprimentos\Painel\Assunto;
use App\Services\Suprimentos\Painel\Contexto;
use App\Services\Suprimentos\Painel\Listas;
use Illuminate\Support\Facades\DB;

/** A matriz compra para todas e, na chegada, divide: cada parte vira uma transferência pendente com o custo da compra. */
final class DividirCompra extends Assunto
{
    public function __construct(private readonly MovimentoInterno $movimento) {}

    public function regra(): string
    {
        return 'compra_para_filiais';
    }

    public function titulo(): string
    {
        return 'Dividir compra';
    }

    public function explica(): string
    {
        return 'Comprou numa filial para várias: divida o que chegou. Cada parte vira uma transferência com o custo da compra.';
    }

    public function permissaoDeMudar(): string
    {
        return 'purchase.create';
    }

    public function colunas(): array
    {
        return ['compra' => ['Compra', 'texto'], 'data' => ['Recebida em', 'data'], 'produto' => ['Produto', 'texto'], 'filial' => ['Chegou em', 'texto'], 'quantidade' => ['Chegou', 'qtd'], 'dividida' => ['Já dividido', 'qtd'],
            'fica' => ['Fica na filial', 'qtd'], 'partes' => ['Foi para', 'texto']];
    }

    public function acoes(Contexto $c): array
    {
        return ['dividir' => ['rotulo' => 'Dividir', 'confirma' => 'Cada filial recebe uma transferência pendente.', 'campos' => ['partes' => ['rotulo' => 'Partes', 'tipo' => 'itens', 'campos' => [
            'filial' => ['rotulo' => 'Filial', 'tipo' => 'local', 'qualquer_filial' => true], 'quantidade' => ['rotulo' => 'Quantidade', 'tipo' => 'numero', 'minimo' => 0.0001]]]]]];
    }

    public function linhas(Contexto $c): iterable
    {
        $partes = DB::table('estoque_pedidos_filial as x')->join('business_locations as f', 'f.id', '=', 'x.para_local')->where('x.business_id', $c->empresa)->whereNotNull('x.purchase_id')->groupBy('x.purchase_id', 'x.variation_id')
            ->selectRaw("x.purchase_id, x.variation_id, SUM(x.quantidade) as dividida, GROUP_CONCAT(CONCAT(f.name, ': ', TRIM(TRAILING '.' FROM TRIM(TRAILING '0' FROM x.quantidade))) SEPARATOR '; ') as partes");
        // Onde há pedido aberto de outra filial, a divisão já vem preenchida com ele.
        $pedidos = DB::table('estoque_pedidos_filial')->where('business_id', $c->empresa)->where('status', 'aberto')->whereNull('purchase_id')->get(['de_local', 'para_local', 'variation_id', DB::raw('quantidade - atendida as falta')])->groupBy(fn ($x) => "{$x->de_local}-{$x->variation_id}");

        return Listas::comProduto(DB::table('purchase_lines as l'), $c->empresa, 'l.variation_id')->join('transactions as t', 't.id', '=', 'l.transaction_id')->join('business_locations as f', 'f.id', '=', 't.location_id')
            ->leftJoinSub($partes, 'd', fn ($j) => $j->on('d.purchase_id', '=', 't.id')->on('d.variation_id', '=', 'l.variation_id'))->where('t.business_id', $c->empresa)->where('t.type', 'purchase')->where('t.status', 'received')
            ->when($c->filiais !== null, fn ($q) => $q->whereIn('t.location_id', $c->filiais))->where('t.transaction_date', '>=', now()->subDays(60))->groupBy('t.id', 'l.variation_id', 't.ref_no', 't.transaction_date', 't.location_id', 'f.name', 'p.type', 'p.name', 'v.name', 'd.dividida', 'd.partes')
            ->orderByDesc('t.transaction_date')->orderByDesc('t.id')->limit(1000)
            ->selectRaw('t.id, l.variation_id, t.ref_no, t.transaction_date, t.location_id, f.name as filial, d.dividida, d.partes, SUM(l.quantity - l.quantity_returned) as quantidade, '.Listas::produto().' as produto')->get()
            ->map(function ($l) use ($pedidos) {
                $fica = round($l->quantidade - (float) $l->dividida, 4);

                return ['id' => "{$l->id}-{$l->variation_id}", 'compra' => $l->ref_no, 'data' => $l->transaction_date, 'produto' => $l->produto, 'filial' => $l->filial, 'quantidade' => (float) $l->quantidade, 'dividida' => (float) $l->dividida, 'fica' => $fica,
                    'partes' => $l->partes ?? 'ninguém ainda', 'acoes' => $fica > 0 ? ['dividir'] : [],
                    'valores' => ['dividir' => ['partes' => ($pedidos["{$l->location_id}-{$l->variation_id}"] ?? collect())->map(fn ($x) => ['filial' => (string) $x->para_local, 'quantidade' => (float) $x->falta])->values()->all()]]];
            });
    }

    public function agir(Contexto $c, string $id, string $acao, array $d): string
    {
        [$compraId, $variacao] = array_pad(array_map('intval', explode('-', $id)), 2, 0);
        $compra = DB::table('transactions')->where('business_id', $c->empresa)->where('type', 'purchase')->where('status', 'received')->where('id', $compraId)->lockForUpdate()->first(['id', 'ref_no', 'location_id']);
        if ($compra === null || ! $c->podeFilial((int) $compra->location_id)) {
            $this->recusar('Esta compra não existe mais ou é de outra filial.');
        }
        $chegou = DB::table('purchase_lines')->where('transaction_id', $compraId)->where('variation_id', $variacao)->selectRaw('SUM(quantity - quantity_returned) as q, SUM((quantity - quantity_returned) * purchase_price_inc_tax) as valor')->first();
        $ja = (float) DB::table('estoque_pedidos_filial')->where('business_id', $c->empresa)->where('purchase_id', $compraId)->where('variation_id', $variacao)->sum('quantidade');
        $soma = array_sum(array_column($d['partes'], 'quantidade'));
        if ($soma > round((float) $chegou->q - $ja, 4)) {
            $this->recusar('Desta compra só restam '.Listas::br((float) $chegou->q - $ja).' para dividir.');
        }
        foreach ($d['partes'] as $p) {
            $t = $this->movimento->transferir($c->empresa, (int) $compra->location_id, $p['filial'], [['variation_id' => $variacao, 'quantidade' => $p['quantidade'], 'custo' => $chegou->valor / $chegou->q]], "Da compra {$compra->ref_no}", (int) $c->usuario->id);
            DB::table('estoque_pedidos_filial')->insert(['business_id' => $c->empresa, 'para_local' => $p['filial'], 'de_local' => $compra->location_id, 'variation_id' => $variacao, 'quantidade' => $p['quantidade'], 'atendida' => $p['quantidade'], 'status' => 'atendido',
                'transfer_id' => $t->id, 'purchase_id' => $compraId, 'created_by' => $c->usuario->id, 'created_at' => now(), 'updated_at' => now()]);
            // O pedido aberto da filial que esta parte atende deixa de esperar.
            foreach (DB::table('estoque_pedidos_filial')->where('business_id', $c->empresa)->where('status', 'aberto')->whereNull('purchase_id')->where('de_local', $compra->location_id)->where('para_local', $p['filial'])
                ->where('variation_id', $variacao)->orderBy('id')->lockForUpdate()->get() as $x) {
                $vai = min($p['quantidade'], round($x->quantidade - $x->atendida, 4));
                if ($vai <= 0) {
                    break;
                }
                $p['quantidade'] = round($p['quantidade'] - $vai, 4);
                DB::table('estoque_pedidos_filial')->where('id', $x->id)->update(['atendida' => $x->atendida + $vai, 'status' => $x->atendida + $vai >= $x->quantidade ? 'atendido' : 'aberto', 'transfer_id' => $t->id, 'updated_at' => now()]);
            }
        }

        return count($d['partes']) === 1 ? '1 transferência criada, pendente.' : count($d['partes']).' transferências criadas, pendentes.';
    }
}

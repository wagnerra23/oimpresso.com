<?php

declare(strict_types=1);

namespace App\Services\Suprimentos\Assuntos;

use App\Services\Suprimentos\MovimentoInterno;
use App\Services\Suprimentos\Painel\Assunto;
use App\Services\Suprimentos\Painel\Contexto;
use App\Services\Suprimentos\Painel\Listas;
use Illuminate\Support\Facades\DB;

/**
 * Subproduto e retalho que ainda servem voltam ao estoque com valor, e esse valor sai do custo do produto principal: a
 * soma dos dois continua sendo o que a ordem gastou. Só na ordem finalizada cujo lote ainda não saiu, para não mudar venda.
 */
final class SobrasDaOrdem extends Assunto
{
    public function __construct(private readonly MovimentoInterno $movimento) {}

    public function regra(): string
    {
        return 'sobra_da_fabricacao';
    }

    public function titulo(): string
    {
        return 'Sobras';
    }

    public function explica(): string
    {
        return 'Retalho e subproduto que ainda servem entram no estoque com valor, e o produto principal fica mais barato nesse valor.';
    }

    public function permissaoDeVer(): string
    {
        return 'manufacturing.access_production';
    }

    public function permissaoDeMudar(): string
    {
        return 'manufacturing.access_production';
    }

    public function botao(): string
    {
        return 'Guardar sobra';
    }

    public function campos(Contexto $c): array
    {
        return ['ordem' => ['rotulo' => 'Ordem finalizada', 'tipo' => 'escolha', 'opcoes' => Listas::documentos($c, 'production_purchase', ['received'])], 'produto' => ['rotulo' => 'O que sobrou', 'tipo' => 'produto'],
            'quantidade' => ['rotulo' => 'Quantidade', 'tipo' => 'numero', 'minimo' => 0.0001], 'valor' => ['rotulo' => 'Valor por unidade', 'tipo' => 'numero', 'ajuda' => 'Quanto você pagaria por ela. Zero só guarda a quantidade.']];
    }

    public function colunas(): array
    {
        return ['ordem' => ['Ordem', 'texto'], 'produto' => ['Sobra', 'texto'], 'quantidade' => ['Quantidade', 'qtd'], 'valor' => ['Valor por unidade', 'custo'], 'quando' => ['Guardada em', 'data'], 'principal' => ['Custo da ordem agora', 'custo']];
    }

    public function linhas(Contexto $c): iterable
    {
        return Listas::comProduto(DB::table('mfg_sobras as x'), $c->empresa, 'x.variation_id')->join('transactions as t', 't.id', '=', 'x.transaction_id')->where('x.business_id', $c->empresa)->when($c->filiais !== null, fn ($q) => $q->whereIn('t.location_id', $c->filiais))
            ->orderByDesc('x.id')->limit(1000)->selectRaw('x.*, t.ref_no, t.final_total, '.Listas::produto().' as produto')->get()
            ->map(fn ($x) => ['id' => $x->id, 'ordem' => $x->ref_no, 'produto' => $x->produto, 'quantidade' => (float) $x->quantidade, 'valor' => (float) $x->valor_unitario, 'quando' => $x->created_at, 'principal' => (float) $x->final_total]);
    }

    public function gravar(Contexto $c, array $d): string
    {
        $o = DB::table('transactions')->where('business_id', $c->empresa)->where('type', 'production_purchase')->where('status', 'received')->where('id', $d['ordem'])->lockForUpdate()->first(['id', 'ref_no', 'location_id', 'final_total', 'transaction_date']);
        $lote = $o === null ? null : DB::table('purchase_lines')->where('transaction_id', $o->id)->lockForUpdate()->first();
        if ($o === null || $lote === null || ! $c->podeFilial((int) $o->location_id)) {
            $this->recusar('Escolha uma ordem finalizada.');
        }
        if ((int) $lote->variation_id === $d['produto']) {
            $this->recusar('A sobra precisa ser outro produto, não o principal da ordem.');
        }
        $valor = round($d['quantidade'] * $d['valor'], 4);
        if ($valor > 0) {
            app(\App\Services\Suprimentos\PeriodoDoEstoque::class)->exigirAberto($c->empresa, $o->transaction_date); // muda o custo da ordem
        }
        if ($valor > 0 && $lote->quantity_sold + $lote->quantity_adjusted + $lote->mfg_quantity_used > 0) {
            $this->recusar('Parte desta ordem já saiu do estoque: o custo dela não muda mais. Guarde a sobra com valor zero.');
        }
        if ($valor >= (float) $o->final_total) {
            $this->recusar('A sobra não pode valer mais do que a ordem inteira custou ('.Listas::br($o->final_total, 2).').');
        }
        $entrada = $this->movimento->entrar($c->empresa, (int) $o->location_id, [['variation_id' => $d['produto'], 'quantidade' => $d['quantidade'], 'custo' => $d['valor']]], "Sobra da ordem {$o->ref_no}", (int) $c->usuario->id);
        if ($valor > 0) {
            $unitario = ($o->final_total - $valor) / $lote->quantity;
            DB::table('transactions')->where('id', $o->id)->update(['final_total' => $o->final_total - $valor, 'updated_at' => now()]);
            DB::table('purchase_lines')->where('id', $lote->id)->update(['pp_without_discount' => $unitario, 'purchase_price' => $unitario, 'purchase_price_inc_tax' => $unitario, 'updated_at' => now()]);
        }
        DB::table('mfg_sobras')->insert(['business_id' => $c->empresa, 'transaction_id' => $o->id, 'variation_id' => $d['produto'], 'quantidade' => $d['quantidade'], 'valor_unitario' => $d['valor'], 'entrada_id' => $entrada->id, 'created_by' => $c->usuario->id, 'created_at' => now(), 'updated_at' => now()]);

        return 'Sobra guardada no estoque.';
    }
}

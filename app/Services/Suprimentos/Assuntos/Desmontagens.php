<?php

declare(strict_types=1);

namespace App\Services\Suprimentos\Assuntos;

use App\Services\Suprimentos\MovimentoInterno;
use App\Services\Suprimentos\Painel\Assunto;
use App\Services\Suprimentos\Painel\Contexto;
use App\Services\Suprimentos\Painel\Listas;
use App\Services\Suprimentos\PlanoDeEstoque;
use Illuminate\Support\Facades\DB;

/**
 * Desfaz o produto pronto e devolve os insumos da receita que ainda servem. O insumo volta com o custo do cadastro, nunca
 * somando mais do que o pronto custou: a mão de obra não volta, e a diferença fica como perda.
 */
final class Desmontagens extends Assunto
{
    public function __construct(private readonly MovimentoInterno $movimento, private readonly PlanoDeEstoque $plano) {}

    public function regra(): string
    {
        return 'desmontar_produto';
    }

    public function titulo(): string
    {
        return 'Desmontar';
    }

    public function explica(): string
    {
        return 'Tira o produto pronto do estoque e devolve os insumos da receita que ainda servem.';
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
        return 'Desmontar produto';
    }

    public function campos(Contexto $c): array
    {
        return ['produto' => ['rotulo' => 'Produto pronto', 'tipo' => 'produto'], 'local' => ['rotulo' => 'Filial', 'tipo' => 'local'], 'quantidade' => ['rotulo' => 'Quantidade', 'tipo' => 'numero', 'minimo' => 0.0001],
            'aproveita' => ['rotulo' => 'Quanto se aproveita (%)', 'tipo' => 'numero', 'minimo' => 1, 'inicial' => 100]];
    }

    public function colunas(): array
    {
        return ['quando' => ['Quando', 'data'], 'produto' => ['Produto', 'texto'], 'filial' => ['Filial', 'texto'], 'quantidade' => ['Quantidade', 'qtd'], 'custou' => ['Custava', 'custo'], 'voltou' => ['Voltou em insumo', 'custo'], 'perda' => ['Perda', 'custo']];
    }

    public function linhas(Contexto $c): iterable
    {
        return Listas::comProduto(DB::table('mfg_desmontagens as x'), $c->empresa, 'x.variation_id')->join('business_locations as f', 'f.id', '=', 'x.location_id')->join('transactions as s', 's.id', '=', 'x.saida_id')->join('transactions as e', 'e.id', '=', 'x.entrada_id')->where('x.business_id', $c->empresa)
            ->when($c->filiais !== null, fn ($q) => $q->whereIn('x.location_id', $c->filiais))->orderByDesc('x.id')->limit(1000)->selectRaw('x.*, f.name as filial, s.final_total as custou, e.final_total as voltou, '.Listas::produto().' as produto')->get()
            ->map(fn ($x) => ['id' => $x->id, 'quando' => $x->created_at, 'produto' => $x->produto, 'filial' => $x->filial, 'quantidade' => (float) $x->quantidade, 'custou' => (float) $x->custou, 'voltou' => (float) $x->voltou, 'perda' => round($x->custou - $x->voltou, 2)]);
    }

    public function gravar(Contexto $c, array $d): string
    {
        $receita = $this->plano->receitas($c->empresa)[$d['produto']] ?? $this->recusar('Este produto não tem receita: não há o que recuperar.');
        if ($d['aproveita'] > 100) {
            $this->recusar('O aproveitamento vai até 100%.');
        }
        $saida = $this->movimento->sair($c->empresa, $d['local'], [['variation_id' => $d['produto'], 'quantidade' => $d['quantidade']]], 'Desmontagem', (int) $c->usuario->id);
        // O que o lote custou de verdade, não o cadastro.
        $custou = round((float) DB::table('transaction_sell_lines_purchase_lines as m')->join('stock_adjustment_lines as a', 'a.id', '=', 'm.stock_adjustment_line_id')->join('purchase_lines as l', 'l.id', '=', 'm.purchase_line_id')
            ->where('a.transaction_id', $saida->id)->sum(DB::raw('m.quantity * l.purchase_price_inc_tax')), 2);
        DB::table('transactions')->where('id', $saida->id)->update(['total_before_tax' => $custou, 'final_total' => $custou]);
        $custos = DB::table('variations')->whereIn('id', array_keys($receita))->pluck('default_purchase_price', 'id');
        $itens = [];
        foreach ($receita as $insumo => $porUm) {
            $q = round($porUm * $d['quantidade'] * $d['aproveita'] / 100, 4);
            if ($q > 0) {
                $itens[] = ['variation_id' => $insumo, 'quantidade' => $q, 'custo' => (float) ($custos[$insumo] ?? 0)];
            }
        }
        $soma = array_sum(array_map(fn ($i) => $i['quantidade'] * $i['custo'], $itens));
        if ($soma > $custou) {
            $itens = array_map(fn ($i) => ['custo' => round($i['custo'] * $custou / $soma, 4)] + $i, $itens);
        }
        $entrada = $this->movimento->entrar($c->empresa, $d['local'], $itens, 'Desmontagem', (int) $c->usuario->id);
        DB::table('mfg_desmontagens')->insert(['business_id' => $c->empresa, 'variation_id' => $d['produto'], 'location_id' => $d['local'], 'quantidade' => $d['quantidade'], 'saida_id' => $saida->id, 'entrada_id' => $entrada->id, 'created_by' => $c->usuario->id, 'created_at' => now(), 'updated_at' => now()]);

        return 'Desmontado. '.count($itens).(count($itens) === 1 ? ' insumo voltou ao estoque.' : ' insumos voltaram ao estoque.');
    }
}

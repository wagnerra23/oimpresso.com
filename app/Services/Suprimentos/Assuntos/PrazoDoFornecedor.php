<?php

declare(strict_types=1);

namespace App\Services\Suprimentos\Assuntos;

use App\Services\Suprimentos\Painel\Assunto;
use App\Services\Suprimentos\Painel\Contexto;
use App\Services\Suprimentos\Painel\Listas;
use Illuminate\Support\Facades\DB;

/** Quantos dias cada fornecedor leva para entregar cada produto. A reposição, a curva ABC e o plano já contam com ele. */
final class PrazoDoFornecedor extends Assunto
{
    public function regra(): string
    {
        return 'prazo_do_fornecedor';
    }

    public function titulo(): string
    {
        return 'Prazo de entrega';
    }

    public function explica(): string
    {
        return 'Quantos dias cada fornecedor leva para entregar. A data de pedir, na reposição e no plano, desconta esse prazo. Ao lado, o que ele levou de verdade nos últimos pedidos.';
    }

    public function botao(): string
    {
        return 'Novo prazo';
    }

    public function campos(Contexto $c): array
    {
        return ['fornecedor' => ['rotulo' => 'Fornecedor', 'tipo' => 'fornecedor'], 'produto' => ['rotulo' => 'Produto', 'tipo' => 'produto'], 'dias' => $this->dias()];
    }

    private function dias(): array
    {
        return ['rotulo' => 'Dias para entregar', 'tipo' => 'numero', 'minimo' => 0];
    }

    public function colunas(): array
    {
        return ['fornecedor' => ['Fornecedor', 'texto'], 'produto' => ['Produto', 'texto'], 'dias' => ['Prazo em dias', 'qtd'], 'real' => ['Levou de verdade', 'qtd'], 'pedidos' => ['Pedidos medidos', 'qtd'], 'situacao' => ['Situação', 'selo']];
    }

    public function acoes(Contexto $c): array
    {
        return ['mudar' => ['rotulo' => 'Mudar', 'campos' => ['dias' => $this->dias()]], 'tirar' => ['rotulo' => 'Tirar', 'confirma' => 'Sem prazo, a reposição não antecipa a data de pedir.']];
    }

    public function linhas(Contexto $c): iterable
    {
        // Da data do pedido até a da compra que o recebeu, nos últimos 12 meses.
        $real = DB::table('purchase_lines as l')->join('transactions as t', 't.id', '=', 'l.transaction_id')->join('purchase_lines as o', 'o.id', '=', 'l.purchase_order_line_id')->join('transactions as p', 'p.id', '=', 'o.transaction_id')
            ->where('t.business_id', $c->empresa)->where('p.business_id', $c->empresa)->where('t.type', 'purchase')->where('t.status', 'received')->where('t.transaction_date', '>=', now()->subYear())
            ->groupBy('l.product_id', 't.contact_id')->selectRaw('l.product_id, t.contact_id, AVG(GREATEST(DATEDIFF(t.transaction_date, p.transaction_date), 0)) as dias, COUNT(DISTINCT p.id) as pedidos');

        return DB::table('compras_prazo_fornecedor as x')->join('products as p', 'p.id', '=', 'x.product_id')->join('contacts as k', 'k.id', '=', 'x.contact_id')
            ->leftJoinSub($real, 'r', fn ($j) => $j->on('r.product_id', '=', 'x.product_id')->on('r.contact_id', '=', 'x.contact_id'))
            ->where('x.business_id', $c->empresa)->where('p.business_id', $c->empresa)->where('k.business_id', $c->empresa)->orderBy('p.name')->limit(3000)
            ->selectRaw("x.id, x.dias, p.name as produto, COALESCE(NULLIF(k.supplier_business_name, ''), k.name) as fornecedor, r.dias as levou, r.pedidos")->get()
            ->map(fn ($x) => ['id' => $x->id, 'fornecedor' => $x->fornecedor, 'produto' => $x->produto, 'dias' => (int) $x->dias, 'real' => $x->levou === null ? null : round((float) $x->levou, 1), 'pedidos' => (int) $x->pedidos,
                'situacao' => $x->levou === null ? ['Sem pedido medido', 'neutral'] : ($x->levou > $x->dias + 0.5 ? ['Atrasa', 'destructive'] : ['Cumpre', 'success']), 'acoes' => ['mudar', 'tirar'], 'valores' => ['mudar' => ['dias' => (int) $x->dias]]]);
    }

    public function gravar(Contexto $c, array $d): string
    {
        // O prazo é do produto, qualquer que seja a variação escolhida.
        $chave = ['business_id' => $c->empresa, 'product_id' => (int) DB::table('variations')->where('id', $d['produto'])->value('product_id'), 'contact_id' => $d['fornecedor']];
        if (DB::table('compras_prazo_fornecedor')->where($chave)->exists()) {
            $this->recusar('Este fornecedor já tem prazo para este produto. Use Mudar.');
        }
        DB::table('compras_prazo_fornecedor')->insert($chave + ['dias' => $this->inteiro($d['dias']), 'created_at' => now(), 'updated_at' => now()]);

        return 'Prazo gravado.';
    }

    public function agir(Contexto $c, string $id, string $acao, array $d): string
    {
        $x = $this->registro('compras_prazo_fornecedor', $c, $id);
        if ($acao === 'tirar') {
            DB::table('compras_prazo_fornecedor')->where('id', $x->id)->delete();

            return 'Prazo tirado.';
        }
        DB::table('compras_prazo_fornecedor')->where('id', $x->id)->update(['dias' => $this->inteiro($d['dias']), 'updated_at' => now()]);

        return 'Prazo mudado.';
    }

    private function inteiro(float $dias): int
    {
        if ($dias > 730 || abs($dias - round($dias)) > 0.00001) {
            $this->recusar('Use dias inteiros, até 730.');
        }

        return (int) $dias;
    }
}

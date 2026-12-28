<?php

declare(strict_types=1);

namespace App\Services\Suprimentos\Assuntos;

use App\Services\Suprimentos\ControleDoPedido;
use App\Services\Suprimentos\MovimentoInterno;
use App\Services\Suprimentos\Painel\Assunto;
use App\Services\Suprimentos\Painel\Contexto;
use App\Services\Suprimentos\Painel\Listas;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Preço e quantidade combinados com o fornecedor por um período. O usado é a soma dos pedidos do período (e das compras
 * feitas sem pedido), lida na hora: não há saldo para desandar. O pedido acima do preço ou do saldo é recusado.
 */
final class ContratosDeFornecimento extends Assunto
{
    public function __construct(private readonly MovimentoInterno $movimento) {}

    public function regra(): string
    {
        return 'contrato_de_fornecimento';
    }

    public function titulo(): string
    {
        return 'Contratos';
    }

    public function explica(): string
    {
        return 'Preço e quantidade combinados com o fornecedor. Cada pedido desconta do contrato.';
    }

    public function permissaoDeVer(): string
    {
        return 'purchase_order.view_all';
    }

    public function permissaoDeMudar(): string
    {
        return 'purchase_order.create';
    }

    public function botao(): string
    {
        return 'Novo contrato';
    }

    public function campos(Contexto $c): array
    {
        return [
            'fornecedor' => ['rotulo' => 'Fornecedor', 'tipo' => 'fornecedor'],
            'numero' => ['rotulo' => 'Número do contrato', 'tipo' => 'texto', 'livre' => true],
            'inicio' => ['rotulo' => 'Começa em', 'tipo' => 'data', 'inicial' => now()->toDateString()],
            'fim' => ['rotulo' => 'Vale até', 'tipo' => 'data'],
            'itens' => ['rotulo' => 'Produtos combinados', 'tipo' => 'itens', 'campos' => [
                'produto' => ['rotulo' => 'Produto', 'tipo' => 'produto'],
                'quantidade' => ['rotulo' => 'Quantidade no período', 'tipo' => 'numero', 'minimo' => 0.0001],
                'preco' => ['rotulo' => 'Preço por unidade', 'tipo' => 'numero', 'minimo' => 0.0001],
            ]],
        ];
    }

    public function colunas(): array
    {
        return ['fornecedor' => ['Fornecedor', 'texto'], 'produto' => ['Produto', 'texto'], 'preco' => ['Preço', 'custo'], 'combinado' => ['Combinado', 'qtd'],
            'usado' => ['Pedido', 'qtd'], 'falta' => ['Falta', 'qtd'], 'fim' => ['Vale até', 'data'], 'situacao' => ['Situação', 'selo']];
    }

    public function acoes(Contexto $c): array
    {
        return [
            'pedir' => ['rotulo' => 'Pedir', 'confirma' => 'Cria um pedido de compra com o preço do contrato.', 'campos' => [
                'quantidade' => ['rotulo' => 'Quantidade', 'tipo' => 'numero', 'minimo' => 0.0001], 'local' => ['rotulo' => 'Entregar em', 'tipo' => 'local'],
                'entrega' => ['rotulo' => 'Entrega até', 'tipo' => 'data', 'livre' => true]]],
            'encerrar' => ['rotulo' => 'Encerrar', 'confirma' => 'O contrato inteiro deixa de valer hoje. Os pedidos já feitos continuam.'],
        ];
    }

    public function linhas(Contexto $c): iterable
    {
        return $this->consulta($c->empresa)->orderByRaw('(k.encerrado_em is not null), k.fim')->get()->map(fn ($l) => [
            'id' => $l->id, 'fornecedor' => $l->fornecedor.($l->numero ? " · {$l->numero}" : ''), 'produto' => $l->produto, 'preco' => (float) $l->preco,
            'combinado' => (float) $l->quantidade, 'usado' => (float) $l->usado, 'falta' => max(0, round($l->quantidade - $l->usado, 4)), 'fim' => $l->fim,
            'situacao' => match (true) {
                $l->encerrado_em !== null => ['Encerrado', 'neutral'], $l->fim < now()->toDateString() => ['Venceu', 'destructive'], $l->usado >= $l->quantidade => ['Usado todo', 'neutral'],
                $l->fim <= now()->addDays(30)->toDateString() => ['Vence em até 30 dias', 'warning'], default => ['Valendo', 'success'],
            },
            'acoes' => $l->encerrado_em !== null || $l->fim < now()->toDateString() ? [] : ($l->usado >= $l->quantidade ? ['encerrar'] : ['pedir', 'encerrar']),
            'valores' => ['pedir' => ['quantidade' => max(0, round($l->quantidade - $l->usado, 4))]],
        ]);
    }

    public function gravar(Contexto $c, array $d): string
    {
        if ($d['fim'] < $d['inicio']) {
            $this->recusar('O fim do contrato precisa ser depois do começo.');
        }
        if (count(array_unique(array_column($d['itens'], 'produto'))) < count($d['itens'])) {
            $this->recusar('O mesmo produto aparece duas vezes.');
        }
        foreach ($d['itens'] as $i) {
            if ($this->consulta($c->empresa)->whereNull('k.encerrado_em')->where('k.contact_id', $d['fornecedor'])->where('ci.variation_id', $i['produto'])
                ->where('k.inicio', '<=', $d['fim'])->where('k.fim', '>=', $d['inicio'])->exists()) {
                $this->recusar('Já existe contrato deste fornecedor para um desses produtos no mesmo período.');
            }
        }
        $base = ['business_id' => $c->empresa, 'created_by' => $c->usuario->id, 'created_at' => now(), 'updated_at' => now()];
        $id = DB::table('compras_contratos')->insertGetId(['contact_id' => $d['fornecedor'], 'numero' => $d['numero'], 'inicio' => $d['inicio'], 'fim' => $d['fim']] + $base);
        DB::table('compras_contrato_itens')->insert(array_map(fn ($i) => ['contrato_id' => $id, 'variation_id' => $i['produto'], 'quantidade' => $i['quantidade'], 'preco' => $i['preco']] + $base, $d['itens']));

        return 'Contrato gravado.';
    }

    public function agir(Contexto $c, string $id, string $acao, array $d): string
    {
        $item = $this->registro('compras_contrato_itens', $c, $id);
        $contrato = $this->registro('compras_contratos', $c, (string) $item->contrato_id);
        if ($contrato->encerrado_em !== null) {
            $this->recusar('Este contrato já foi encerrado.');
        }
        if ($acao === 'encerrar') {
            DB::table('compras_contratos')->where('id', $contrato->id)->update(['encerrado_em' => now(), 'updated_at' => now()]);

            return 'Contrato encerrado.';
        }
        $pedido = $this->movimento->pedido($c->empresa, $d['local'], (int) $contrato->contact_id,
            [['variation_id' => (int) $item->variation_id, 'quantidade' => $d['quantidade'], 'custo' => (float) $item->preco]],
            'Do contrato '.($contrato->numero ?: $contrato->id), (int) $c->usuario->id, $d['entrega'] ?? null);
        $espera = app(ControleDoPedido::class)->conferir($c->empresa, (int) $pedido->id, (int) $c->usuario->id);

        return "Pedido {$pedido->ref_no} criado.".($espera === 'pendente' ? ' Ele passou do seu limite e aguarda aprovação.' : '');
    }

    /** Recusa a linha do pedido acima do preço combinado ou do que falta no contrato. O pedido já está gravado e conta no usado. */
    public function conferirPedido(int $empresa, \stdClass $pedido): void
    {
        $dia = substr((string) $pedido->transaction_date, 0, 10);
        foreach ($this->consulta($empresa)->whereNull('k.encerrado_em')->where('k.contact_id', $pedido->contact_id)->where('k.inicio', '<=', $dia)->where('k.fim', '>=', $dia)
            ->join('purchase_lines as l', fn ($j) => $j->on('l.variation_id', '=', 'ci.variation_id')->where('l.transaction_id', '=', $pedido->id))->addSelect('l.purchase_price')->get() as $l) {
            if ((float) $l->purchase_price > (float) $l->preco + 0.00005) {
                $this->recusar("{$l->produto}: o preço do contrato é ".Listas::br($l->preco).' e o pedido está com '.Listas::br($l->purchase_price).'.');
            }
            if ((float) $l->usado > (float) $l->quantidade + 0.00005) {
                $this->recusar("{$l->produto}: o contrato só tem mais ".Listas::br(max(0, $l->quantidade - ($l->usado - $this->noPedido($pedido->id, (int) $l->variation_id)))).' para pedir.');
            }
        }
    }

    private function noPedido(int $pedidoId, int $variationId): float
    {
        return (float) DB::table('purchase_lines')->where('transaction_id', $pedidoId)->where('variation_id', $variationId)->sum('quantity');
    }

    private function consulta(int $empresa): Builder
    {
        // Pedido encerrado conta só o que chegou; compra sem pedido também desconta.
        $usado = "(SELECT COALESCE(SUM(IF(t.type = 'purchase_order' AND t.pedido_encerrado_em IS NOT NULL, x.po_quantity_purchased, x.quantity - IF(t.type = 'purchase', x.quantity_returned, 0))), 0)
            FROM purchase_lines x JOIN transactions t ON t.id = x.transaction_id
            WHERE t.business_id = k.business_id AND t.contact_id = k.contact_id AND x.variation_id = ci.variation_id AND DATE(t.transaction_date) BETWEEN k.inicio AND k.fim
              AND (t.type = 'purchase_order' OR (t.type = 'purchase' AND x.purchase_order_line_id IS NULL)))";

        return Listas::comProduto(DB::table('compras_contrato_itens as ci'), $empresa, 'ci.variation_id')->join('compras_contratos as k', 'k.id', '=', 'ci.contrato_id')
            ->join('contacts as f', 'f.id', '=', 'k.contact_id')->where('k.business_id', $empresa)
            ->selectRaw("ci.id, ci.variation_id, ci.quantidade, ci.preco, k.numero, k.fim, k.encerrado_em, COALESCE(NULLIF(f.supplier_business_name, ''), f.name) as fornecedor, ".Listas::produto()." as produto, {$usado} as usado");
    }
}

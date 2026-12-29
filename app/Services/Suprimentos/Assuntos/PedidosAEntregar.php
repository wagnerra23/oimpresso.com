<?php

declare(strict_types=1);

namespace App\Services\Suprimentos\Assuntos;

use App\Services\Suprimentos\Painel\Assunto;
use App\Services\Suprimentos\Painel\Contexto;
use App\Services\Suprimentos\PedidoAEntregar;
use App\User;

/**
 * Pedidos de venda com item a entregar (US-ESTOQUE-094). "Faturar agora" abre a Nova venda preenchida: pagamento, caixa, limite
 * e nota são da venda, e a pessoa confere antes de gravar.
 */
final class PedidosAEntregar extends Assunto
{
    public function __construct(private readonly PedidoAEntregar $pedidos) {}

    public function regra(): string
    {
        return PedidoAEntregar::REGRA;
    }

    public function titulo(): string
    {
        return 'Pedidos a entregar';
    }

    public function explica(): string
    {
        return 'O que cada pedido de venda ainda tem para sair e o que dá para entregar agora. "Faturar agora" abre a Nova venda com o pedido, e você muda a quantidade antes de salvar.';
    }

    public function podeVer(User $u): bool
    {
        return PedidoAEntregar::podeVer($u);
    }

    public function colunas(): array
    {
        return ['pedido' => ['Pedido', 'texto'], 'cliente' => ['Cliente', 'texto'], 'item' => ['Item', 'texto'], 'loja' => ['Loja', 'texto'], 'data' => ['Pedido em', 'data'], 'quantidade' => ['Pedido', 'qtd'],
            'saiu' => ['Já saiu', 'qtd'], 'falta' => ['Falta', 'qtd'], 'livre' => ['Livre na loja', 'qtd'], 'situacao' => ['Situação', 'selo'], 'faturar' => ['Entrega', 'abrir']];
    }

    public function numeros(Contexto $c): array
    {
        $itens = $this->pedidos->itens($c->empresa, $c->usuario, $c->filiais);

        return [
            ['rotulo' => 'Pedidos a entregar', 'valor' => $itens->pluck('pedido')->unique()->count(), 'tipo' => 'qtd'],
            ['rotulo' => 'Dá para entregar algo agora', 'valor' => $itens->filter(fn ($x) => $x->agora > 0)->pluck('pedido')->unique()->count(), 'tipo' => 'qtd'],
        ];
    }

    public function linhas(Contexto $c): iterable
    {
        $itens = $this->pedidos->itens($c->empresa, $c->usuario, $c->filiais);
        $vende = $c->usuario->can('direct_sell.access'); // a permissão da Nova venda, que a rota dela confere de novo
        $abre = $vende ? $itens->filter(fn ($x) => $x->agora > 0)->pluck('pedido', 'pedido') : collect();

        return $itens->map(fn ($x) => [
            'id' => $x->id, 'pedido' => (string) $x->numero, 'cliente' => $x->cliente, 'item' => $x->item, 'loja' => $x->loja, 'data' => substr((string) $x->data, 0, 10),
            'quantidade' => (float) $x->quantity, 'saiu' => (float) $x->so_quantity_invoiced, 'falta' => $x->falta, 'livre' => $x->livre,
            'situacao' => match (true) {
                $x->tipo === 'combo' => ['Kit', 'neutral'],
                $x->agora <= 0 => ['Sem saldo', 'destructive'],
                $x->agora < $x->falta => ['Dá em parte', 'warning'],
                default => ['Dá para entregar', 'success'],
            },
            'faturar' => $abre->has($x->pedido) ? ['Faturar agora', "/sells/create?pedido={$x->pedido}"] : null,
        ]);
    }
}

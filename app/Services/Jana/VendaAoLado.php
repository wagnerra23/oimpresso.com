<?php

declare(strict_types=1);

namespace App\Services\Jana;

use App\Contracts\Jana\Ficha;
use App\Contracts\Jana\FichaAoLado;
use App\Http\Controllers\Api\App\PedidosController;
use App\User;
use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * A venda (ou o orçamento dela) ao lado da conversa da Jana. É do núcleo, por isso mora em `app/`.
 *
 * Quem vê é a regra da lista de Pedidos ({@see PedidosController::baseVisivel}): empresa, locais da
 * pessoa, as próprias e as de comissão.
 */
final class VendaAoLado implements FichaAoLado
{
    private const PAGAMENTO = ['paid' => 'Pago', 'partial' => 'Pago em parte', 'due' => 'A receber'];

    public function __construct(private readonly PedidosController $pedidos) {}

    public function tipo(): string
    {
        return 'venda';
    }

    public function ficha(Authorizable $usuario, int $businessId, int $id): ?Ficha
    {
        if (! $usuario instanceof User || ! $this->pedidos->podeVerVendas($usuario)) {
            return null;
        }
        $v = $this->pedidos->baseVisivel($usuario, null)
            ->where('t.business_id', $businessId)
            ->where('t.id', $id)
            ->first(['t.invoice_no', 't.status', 't.final_total', 't.payment_status', 't.transaction_date', 'c.name', 'c.supplier_business_name', 'sps.name as etapa']);
        if ($v === null) {
            return null;
        }

        $final = $v->status === 'final';
        $rascunho = app(RascunhosAoLado::class)->aberto($businessId, (int) $usuario->id, ItemDaVendaAoLado::TIPO, $id) !== null;
        $numero = trim((string) $v->invoice_no) ?: (string) $id;

        return new Ficha(
            caminho: $final ? 'Comercial › Vendas' : 'Comercial › Orçamentos',
            titulo: ($final ? 'Venda ' : 'Orçamento ').$numero,
            campos: Ficha::campos([
                ['cliente', 'Cliente', trim((string) ($v->name ?: $v->supplier_business_name))],
                ['item', 'Item', $this->itens($businessId, $id)],
                ['valor', 'Valor', Ficha::reais($v->final_total)],
                ['data', 'Data', Carbon::parse($v->transaction_date)->format('d/m/Y')],
                ['etapa', 'Etapa', (string) $v->etapa],
                // Orçamento ainda não tem o que pagar.
                ['pagamento', 'Pagamento', $final ? (self::PAGAMENTO[$v->payment_status] ?? '') : ''],
            ]),
            // UC-JUNICA-36: com a quantidade preenchida pela Jana, abre a edição, onde a pessoa confere e salva.
            href: $rascunho ? "/sells/{$id}/edit" : "/sells?open={$id}",
            rotuloDoLink: $rascunho ? 'Conferir e salvar a venda' : 'Abrir em Vendas',
        );
    }

    /** "Banner e mais 2 itens". Chamar só depois de conferir que a pessoa vê a venda. */
    private function itens(int $businessId, int $id): string
    {
        $nomes = DB::table('transaction_sell_lines as l')
            ->join('products as p', fn ($j) => $j->on('p.id', '=', 'l.product_id')->where('p.business_id', $businessId))
            ->where('l.transaction_id', $id)
            ->whereNull('l.parent_sell_line_id')
            ->orderBy('l.id')
            ->pluck('p.name');
        $mais = $nomes->count() - 1;

        return (string) $nomes->first().($mais > 0 ? " e mais {$mais} ".($mais === 1 ? 'item' : 'itens') : '');
    }
}

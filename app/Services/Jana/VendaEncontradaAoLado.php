<?php

declare(strict_types=1);

namespace App\Services\Jana;

use App\Contracts\Jana\EncontraAoLado;
use App\Http\Controllers\Api\App\PedidosController;
use App\User;
use Illuminate\Contracts\Auth\Access\Authorizable;

/**
 * Acha a venda (ou o orçamento dela) pelo que a pessoa pediu na conversa da Jana (UC-JUNICA-31): o
 * número da venda ("venda 45", "pedido 0045", "#45") ou o nome do cliente ("a venda do João").
 *
 * A busca parte da mesma regra da lista de Pedidos ({@see PedidosController::baseVisivel}: empresa,
 * locais da pessoa, as próprias e as de comissão), e a ficha ({@see VendaAoLado}) confere de novo.
 */
final class VendaEncontradaAoLado implements EncontraAoLado
{
    public function __construct(private readonly PedidosController $pedidos) {}

    public function tipo(): string
    {
        return 'venda';
    }

    public function comoPedir(): string
    {
        return 'venda (venda ou orçamento de venda, pelo número, como "venda 45", ou pelo nome do cliente)';
    }

    public function encontrar(Authorizable $usuario, int $businessId, string $pedido, int $limite): array
    {
        $pedido = trim($pedido);
        if (! $usuario instanceof User || (int) $usuario->business_id !== $businessId || $businessId <= 0 || $limite <= 0
            || $pedido === '' || ! $this->pedidos->podeVerVendas($usuario)) {
            return [];
        }
        $base = fn () => $this->pedidos->baseVisivel($usuario, null)
            ->where('t.business_id', $businessId)
            ->orderByDesc('t.id')
            ->limit($limite);
        $ids = fn ($q) => $q->pluck('t.id')->map(fn ($id) => (int) $id)->all();

        // O número: "venda 45", "pedido 0045", "#45", "45", ou o número como está ("AS0045").
        $numero = preg_replace('/^(?:(?:a|o)\s+)?(?:venda|pedido|or[çc]amento(?:\s+de\s+venda)?)?\s*(?:n[ºo°.]*\s*)?#?\s*/iu', '', $pedido) ?? $pedido;
        if ($numero !== '' && preg_match('/^[A-Za-z0-9\/-]{1,30}$/', $numero) === 1) {
            $exato = $ids($base()->where('t.invoice_no', $numero));
            if ($exato !== []) {
                return $exato;
            }
            // Só dígitos: "45" casa com "0045" (o número costuma vir com zeros à esquerda).
            if (preg_match('/^\d+$/', $numero) === 1) {
                // Filtra no PHP: o LIKE pega também "1045" para "45", e o SQL de tirar zeros muda de banco para banco.
                $semZeros = ltrim($numero, '0');
                $porNumero = $base()->limit(50)->where('t.invoice_no', 'like', '%'.$semZeros)->get(['t.id', 't.invoice_no'])
                    ->filter(fn ($v) => ltrim((string) $v->invoice_no, '0') === $semZeros)
                    ->take($limite)->map(fn ($v) => (int) $v->id)->values()->all();
                if ($porNumero !== [] || $numero === $pedido) {
                    return $porNumero;
                }
            }
        }
        // O nome do cliente.
        $nome = preg_replace('/^(?:(?:a|o)\s+)?(?:venda|pedido|or[çc]amento(?:\s+de\s+venda)?)\s+(?:d[oa]s?\s+)?/iu', '', $pedido) ?? $pedido;
        if (mb_strlen($nome) < 2) {
            return [];
        }
        $termo = '%'.addcslashes($nome, '%_\\').'%';

        return $ids($base()->where(fn ($q) => $q->where('c.name', 'like', $termo)->orWhere('c.supplier_business_name', 'like', $termo)));
    }
}

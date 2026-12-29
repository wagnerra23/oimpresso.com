<?php

declare(strict_types=1);

namespace App\Services\Jana;

use App\Contracts\Jana\Ficha;
use App\Contracts\Jana\FichaAoLado;
use App\User;
use Illuminate\Contracts\Auth\Access\Authorizable;

/**
 * A compra nova que a Jana preencheu pela conversa, ao lado dela (UC-JUNICA-36: estoque). O id é o do rascunho
 * (`jana_rascunhos`, tipo {@see CompraNovaDaJana::TIPO}): a compra ainda não existe.
 *
 * Quem cria compra (`purchase.create`) e só o rascunho aberto DESTA pessoa ({@see CompraNovaDaJana::paraTela}).
 * Sem valor: o custo e o total são os da tela. Só lê.
 */
final class CompraNovaAoLado implements FichaAoLado
{
    public function tipo(): string
    {
        return CompraNovaDaJana::TIPO;
    }

    public function ficha(Authorizable $usuario, int $businessId, int $id): ?Ficha
    {
        if (! $usuario instanceof User || ! $usuario->can('purchase.create')) {
            return null;
        }
        $r = app(CompraNovaDaJana::class)->paraTela($businessId, (int) $usuario->id, $id);
        if ($r === null) {
            return null;
        }
        $itens = $r['itens'];
        $mais = count($itens) - 1;
        $primeiro = $itens[0] ?? null;
        $quantidade = $primeiro === null ? '' : str_replace('.', ',', rtrim(rtrim(number_format($primeiro['quantidade'], 4, '.', ''), '0'), '.'));

        return new Ficha(
            caminho: 'Compras › Pedidos',
            titulo: 'Compra nova',
            campos: Ficha::campos([
                ['fornecedor', 'Fornecedor', (string) ($r['fornecedor']['nome'] ?? '')],
                ['item', 'Item', $primeiro === null ? '' : $quantidade.' × '.$primeiro['label'].($mais > 0 ? " e mais {$mais} ".($mais === 1 ? 'item' : 'itens') : '')],
                ['situacao', 'Situação', 'Preenchida pela Jana, falta salvar'],
            ]),
            href: "/purchases/create?rascunho={$id}",
            rotuloDoLink: 'Abrir a compra',
        );
    }
}

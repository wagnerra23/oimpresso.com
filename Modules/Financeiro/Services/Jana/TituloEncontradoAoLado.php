<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services\Jana;

use App\Contracts\Jana\EncontraAoLado;
use App\User;
use Illuminate\Contracts\Auth\Access\Authorizable;
use Modules\Financeiro\Models\Titulo;
use Modules\Financeiro\Services\Recursos\ContasDaLoja;

/**
 * Acha o título a receber ou a pagar pelo que a pessoa pediu na conversa da Jana (UC-JUNICA-31): o
 * número ("título 2231", "boleto 2231") ou o cliente/fornecedor ("a conta do João").
 *
 * Só os tipos que a pessoa vê na Visão Unificada ({@see Titulo::tiposVisiveisPara}), os em aberto
 * primeiro. A ficha ({@see TituloAoLado}) confere de novo.
 */
final class TituloEncontradoAoLado implements EncontraAoLado
{
    private const PREFIXO = '/^(?:(?:a|o)\s+)?(?:t[íi]tulo|boleto|parcela|conta(?:\s+a\s+(?:receber|pagar))?)?\s*(?:n(?:[º°.]|o\b)\s*)?#?\s*/iu';

    public function tipo(): string
    {
        return 'titulo';
    }

    public function comoPedir(): string
    {
        return 'titulo (conta a receber ou a pagar, pelo número, como "título 2231", ou pelo nome do cliente ou fornecedor)';
    }

    public function encontrar(Authorizable $usuario, int $businessId, string $pedido, int $limite): array
    {
        $tipos = Titulo::tiposVisiveisPara($usuario);
        if ($businessId <= 0 || $limite <= 0 || $tipos === []) {
            return [];
        }
        // `business_id` explícito: o escopo do model não vale para superadmin.
        $base = fn () => app(ContasDaLoja::class)->limitar(Titulo::query()->where('business_id', $businessId), $businessId, $usuario instanceof User ? $usuario : null) // US-FIN-102
            ->whereIn('tipo', $tipos)
            ->orderByRaw("CASE WHEN status IN ('aberto', 'parcial') THEN 0 ELSE 1 END")
            ->orderByDesc('id')
            ->limit($limite);
        $ids = fn ($q) => $q->pluck('id')->map(fn ($id) => (int) $id)->all();

        $pedido = trim($pedido);
        $numero = preg_replace(self::PREFIXO, '', $pedido) ?? $pedido;
        if ($numero !== '' && preg_match('/^[A-Za-z0-9\/.-]{1,30}$/', $numero) === 1) {
            $porNumero = $ids($base()->where('numero', $numero));
            if ($porNumero !== [] || preg_match('/\d/', $numero) === 1) {
                return $porNumero;
            }
        }
        $nome = trim(preg_replace('/^(?:d[oa]s?\s+)/iu', '', $numero) ?? '');
        if (mb_strlen($nome) < 2) {
            return [];
        }

        return $ids($base()->where('cliente_descricao', 'like', '%'.addcslashes($nome, '%_\\').'%'));
    }
}

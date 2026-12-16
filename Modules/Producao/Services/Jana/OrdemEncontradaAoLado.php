<?php

declare(strict_types=1);

namespace Modules\Producao\Services\Jana;

use App\Contracts\Jana\EncontraAoLado;
use App\Utils\ModuleUtil;
use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Support\Facades\DB;

/**
 * Acha a OS por item da Produção (`pcp_ordens`) pelo que a pessoa pediu na conversa da Jana
 * (UC-JUNICA-31): o número ("OP 12", "ordem de produção 12"), a venda ("a OP da venda 1164") ou o
 * cliente da venda ("a OP do João").
 *
 * Os mesmos portões da {@see OrdemAoLado} (pacote da Produção e `producao.access`), que confere de novo.
 */
final class OrdemEncontradaAoLado implements EncontraAoLado
{
    private const PREFIXO = '/^(?:(?:a|o)\s+)?(?:(?:op|os)(?:\b|(?=\d))|ordem\b(?:\s+de\s+produ[çc][ãa]o)?)?\s*(?:n(?:[º°.]|o\b)\s*)?#?\s*/iu';

    public function __construct(private readonly ModuleUtil $modulos) {}

    public function tipo(): string
    {
        return 'op';
    }

    public function comoPedir(): string
    {
        return 'op (OS por item da Produção, pelo número, como "OP 12", pela venda, como "a OP da venda 1164", ou pelo cliente)';
    }

    public function encontrar(Authorizable $usuario, int $businessId, string $pedido, int $limite): array
    {
        $pacote = $usuario->can('superadmin') || $this->modulos->hasThePermissionInSubscription($businessId, 'producao_module');
        if ($businessId <= 0 || $limite <= 0 || ! $pacote || ! $usuario->can('producao.access')) {
            return [];
        }
        $base = fn () => DB::table('pcp_ordens as po')
            ->leftJoin('transactions as t', fn ($j) => $j->on('t.id', '=', 'po.transaction_id')->on('t.business_id', '=', 'po.business_id'))
            ->leftJoin('contacts as c', fn ($j) => $j->on('c.id', '=', 't.contact_id')->on('c.business_id', '=', 'po.business_id'))
            ->where('po.business_id', $businessId)
            ->orderByDesc('po.id')
            ->limit($limite);
        $ids = fn ($q) => $q->pluck('po.id')->map(fn ($id) => (int) $id)->all();

        $resto = trim(preg_replace(self::PREFIXO, '', trim($pedido)) ?? '');
        if (preg_match('/^\d{1,10}$/', $resto) === 1) {
            return $ids($base()->where('po.id', (int) $resto));
        }
        if (preg_match('/^d[aoe]\s+(?:venda|pedido)\s+(?:n(?:[º°.]|o\b)\s*)?#?\s*([A-Za-z0-9\/-]{1,30})$/iu', $resto, $m) === 1) {
            return $ids($base()->where('t.invoice_no', $m[1]));
        }
        $nome = trim(preg_replace('/^d[oa]s?\s+/iu', '', $resto) ?? '');
        // Um código solto que não é o número da OP ("OP X12") não vira busca por nome.
        if (mb_strlen($nome) < 2 || (preg_match('/\d/', $nome) === 1 && preg_match('/^\S+$/u', $nome) === 1)) {
            return [];
        }
        $termo = '%'.addcslashes($nome, '%_\\').'%';

        return $ids($base()->where(fn ($q) => $q->where('c.name', 'like', $termo)->orWhere('c.supplier_business_name', 'like', $termo)));
    }
}

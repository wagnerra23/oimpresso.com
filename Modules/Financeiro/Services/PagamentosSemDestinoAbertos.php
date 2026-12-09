<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services;

use Illuminate\Support\Facades\DB;
use Modules\Financeiro\Models\PagamentoSemDestino;

/**
 * US-FIN-089 — leitura das pendências abertas de boleto pago sem título para baixar, para a tela
 * de Cobrança. Só lê: não baixa, não resolve.
 *
 * Tier 0: as três tabelas são filtradas pelo MESMO business_id recebido, inclusive nos joins
 * (uma cobrança ou título de outra empresa nunca empresta nome ou número).
 */
final class PagamentosSemDestinoAbertos
{
    public const LIMITE = 50;

    /**
     * @return array{qtd: int, total: float, itens: list<array<string, mixed>>}
     */
    public function listar(int $businessId): array
    {
        $base = DB::table('fin_pagamentos_sem_destino as p')
            ->where('p.business_id', $businessId)
            ->where('p.status', PagamentoSemDestino::STATUS_PENDENTE);

        $qtd = (clone $base)->count();
        // Soma em centavos inteiros para não acumular erro de float.
        $totalCentavos = (int) (clone $base)->sum(DB::raw('ROUND(p.valor_pago * 100)'));

        $itens = $base
            ->leftJoin('cobrancas as c', fn ($j) => $j->on('c.id', '=', 'p.cobranca_id')->where('c.business_id', $businessId))
            ->leftJoin('fin_titulos as t', fn ($j) => $j->on('t.id', '=', 'p.titulo_id')->where('t.business_id', $businessId))
            ->orderByDesc('p.paga_em')->orderByDesc('p.id')
            ->limit(self::LIMITE)
            ->get(['p.id', 'p.cobranca_id', 'p.titulo_id', 'p.motivo', 'p.valor_pago', 'p.paga_em',
                'c.payer_name', 't.numero as titulo_numero', 't.cliente_descricao'])
            ->map(fn ($r) => [
                'id'            => (int) $r->id,
                'cobranca_id'   => (int) $r->cobranca_id,
                'titulo_id'     => $r->titulo_id !== null ? (int) $r->titulo_id : null,
                'titulo_numero' => $r->titulo_numero,
                'cliente'       => $r->payer_name ?? $r->cliente_descricao,
                'motivo'        => $r->motivo,
                'valor_pago'    => round((float) $r->valor_pago, 2),
                'paga_em'       => (string) $r->paga_em,
            ])
            ->values()
            ->all();

        return ['qtd' => $qtd, 'total' => $totalCentavos / 100, 'itens' => $itens];
    }
}

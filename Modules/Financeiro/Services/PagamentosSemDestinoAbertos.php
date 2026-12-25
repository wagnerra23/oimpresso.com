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
        $totalCentavos = (int) (clone $base)->sum(DB::raw('ROUND(COALESCE(p.valor_restante, p.valor_pago) * 100)'));

        $itens = $base
            ->leftJoin('cobrancas as c', fn ($j) => $j->on('c.id', '=', 'p.cobranca_id')->where('c.business_id', $businessId))
            ->leftJoin('fin_titulos as t', fn ($j) => $j->on('t.id', '=', 'p.titulo_id')->where('t.business_id', $businessId))
            ->orderByDesc('p.paga_em')->orderByDesc('p.id')
            ->limit(self::LIMITE)
            ->get(['p.id', 'p.cobranca_id', 'p.titulo_id', 'p.motivo', 'p.valor_pago', 'p.valor_restante', 'p.paga_em',
                'c.payer_name', 't.numero as titulo_numero', 't.cliente_descricao', 't.vencimento as titulo_vencimento',
                't.status as titulo_status'])
            ->map(fn ($r) => [
                'id'            => (int) $r->id,
                'cobranca_id'   => $r->cobranca_id !== null ? (int) $r->cobranca_id : null,
                'titulo_id'     => $r->titulo_id !== null ? (int) $r->titulo_id : null,
                'titulo_numero' => $r->titulo_numero,
                'titulo_href'   => self::hrefDoTitulo($r),
                'cliente'       => $r->payer_name ?? $r->cliente_descricao,
                'motivo'        => $r->motivo,
                'valor_pago'    => round((float) $r->valor_pago, 2),
                // Quanto ainda falta destinar (baixar em outro título pode deixar sobra).
                'valor_restante' => round((float) ($r->valor_restante ?? $r->valor_pago), 2),
                // Sem conta resolvida na hora do aviso, ou boleto do sistema antigo (sem cobrança): a ação pede a conta.
                'precisa_conta' => $r->motivo === PagamentoSemDestino::MOTIVO_SEM_CONTA || $r->cobranca_id === null,
                'paga_em'       => (string) $r->paga_em,
            ])
            ->values()
            ->all();

        return ['qtd' => $qtd, 'total' => $totalCentavos / 100, 'itens' => $itens];
    }

    /**
     * Link para conferir o título na Visão Unificada, com os filtros que ela já aceita: busca pelo
     * número e o intervalo no vencimento dele (o período padrão é o mês corrente e esconderia
     * título de outro mês). Cancelado só aparece em Arquivados. Sem título, sem link.
     */
    private static function hrefDoTitulo(object $r): ?string
    {
        if ($r->titulo_numero === null || $r->titulo_vencimento === null) {
            return null;
        }
        $venc = substr((string) $r->titulo_vencimento, 0, 10);
        $q = ['busca' => $r->titulo_numero, 'data_campo' => 'vencimento', 'data_inicio' => $venc, 'data_fim' => $venc];
        if ($r->titulo_status === 'cancelado') {
            $q['arquivados'] = 1;
        }

        return '/financeiro/unificado?' . http_build_query($q);
    }
}

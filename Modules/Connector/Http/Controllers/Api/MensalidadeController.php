<?php

declare(strict_types=1);

namespace Modules\Connector\Http\Controllers\Api;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\RecurringBilling\Http\Middleware\RecurringBillingLiberado;
use Modules\RecurringBilling\Models\Invoice;
use Modules\RecurringBilling\Models\Subscription;
use Modules\RecurringBilling\Services\ContratoDaMensalidade;
use Modules\RecurringBilling\Services\FaturaEmAberto;
use Modules\RecurringBilling\Support\CicloDaAssinatura;

/**
 * @group Mensalidade
 *
 * @authenticated
 *
 * US-RB-079 — contratos e faturas para outro sistema ler, com os mesmos ids do aviso automático. Só leitura.
 * Tier 0: a empresa é a do dono do token, nunca a do pedido.
 */
class MensalidadeController extends ApiController
{
    /** Contratos, do mais novo para o mais antigo. Filtros: situacao, cliente_id, por_pagina (até 100). */
    public function contratos(Request $request, ContratoDaMensalidade $contratos): JsonResponse
    {
        $biz = $this->empresa('recurringbilling.access');
        $d = $request->validate(['situacao' => 'nullable|in:active,trialing,past_due,paused,canceled', 'cliente_id' => 'nullable|integer', 'por_pagina' => 'nullable|integer|min:1|max:100']);
        $p = Subscription::query()->where('business_id', $biz)->when($d['situacao'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->when($d['cliente_id'] ?? null, fn ($q, $c) => $q->where('contact_id', $c))->with('plan')->orderByDesc('id')->paginate((int) ($d['por_pagina'] ?? 25));

        return response()->json($p->through(fn (Subscription $s) => $this->contrato($s, $contratos)));
    }

    public function contratoUnico(int $id, ContratoDaMensalidade $contratos): JsonResponse
    {
        $biz = $this->empresa('recurringbilling.access');

        return response()->json(['data' => $this->contrato(Subscription::query()->where('business_id', $biz)->with('plan')->findOrFail($id), $contratos)]);
    }

    /** Faturas, do vencimento mais novo para o mais antigo. Filtros: situacao, contrato_id, de, ate, por_pagina (até 100). */
    public function faturas(Request $request): JsonResponse
    {
        $biz = $this->empresa('recurringbilling.invoices.view');
        $d = $request->validate(['situacao' => 'nullable|in:open,paid,overdue,canceled', 'contrato_id' => 'nullable|integer', 'de' => 'nullable|date_format:Y-m-d', 'ate' => 'nullable|date_format:Y-m-d', 'por_pagina' => 'nullable|integer|min:1|max:100']);
        $p = Invoice::query()->where('business_id', $biz)->when($d['situacao'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->when($d['contrato_id'] ?? null, fn ($q, $c) => $q->where('subscription_id', $c))->when($d['de'] ?? null, fn ($q, $v) => $q->whereDate('vencimento', '>=', $v))
            ->when($d['ate'] ?? null, fn ($q, $v) => $q->whereDate('vencimento', '<=', $v))->orderByDesc('vencimento')->orderByDesc('id')->paginate((int) ($d['por_pagina'] ?? 25));

        return response()->json($p->through($this->fatura(...)));
    }

    public function faturaUnica(int $id): JsonResponse
    {
        $biz = $this->empresa('recurringbilling.invoices.view');

        return response()->json(['data' => $this->fatura(Invoice::query()->where('business_id', $biz)->findOrFail($id))]);
    }

    private function empresa(string $permissao): int
    {
        $this->exigirPermissao($permissao);
        $biz = (int) auth()->user()->business_id;
        abort_unless(RecurringBillingLiberado::pacoteAtivo($biz), 403, 'O pacote desta empresa não inclui a mensalidade.');

        return $biz;
    }

    private function contrato(Subscription $s, ContratoDaMensalidade $contratos): array
    {
        return ['id' => (int) $s->id, 'cliente_id' => (int) $s->contact_id, 'plano_id' => $s->plan_id === null ? null : (int) $s->plan_id, 'plano' => $s->plan?->getAttribute('name'),
            'situacao' => $s->status, 'mensalidade' => number_format($contratos->mensalidade($s) / 100, 2, '.', ''), 'ciclo' => CicloDaAssinatura::de($s), 'licencas' => $s->licencas_contratadas,
            'inicio' => $s->start_date?->toDateString(), 'proxima_cobranca' => $s->next_due_date?->toDateString(), 'cancela_em' => $s->cancelar_em?->toDateString()];
    }

    private function fatura(Invoice $f): array
    {
        return ['id' => (int) $f->id, 'numero' => $f->numero_documento, 'contrato_id' => $f->subscription_id === null ? null : (int) $f->subscription_id, 'cliente_id' => (int) $f->contact_id,
            'vencimento' => $f->vencimento->toDateString(), 'total' => (string) $f->getRawOriginal('valor'), 'a_pagar' => number_format(FaturaEmAberto::devido($f) / 100, 2, '.', ''),
            'situacao' => $f->status, 'paga_em' => $f->pago_em === null ? null : \Illuminate\Support\Carbon::parse($f->pago_em)->toDateString(),
            'linhas' => array_map(fn (array $l) => ['descricao' => $l['descricao'], 'total' => number_format($l['centavos'] / 100, 2, '.', '')], (array) ($f->metadata['linhas'] ?? []))];
    }
}

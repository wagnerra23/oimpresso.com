<?php

declare(strict_types=1);

namespace Modules\RecurringBilling\Http\Controllers\Publico;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Inertia\Inertia;
use Inertia\Response;
use Modules\RecurringBilling\Http\Middleware\RecurringBillingLiberado;
use Modules\RecurringBilling\Models\Invoice;
use Modules\RecurringBilling\Models\Subscription;
use Modules\RecurringBilling\Models\SubscriptionEvent;
use Modules\RecurringBilling\Services\AssinaturaCobrancaService;
use Modules\RecurringBilling\Services\BoletoDaFatura;
use Modules\RecurringBilling\Services\ContratoDaMensalidade;
use Modules\RecurringBilling\Services\FaturaEmAberto;
use Modules\RecurringBilling\Services\FuncoesDaMensalidade;
use Modules\RecurringBilling\Support\CicloDaAssinatura;

/**
 * US-RB-074 — a página do cliente. Sem login: o link é assinado e vence em 30 dias. A assinatura cobre a empresa e o
 * cliente, então trocar um número no endereço invalida o link.
 *
 * Mostra só o que é do cliente e o que ele já recebe na fatura; nada de anotação, custo ou histórico interno. A única
 * coisa que ele muda é a forma de pagamento das próximas faturas.
 */
class PortalDaMensalidadeController extends Controller
{
    private const FORMAS = ['boleto' => 'Boleto', 'pix' => 'Pix', 'cartao' => 'Cartão'];

    public function __construct(private readonly FuncoesDaMensalidade $funcoes) {}

    public function show(Request $request, int $empresa, int $cliente, BoletoDaFatura $boletos, ContratoDaMensalidade $contratos): Response
    {
        if (! $this->vale($request, $empresa)) {
            return Inertia::render('RecurringBilling/Portal/Index', ['valido' => false]);
        }
        $subs = Subscription::query()->where('business_id', $empresa)->where('contact_id', $cliente)->where('status', '!=', 'canceled')->with('plan')->orderBy('id')->get();
        $faturas = Invoice::query()->where('business_id', $empresa)->where(fn ($q) => $q->where('contact_id', $cliente)->orWhereIn('subscription_id', $subs->modelKeys()))
            ->whereIn('status', ['open', 'overdue', 'paid'])->orderByDesc('vencimento')->limit(24)->get();
        // O boleto que já foi emitido aparece sempre: emitir é que depende das chaves de boleto da instalação.
        $pagaveis = $boletos->pagaveis($empresa, $faturas->whereIn('status', ['open', 'overdue'])->modelKeys());
        $hoje = Carbon::today()->toDateString();
        // A nota desta empresa ligada à fatura pela chave que a emissão gravou nela.
        $chaves = $faturas->mapWithKeys(fn (Invoice $f) => [(int) $f->id => (string) ($f->metadata['nfse_idempotency'] ?? '')])->filter();
        $notas = $chaves->isEmpty() ? collect() : DB::table('nfse_emissoes')->where('business_id', $empresa)->where('status', 'emitida')->whereIn('idempotency_key', $chaves->values()->all())
            ->whereNull('deleted_at')->get(['idempotency_key', 'numero', 'pdf_url'])->keyBy('idempotency_key');

        return Inertia::render('RecurringBilling/Portal/Index', [
            'valido' => true,
            'empresa' => (string) DB::table('business')->where('id', $empresa)->value('name'),
            'cliente' => (string) DB::table('contacts')->where('business_id', $empresa)->where('id', $cliente)->value('name'),
            'formas' => self::FORMAS,
            'acao' => URL::temporarySignedRoute('mensalidade.portal.forma', now()->addHours(2), ['empresa' => $empresa, 'cliente' => $cliente]),
            'contratos' => $subs->map(fn (Subscription $s) => ['id' => (int) $s->id, 'plano' => $s->plan?->name ?? 'Mensalidade', 'centavos' => $contratos->mensalidade($s), 'ciclo' => CicloDaAssinatura::de($s),
                'proxima' => $s->next_due_date?->toDateString(), 'licencas' => $s->licencas_contratadas, 'forma' => ['card' => 'cartao'][$s->payment_method] ?? $s->payment_method ?? 'boleto',
                'pausado' => $s->status === 'paused', 'ate' => $s->cancelar_em?->toDateString()])->all(),
            'faturas' => $faturas->map(fn (Invoice $f) => ['id' => (int) $f->id, 'numero' => $f->numero_documento, 'vencimento' => $f->vencimento->toDateString(), 'centavos' => FaturaEmAberto::devido($f),
                'situacao' => $f->status === 'paid' ? 'paga' : ($f->vencimento->toDateString() < $hoje ? 'vencida' : 'aberta'),
                'linhas' => array_map(fn ($l) => ['descricao' => $l['descricao'], 'centavos' => $l['centavos']], (array) ($f->metadata['linhas'] ?? [])),
                'nota' => ($n = $notas->get($chaves->get((int) $f->id))) !== null ? ['numero' => $n->numero, 'pdf' => str_starts_with((string) $n->pdf_url, 'https://') ? $n->pdf_url : null] : null,
                'boleto' => ($b = $pagaveis->get((int) $f->id)) !== null ? ['pdf' => $b->boleto_pdf_url, 'linha' => $b->linha_digitavel] : null])->all(),
        ]);
    }

    public function forma(Request $request, int $empresa, int $cliente, AssinaturaCobrancaService $cobrancas): RedirectResponse
    {
        abort_unless($this->vale($request, $empresa), 403, 'Link vencido.');
        $d = $request->validate(['contrato' => ['required', 'integer'], 'forma' => ['required', 'in:boleto,pix,cartao']]);
        $s = Subscription::query()->where('business_id', $empresa)->where('contact_id', $cliente)->findOrFail((int) $d['contrato']);
        $r = $cobrancas->atualizarCobrancaAssinatura($empresa, (int) $s->id, ['forma_pagamento' => $d['forma']]);
        if (! ($r['ok'] ?? false)) {
            return redirect()->back()->withErrors(['forma' => 'Não deu para trocar agora. Fale com a empresa.']);
        }
        if (($r['skipped'] ?? null) === null) {
            SubscriptionEvent::create(['business_id' => $empresa, 'subscription_id' => $s->id, 'kind' => SubscriptionEvent::KIND_STATUS, 'by_actor' => 'cliente',
                'body' => 'O cliente trocou a forma de pagamento para '.self::FORMAS[$d['forma']].'. Vale da próxima fatura.', 'occurred_at' => now()]);
        }

        return redirect()->back()->with('success', 'Pronto: a partir da próxima fatura, '.self::FORMAS[$d['forma']].'.');
    }

    private function vale(Request $request, int $empresa): bool
    {
        return $request->hasValidSignature() && $this->funcoes->ligada($empresa, 'portal') && RecurringBillingLiberado::pacoteAtivo($empresa);
    }
}

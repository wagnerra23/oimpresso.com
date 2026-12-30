<?php

namespace Modules\Financeiro\Services;

use App\CashRegister;
use App\Contracts\Financeiro\RecebeParcelaDoAcordo;
use App\Contracts\Financeiro\RecebimentoDeFora;
use App\Transaction;
use App\TransactionPayment;
use App\Util\OtelHelper;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Modules\Financeiro\Models\CaixaMovimento;
use Modules\Financeiro\Models\Concerns\BusinessScopeImpl;
use Modules\Financeiro\Models\ContaBancaria;
use Modules\Financeiro\Models\Titulo;
use Modules\Financeiro\Models\TituloBaixa;

/**
 * Sincroniza Titulo financeiro a partir de Transaction (core UltimatePOS).
 *
 * Origens suportadas:
 *  - 'venda'   — Transaction type='sell'     + payment_status in ('due','partial')
 *  - 'compra'  — Transaction type='purchase' + payment_status in ('due','partial')
 *  - 'despesa' — Transaction type='expense'  (Fase 5.5 deprecação legacy, 2026-05-21)
 *
 * Diferença EXPENSE vs SELL/PURCHASE no payment_status:
 *  - sell/purchase com payment_status='paid' → cancelarSeExistir (não vira título)
 *  - expense com payment_status='paid' → cria fin_titulo com status='quitado',
 *    valor_aberto=0 (Eliana DRE precisa ver despesa histórica paga ou não).
 *    Mesma filosofia do BridgeExpenseToTitulosCommand (Fase 5).
 *
 * Numeração: sequencial business-isolado com prefixo (R000001 receber / P000001 pagar),
 * gerado com lockForUpdate pra evitar dupla numeração em concorrência.
 *
 * Idempotencia: UNIQUE (business_id, origem, origem_id, parcela_numero) em
 * fin_titulos. Re-chamadas updateam, nao duplicam (TECH-0001).
 *
 * Onda 2 (2026-04-25): + suporte purchase + numeração R/P + baixa automática
 * via registrarPagamento/cancelarPagamento (TransactionPayment).
 * Fase 5.5 (2026-05-21): + suporte expense → Observer cobre novas expenses
 * automaticamente (F5 backfill cobre histórico via comando artisan).
 */
class TituloAutoService implements RecebeParcelaDoAcordo
{
    /** Mesmo valor de LancarPagamentoDaCobrancaNaVenda::PREFIXO_TITULO (PaymentGateway). */
    public const PREFIXO_PAGAMENTO_DO_BOLETO_DO_TITULO = 'PG-TIT-';

    /**
     * P-154 — venda bonificada (`transactions.sub_type`). Sai com nota de bonificação e baixa
     * estoque, mas não é cobrada: não nasce título a receber nem baixa de pagamento.
     */
    public const SUB_TYPE_BONIFICACAO = 'bonificacao';

    /** Chave de `metadata`: o vencimento que a origem (venda, compra, despesa) mandou na última sincronização. */
    private const VENCIMENTO_DA_ORIGEM = 'vencimento_da_origem';

    /** O mesmo, para o título que segue o plano de parcelas da venda. */
    public const VENCIMENTO_DO_PLANO = 'vencimento_do_plano';

    private const CAMPOS_DO_PRAZO = ['due_date', 'pay_term_number', 'pay_term_type', 'transaction_date'];

    /**
     * Cria ou atualiza Titulo a partir de Transaction (sell, purchase ou expense).
     * No-op se transaction não for sell/purchase/expense.
     * Para sell/purchase quitada no caixa (payment_status='paid'), cancela o título.
     * Para expense quitada, cria com status='quitado' (Eliana DRE precisa ver paga).
     *
     * Onda 2: este é o ponto de entrada canônico (renomeado de sincronizarDeVenda).
     * Fase 5.5: + type='expense'.
     */
    public function sincronizarDeTransacao(Transaction $tx): ?Titulo
    {
        return OtelHelper::spanBiz('financeiro.titulo_auto.sincronizar', function () use ($tx): ?Titulo {
            return $tx->type === 'purchase' && $this->temParcelasDaCompra($tx)
                ? app(\Modules\Financeiro\Services\Recursos\AlcadaDePagamento::class)->refazendoPlano((int) $tx->business_id, (int) $tx->id, fn () => $this->sincronizarDeTransacaoInternal($tx))
                : $this->sincronizarDeTransacaoInternal($tx);
        }, [
            'transaction_id' => $tx->id,
            'transaction_type' => $tx->type,
            'business_id' => $tx->business_id,
            'payment_status' => $tx->payment_status,
        ]);
    }

    private function sincronizarDeTransacaoInternal(Transaction $tx): ?Titulo
    {
        $tipo = match ($tx->type) {
            'sell' => 'receber',
            'purchase' => 'pagar',
            'expense' => 'pagar',
            'payroll' => $this->folhaViraConta($tx) ? 'pagar' : null,
            default => null,
        };

        if ($tipo === null) {
            return null;
        }

        // P-154 — bonificação não é cobrada. Venda que virou bonificação depois perde o título
        // pelo caminho de sempre (status cancelado, nunca delete).
        if ($this->ehBonificacao($tx)) {
            return $this->cancelarTituloDeBonificacao($tx);
        }

        // UC-FUNI-30 — orçamento e rascunho não são conta a receber: o cliente ainda não aprovou. A venda que volta a
        // rascunho perde o título em aberto; se o título já recebeu alguma baixa, fica como está (é dinheiro).
        if ($tx->type === 'sell' && $tx->status === 'draft') {
            $titulo = $this->tituloDaVendaSemBaixa($tx);

            return $titulo === null ? null : $this->cancelarSeExistir($tx, motivo: 'a venda voltou a orçamento ou rascunho');
        }

        // US-FIN-072 — título que recebeu baixa de RETENÇÃO da NFS-e. O aberto da venda parcial
        // já vem das baixas no caminho geral (US-FIN-073); o que este desvio ainda segura é a
        // venda PAGA: o caminho geral cancela o título ("quitada no caixa"), e aqui a retenção
        // é baixa de verdade, então o título tem de ficar QUITADO. Escopo: só títulos com o registro.
        if ($tx->type === 'sell' && ($marcado = $this->tituloComRetencaoNfse($tx)) !== null) {
            $marcado->valor_total = (float) $tx->final_total;
            $this->recalcularTitulo($marcado);

            return $marcado;
        }

        // UC-SH-19: o que o Financeiro recebeu ou dividiu não se refaz pelo total da venda (nem da compra ou da
        // despesa, US-FIN-096).
        if (empty($tx->cancelled_at) && ($recebido = $this->sincronizarRecebidoNoFinanceiro($tx)) !== null) {
            return $recebido;
        }

        // Filosofia divergente sell/purchase vs expense (Fase 5.5 2026-05-21):
        //  - sell/purchase com payment_status='paid' → cancelarSeExistir (não vira título;
        //    "pagou no caixa, não cria conta a receber/pagar pendente")
        //  - expense com payment_status='paid' → cria fin_titulo com status='quitado'
        //    pra Eliana ver DRE histórica (mesma regra do BridgeExpenseToTitulosCommand F5)
        if (! in_array($tx->type, ['expense', 'payroll'], true) && ! in_array($tx->payment_status, ['due', 'partial'], true)
            && ! $this->pagaQueFicaQuitada($tx)) {
            return $this->cancelarSeExistir($tx, motivo: 'transação quitada no caixa');
        }

        $origem = match ($tx->type) {
            'sell' => 'venda',
            'purchase' => 'compra',
            'expense' => 'despesa',
            'payroll' => 'folha',
        };

        $valorTotal = (float) $tx->final_total;

        $titulo = DB::transaction(function () use ($tx, $tipo, $origem, $valorTotal) {
            // SUPERADMIN: Observer Transaction sem session — business_id deduzido da Transaction recebida
            // Procura existente pra preservar `numero` (idempotente).
            $existing = Titulo::query()
                ->withoutGlobalScope(BusinessScopeImpl::class)
                ->where('business_id', $tx->business_id)
                ->where('origem', $origem)
                ->where('origem_id', $tx->id)
                ->whereNull('parcela_numero')
                ->first();

            $numero = $existing?->numero ?? $this->proximoNumero($tx->business_id, $tipo);

            // Valor em aberto (US-FIN-073):
            //  - expense: BRUTO − o que foi pago em Despesas − baixas do Financeiro (US-FIN-096). O pagamento da
            //    despesa não vira baixa (ADR 0482 D1), por isso as duas partes somam. Paga sem nenhum pagamento
            //    gravado (despesa antiga ou importada) segue quitada, como na Fase 5.5.
            //  - sell/purchase: BRUTO − BAIXAS do próprio título, a mesma conta do
            //    recalcularTitulo(). Antes lia `$tx->total_remaining_amount`, coluna que NÃO existe
            //    em `transactions` (BridgeExpenseToTitulosCommand:30) — o `?? final_total` sempre
            //    ganhava, e cada re-sincronização (o core faz save() do payment_status depois de
            //    cada pagamento) devolvia o aberto ao bruto, apagando os pagamentos já baixados.
            //    As baixas são escritas pelo TransactionPaymentObserver; ler delas não duplica nada.
            if ($tx->type === 'payroll') {
                // Folha: em aberto é o líquido menos o que já foi pago dela, inteira ou em partes.
                $valorAberto = max(0.0, round($valorTotal - (float) TransactionPayment::where('transaction_id', $tx->id)->sum('amount'), 2));
            } elseif ($tx->type === 'expense') {
                $baixado = $existing ? $valorTotal - $this->abertoPorBaixas((int) $existing->id, $valorTotal) : 0.0;
                $pagoEmDespesas = $this->pagoNaDespesa((int) $tx->id);
                $valorAberto = $tx->payment_status === 'paid' && $baixado + $pagoEmDespesas < 0.005
                    ? 0.0
                    : round(max(0.0, $valorTotal - $baixado - $pagoEmDespesas), 2);
            } else {
                $valorAberto = $existing
                    ? $this->abertoPorBaixas((int) $existing->id, $valorTotal)
                    : $valorTotal;
            }
            $valorPago = $valorTotal - $valorAberto;

            // Onda Edit 2026-05-18 — cross-link auto-pop em `cliente_descricao`.
            // Formato: "{ContactName} · #V-{txId}" (venda), "{ContactName} · #PC-{txId}" (compra),
            // "{ContactName} · #E-{txId}" (despesa, Fase 5.5).
            // FinCrossLinkify (frontend) parseia esses tokens e renderiza pills clicáveis
            // que roteiam pro Sells/Compras/Expenses de origem. Preserva edit manual do user:
            // se $existing já tem cliente_descricao preenchido, NÃO sobrescreve.
            $cliente = $tx->contact_id ? \App\Contact::find($tx->contact_id) : null;
            $contactName = $cliente?->name ?: ($cliente?->supplier_business_name ?: null);
            $crossLinkPrefix = match ($tx->type) {
                'sell' => 'V',
                'purchase' => 'PC',
                'expense' => 'E',
                'payroll' => 'F',
            };
            $crossLink = sprintf('#%s-%d', $crossLinkPrefix, $tx->id);
            $descricaoSugerida = $contactName ? "{$contactName} · {$crossLink}" : $crossLink;
            // Trocou o fornecedor (ou o cliente): o nome que o sistema escreveu acompanha, e quem aprova lê o certo. O escrito à mão fica.
            $nomeDoSistema = $existing && (int) $existing->cliente_id !== (int) $tx->contact_id && str_ends_with((string) $existing->cliente_descricao, $crossLink)
                && app(\Modules\Financeiro\Services\Recursos\RecursosDoFinanceiro::class)->ligado((int) $tx->business_id, 'pessoa_da_origem');
            $clienteDescricaoFinal = ($existing && ! empty($existing->cliente_descricao) && ! $nomeDoSistema)
                ? $existing->cliente_descricao
                : $descricaoSugerida;

            $vencimento = $this->calcularVencimento($tx);

            // SUPERADMIN: idem Observer — updateOrCreate com business_id da Transaction
            return Titulo::query()
                ->withoutGlobalScope(BusinessScopeImpl::class)
                ->updateOrCreate(
                    [
                        'business_id' => $tx->business_id,
                        'origem' => $origem,
                        'origem_id' => $tx->id,
                        'parcela_numero' => null,
                    ],
                    [
                        'numero' => $numero,
                        'tipo' => $tipo,
                        'status' => $valorAberto > 0 ? ($valorPago > 0 ? 'parcial' : 'aberto') : 'quitado',
                        'cliente_id' => $tx->contact_id,
                        'cliente_descricao' => $clienteDescricaoFinal,
                        'valor_total' => $valorTotal,
                        'valor_aberto' => $valorAberto,
                        'moeda' => 'BRL',
                        'emissao' => Carbon::parse($tx->transaction_date, config('app.timezone'))->toDateString(),
                        'vencimento' => $this->vencimentoQueVale($existing, $vencimento, $tx->wasChanged(self::CAMPOS_DO_PRAZO)),
                        'competencia_mes' => Carbon::parse($tx->transaction_date, config('app.timezone'))->format('Y-m'),
                        'observacoes' => $tx->additional_notes,
                        'created_by' => $tx->created_by,
                        'metadata' => [
                            'auto_created' => true,
                            'transaction_invoice_no' => $tx->invoice_no,
                            'cross_link' => $crossLink,
                            self::VENCIMENTO_DA_ORIGEM => $vencimento,
                            // PAGO_ATE: até que dia a multa e os juros foram recebidos (UC-VLOJ-591). Regravar a venda não apaga.
                        ] + array_intersect_key((array) ($existing->metadata ?? []), [self::VENCIMENTO_DO_PLANO => true, \App\Services\Loja\AcrescimoPorAtraso::PAGO_ATE => true]),
                    ]
                );
        });

        // UC-FUNI-26: a compra mudou de valor depois do sim — a aprovação antiga não vale. Na compra em parcelas o
        // valor cheio é só um passo até o da 1ª parcela: quem compara é o plano, logo abaixo.
        $comParcelas = $tx->type === 'purchase' && $this->temParcelasDaCompra($tx);
        $valorAntes = $comParcelas && ! $titulo->wasRecentlyCreated ? ($titulo->getPrevious()['valor_total'] ?? $titulo->valor_total) : null;
        if (! $comParcelas && $titulo->wasChanged('valor_total')) {
            $titulo->derrubarAprovacao();
            $titulo->save();
        }

        // D2: o título da venda/compra paga nasce em aberto e QUITA pelas baixas dos pagamentos.
        // O pagamento pode ter sido gravado antes de o título existir (o observer dele achou a
        // venda "quitada no caixa" e não baixou nada), então baixa aqui os que faltam. Idempotente:
        // registrarPagamento devolve a baixa ativa do pagamento se ela já existe.
        // UC-FJV-04: o mesmo vale para a venda/compra a receber ou parcial. Ao gravar a venda com
        // uma parte paga, o core cria a transação com `payment_status` vazio (nenhum título), grava
        // o pagamento (o observer não acha título e não baixa nada) e só então marca `partial`, que
        // cria o título com o bruto em aberto. Sem este replay o pago da hora ficava fora do título.
        if ($this->pagaQueFicaQuitada($tx)) {
            TransactionPayment::query()
                ->where('transaction_id', $tx->id)
                ->where('business_id', $tx->business_id)
                ->orderBy('id')
                ->get()
                ->each(fn (TransactionPayment $tp) => $this->registrarPagamento($tp));

            $titulo = $titulo->fresh() ?? $titulo;
        } elseif ($this->baixasQueFaltam($tx, aplicar: true) !== null) {
            $titulo = $titulo->fresh() ?? $titulo;
        }

        // UC-V436: venda da V3 com plano de parcelas — um título por parcela. Sem plano, no-op.
        // Depois do replay acima, de propósito: o pago da hora tem de caber no bruto do título
        // (UC-FJV-04) e só então o plano reparte o resto. Antes dele, o pai já reduzido à 1ª
        // parcela recusaria um pagamento maior que ela ("não cabe") e o dinheiro ficaria fora.
        if ($tx->type === 'sell' || $comParcelas) {
            $titulo = $this->aplicarPlanoDeParcelas($tx, $titulo);
        }
        if ($valorAntes !== null && abs((float) $valorAntes - (float) $titulo->valor_total) > 0.005) {
            $titulo->derrubarAprovacao();
            $titulo->save();
        }

        return $titulo;
    }

    /**
     * Folha final vira conta a pagar (origem `folha`) só na empresa que ligou o Resumo para o contador:
     * nas outras, nada muda no Financeiro. Folha em rascunho ainda não é dívida.
     */
    private function folhaViraConta(Transaction $tx): bool
    {
        return $tx->getAttribute('type') === 'payroll' && $tx->status === 'final'
            && app(\App\Services\Gestao\FuncoesDaGestao::class)->ligada((int) $tx->business_id, 'folha');
    }

    /** A compra tem plano de parcelas gravado, ou parcelas que sobraram de um plano apagado. */
    private function temParcelasDaCompra(Transaction $tx): bool
    {
        // SUPERADMIN: Observer sem session — parcelas pelo business_id da Transaction
        return \App\Services\Sells\PlanoDeParcelasDaVenda::daVenda((int) $tx->business_id, (int) $tx->id) !== []
            || Titulo::query()->withoutGlobalScope(BusinessScopeImpl::class)->where('business_id', $tx->business_id)
                ->where('origem', 'compra')->where('origem_id', $tx->id)->whereNotNull('parcela_numero')->where('status', '!=', 'cancelado')->exists();
    }

    /** Título vivo da venda, só se nem ele nem as parcelas têm baixa. */
    private function tituloDaVendaSemBaixa(Transaction $tx): ?Titulo
    {
        // SUPERADMIN: Observer sem session — business_id da Transaction recebida
        $titulos = Titulo::query()
            ->withoutGlobalScope(BusinessScopeImpl::class)
            ->where('business_id', $tx->business_id)
            ->where('origem', 'venda')
            ->where('origem_id', $tx->id)
            ->where('status', '!=', 'cancelado')
            ->get();
        if ($titulos->isEmpty() || TituloBaixa::query()
            ->withoutGlobalScope(BusinessScopeImpl::class)
            ->where('business_id', $tx->business_id)
            ->whereIn('titulo_id', $titulos->pluck('id'))
            ->exists()) {
            return null;
        }

        return $titulos->firstWhere('parcela_numero', null);
    }

    /**
     * Alias compatibilidade — TransactionObserver chama esse nome.
     * Cobre sell e purchase (delegação direta).
     *
     * @deprecated Use sincronizarDeTransacao(). Mantido pra não quebrar Observer + tests.
     */
    public function sincronizarDeVenda(Transaction $tx): ?Titulo
    {
        return $this->sincronizarDeTransacao($tx);
    }

    /**
     * Cancela titulo da transação se existir (nao deleta — append-only por
     * TECH-0002). No-op se nao existir.
     */
    public function cancelarSeExistir(Transaction $tx, string $motivo = ''): ?Titulo
    {
        $origem = match ($tx->type) {
            'sell' => 'venda',
            'purchase' => 'compra',
            'expense' => 'despesa',
            'payroll' => 'folha',
            default => null,
        };

        if ($origem === null) {
            return null;
        }

        // SUPERADMIN: Observer Transaction cancelarSeExistir — business_id da Transaction recebida
        $titulo = Titulo::query()
            ->withoutGlobalScope(BusinessScopeImpl::class)
            ->where('business_id', $tx->business_id)
            ->where('origem', $origem)
            ->where('origem_id', $tx->id)
            ->whereNull('parcela_numero')
            ->first();

        if (! $titulo) {
            return null;
        }

        $titulo->status = 'cancelado';
        $titulo->observacoes = trim(($titulo->observacoes ?? '')."\nCancelado: {$motivo}");
        $titulo->save();

        // UC-V436: as parcelas 2..N do plano da venda (e da compra) seguem o título dela (mesma regra, mesmo motivo).
        if (in_array($tx->getAttribute('type'), ['sell', 'purchase'], true)) {
            // SUPERADMIN: Observer sem session — parcelas do plano pelo business_id da Transaction
            Titulo::query()
                ->withoutGlobalScope(BusinessScopeImpl::class)
                ->where('business_id', $tx->business_id)
                ->where('origem', $origem)
                ->where('origem_id', $tx->id)
                ->whereNotNull('parcela_numero')
                ->where('titulo_pai_id', $titulo->id)
                ->where('status', '!=', 'cancelado')
                ->get()
                ->each(function (Titulo $p) use ($motivo): void {
                    $p->status = 'cancelado';
                    $p->observacoes = trim(($p->observacoes ?? '')."\nCancelado: {$motivo}");
                    $p->save();
                });
        }

        return $titulo;
    }

    /**
     * Plano de parcelas da Venda V3 (UC-V436) → um título por parcela.
     *
     * O título da venda (`parcela_numero` nulo) continua sendo o que todo o resto do Financeiro acha
     * (baixas dos pagamentos, cancelamento, retenção): ele leva o pago na venda + a 1ª parcela, com o
     * vencimento, a forma e a conta dela. As parcelas 2..N são títulos filhos (`titulo_pai_id`), com
     * `parcela_numero`/`parcela_total`, da mesma origem — e a devolução e o recebimento da venda já
     * os leem (`titulosDaVenda`, `RecebimentoDaVenda`).
     *
     * ⚠️ TIER 0 — VALOR. Recalculado do zero a cada chamada, em centavos, e a soma dos títulos vivos
     * é sempre o total da venda (o mesmo dinheiro nunca fica em dois títulos):
     *  - pagamento que chega DEPOIS (na tela da venda ou baixa direta no título da venda) quita o
     *    título da venda e o que passar dele abate as parcelas seguintes, na ordem, sem perder os
     *    vencimentos (revisão do [L] no #12891);
     *  - parcela que já recebeu baixa é fixa: não é reescrita, não é cancelada, não recebe abate;
     *  - se o TOTAL da venda mudar (`total_da_venda` do plano ≠ `final_total`), o plano deixa de
     *    valer: as parcelas sem baixa são canceladas e o título da venda fica com o total menos o
     *    que as parcelas com baixa já levam;
     *  - a parte já recebida que o Financeiro separou em outro lançamento (baixa em partes) conta na parcela
     *    de onde saiu: sem isso o pedaço voltava ao aberto e era cobrado de novo (UC-VLOJ-134 e 135).
     *
     * A compra em parcelas (chave `parcelas_na_compra`) usa a mesma conta, com títulos a pagar.
     */
    private function aplicarPlanoDeParcelas(Transaction $tx, ?Titulo $titulo): ?Titulo
    {
        // Título da venda cancelado (venda cancelada/excluída): o plano não ressuscita parcelas.
        if ($titulo === null || $titulo->status === 'cancelado' || ! class_exists(\App\Services\Sells\PlanoDeParcelasDaVenda::class)) {
            return $titulo;
        }
        $bizId = (int) $tx->business_id;
        $plano = \App\Services\Sells\PlanoDeParcelasDaVenda::daVenda($bizId, (int) $tx->id);
        if ($plano === [] && $tx->type !== 'purchase') {
            return $titulo;
        }

        $cent = fn (mixed $v) => (int) round(((float) $v) * 100);
        $reais = fn (int $c) => sprintf('%d.%02d', intdiv($c, 100), $c % 100);

        [$origem, $tipo] = $tx->type === 'purchase' ? ['compra', 'pagar'] : ['venda', 'receber'];

        // SUPERADMIN: Observer sem session — filhos do plano pelo business_id da Transaction
        $filhos = Titulo::query()
            ->withoutGlobalScope(BusinessScopeImpl::class)
            ->where('business_id', $bizId)
            ->where('origem', $origem)
            ->where('origem_id', $tx->id)
            ->whereNotNull('parcela_numero')
            ->where('titulo_pai_id', $titulo->id)
            ->get()
            ->keyBy(fn (Titulo $t) => (int) $t->parcela_numero);
        // SUPERADMIN: Observer sem session — baixas pelo titulo_id (biz preservado pela FK Titulo)
        $baixas = fn (Titulo $t) => TituloBaixa::query()->withoutGlobalScope(BusinessScopeImpl::class)->where('titulo_id', $t->id);
        $temBaixa = fn (Titulo $t) => $baixas($t)->exists();
        $fixos = $filhos->filter(fn (Titulo $t) => $t->status !== 'cancelado' && $temBaixa($t));
        $somaFixos = $fixos->sum(fn (Titulo $t) => $cent($t->valor_total));
        // US-FIN-096: a baixa em partes separa um pedaço da parcela num título novo. O pedaço já é dinheiro recebido (ou
        // o restante a receber): sai do valor da parcela, senão o plano a devolveria ao cheio e ele seria cobrado de novo.
        $separado = fn (Titulo $t): int => (int) $this->nascidosDe($bizId, (int) $t->id)->sum(fn (Titulo $f) => $cent($f->valor_total));
        $separadoDoPai = $separado($titulo);
        // Vale também para a parcela cancelada: o pedaço dela segue vivo e não volta ao título da venda (UC-VLOJ-134).
        $separadoDaParcela = $filhos->map($separado);
        $somaSeparada = $separadoDoPai + (int) $separadoDaParcela->sum();
        $cancelar = function (Titulo $t, string $motivo) use ($temBaixa): void {
            if ($t->status !== 'cancelado' && ! $temBaixa($t)) {
                $t->status = 'cancelado';
                $t->observacoes = trim(($t->observacoes ?? '') . "\nCancelado: {$motivo}");
                $t->save();
            }
        };

        $total = $cent($tx->final_total);
        $n = count($plano);
        $primeira = $plano[0] ?? null;

        if ($primeira === null || $total !== (int) $primeira['total']) {
            Log::warning('financeiro.plano_parcelas.total_mudou', [
                'business_id' => $bizId, 'transaction_id' => (int) $tx->id,
                'total' => $total, 'total_do_plano' => (int) ($primeira['total'] ?? 0), 'parcelas_com_baixa' => $somaFixos,
            ]);
            $filhos->each(fn (Titulo $t) => $cancelar($t, $primeira === null ? 'a compra deixou de ter parcelas'
                : "o total da {$origem} mudou depois do plano de parcelas"));
            $titulo->valor_total = $reais(max(0, $total - $somaFixos - $somaSeparada));
            $this->recalcularTitulo($titulo);

            return $titulo->fresh() ?? $titulo;
        }

        // Pago na hora da venda = total − plano (o PlanoDeParcelasDaVenda só grava plano que fecha).
        $alvoDoPai = ($total - array_sum(array_column($plano, 'centavos'))) + (int) $primeira['centavos'] - $separadoDoPai;
        $excesso = max(0, $cent($baixas($titulo)->sum('valor_baixa')) - $alvoDoPai);

        $abertas = [];
        foreach (array_slice($plano, 1) as $p) {
            $k = (int) $p['numero'];
            if ($fixos->has($k)) {
                continue; // dinheiro já baixado nesta parcela: não reescreve nem abate
            }
            $falta = max(0, (int) $p['centavos'] - (int) ($separadoDaParcela[$k] ?? 0));
            $abate = min($falta, $excesso);
            $excesso -= $abate;
            $abertas[$k] = ['p' => $p, 'valor' => $falta - $abate];
        }

        // O título da venda fica com o que as parcelas não levam: soma dos vivos = total da venda.
        $titulo->fill([
            'valor_total' => $reais(max(0, $total - $somaFixos - $somaSeparada - array_sum(array_column($abertas, 'valor')))),
            'forma_pagamento' => $primeira['forma'],
            'conta_bancaria_id' => $primeira['conta'],
        ] + $this->vencimentoDaParcela($titulo, (string) $primeira['vencimento']));
        $this->recalcularTitulo($titulo);

        foreach ($abertas as $k => ['p' => $p, 'valor' => $valor]) {
            $filho = $filhos->get($k);
            if ($valor === 0) {
                if ($filho !== null) {
                    $cancelar($filho, "parcela paga pela {$origem}");
                }

                continue;
            }
            $dados = [
                'valor_total' => $reais($valor),
                'forma_pagamento' => $p['forma'],
                'conta_bancaria_id' => $p['conta'],
                'parcela_total' => $n,
            ];
            if ($filho === null) {
                $filho = new Titulo();
                $filho->fill($dados + [
                    'vencimento' => $p['vencimento'],
                    'business_id' => $bizId,
                    'numero' => $this->proximoNumero($bizId, $tipo),
                    'tipo' => $tipo,
                    'status' => 'aberto',
                    'cliente_id' => $titulo->cliente_id,
                    'cliente_descricao' => $titulo->cliente_descricao,
                    'valor_aberto' => $reais($valor),
                    'moeda' => 'BRL',
                    'emissao' => $titulo->emissao,
                    'competencia_mes' => $titulo->competencia_mes,
                    'origem' => $origem,
                    'origem_id' => (int) $tx->id,
                    'parcela_numero' => $k,
                    'titulo_pai_id' => (int) $titulo->id,
                    'created_by' => $tx->created_by,
                    'metadata' => ['auto_created' => true, 'plano_de_parcelas' => true,
                        'cross_link' => ($titulo->metadata['cross_link'] ?? null),
                        self::VENCIMENTO_DO_PLANO => $p['vencimento']],
                ]);
                $filho->save();

                continue;
            }
            if ($cent($filho->valor_total) !== $valor) {
                $filho->derrubarAprovacao(); // UC-FUNI-26: o sim era para o outro valor
            }
            if ($filho->status === 'cancelado') {
                // Volta a valer (parcelas refeitas): a nota de cancelamento não fica no lançamento vivo.
                $filho->observacoes = trim((string) preg_replace('/^Cancelado: .*$/m', '', (string) $filho->observacoes)) ?: null;
            }
            $filho->fill($dados + ['status' => 'aberto'] + $this->vencimentoDaParcela($filho, (string) $p['vencimento']));
            $this->recalcularTitulo($filho);
        }

        // Plano encolheu: a parcela que saiu do plano não fica devendo.
        $filhos->filter(fn (Titulo $t, int $k) => $k > $n)
            ->each(fn (Titulo $t) => $cancelar($t, "parcela saiu do plano da {$origem}"));

        return $titulo->fresh() ?? $titulo;
    }

    /**
     * Depois de baixa ou estorno de pagamento no título da venda, refaz o plano de parcelas (o que
     * passou do título da venda abate as parcelas). Sem plano, no-op. A ordem entre este observer e o
     * do `payment_status` da venda não é garantida, então os dois chamam.
     */
    private function reaplicarPlanoDepoisDaBaixa(?Titulo $titulo): void
    {
        if ($titulo === null || ! in_array($titulo->origem, ['venda', 'compra'], true) || $titulo->parcela_numero !== null) {
            return;
        }
        $tx = Transaction::find((int) $titulo->origem_id);
        if ($tx !== null && ($tx->type === 'sell' || $this->temParcelasDaCompra($tx)) && (int) $tx->business_id === (int) $titulo->business_id) {
            $this->aplicarPlanoDeParcelas($tx, $titulo);
        }
    }

    /**
     * Venda (compra ou despesa, US-FIN-096) com baixa em partes, agrupada, ou paga por recebimento do Financeiro (baixa sem `transaction_payment_id`): a soma do
     * título com os que nasceram dele já é o total da venda. Devolver o título ao total cheio contaria a parte separada
     * duas vezes, e cancelá-lo ("quitada no caixa") sumiria com o recebimento. Aqui só entram o prazo novo, a diferença
     * se o total da venda mudou e os pagamentos do núcleo ainda sem baixa. null = segue a regra de sempre.
     */
    private function sincronizarRecebidoNoFinanceiro(Transaction $tx): ?Titulo
    {
        // SUPERADMIN: Observer Transaction sem session — título da venda pelo business_id dela
        $titulo = Titulo::query()->withoutGlobalScope(BusinessScopeImpl::class)
            ->where('business_id', $tx->business_id)->where('origem', $this->origemDe($tx))->where('origem_id', $tx->id)
            ->whereNull('parcela_numero')->where('status', '!=', 'cancelado')->first();
        if ($titulo === null) {
            return null;
        }
        $divididos = $this->nascidosDe((int) $tx->business_id, (int) $titulo->id);
        if ($divididos->isEmpty() && ! ($tx->payment_status === 'paid' && $this->temRecebimentoDoFinanceiro($titulo))) {
            return null;
        }

        $emAberto = in_array($tx->payment_status, ['due', 'partial'], true);
        if ($emAberto && $titulo->status !== 'quitado') {
            $vencimento = $this->calcularVencimento($tx);
            $titulo->fill(['vencimento' => $this->vencimentoQueVale($titulo, $vencimento, $tx->wasChanged(self::CAMPOS_DO_PRAZO)),
                'metadata' => array_merge((array) $titulo->metadata, [self::VENCIMENTO_DA_ORIGEM => $vencimento])]);
        }
        if ($tx->wasChanged('final_total')) {
            $titulo->valor_total = max(0.0, round((float) $titulo->valor_total + (float) $tx->final_total - (float) $tx->getOriginal('final_total'), 2));
        }
        $this->recalcularTitulo($titulo);
        if ($tx->type === 'expense') {
            // O pago em Despesas que não coube neste título abate o restante que a baixa em partes separou.
            $divididos->each(fn (Titulo $t) => $this->recalcularTitulo($t));
        }
        if ($emAberto) {
            $this->baixasQueFaltam($tx, aplicar: true);
        }

        return $titulo->fresh() ?? $titulo;
    }

    private function origemDe(Transaction $tx): string
    {
        return ['purchase' => 'compra', 'expense' => 'despesa'][(string) $tx->getAttribute('type')] ?? 'venda';
    }

    /**
     * US-FIN-096: o vencimento trocado à mão no Financeiro fica, até o prazo mudar na origem. Compara com o que a origem
     * mandou da última vez; o título de antes desta regra não tem isso guardado e só muda se o prazo mudou agora.
     */
    private function vencimentoQueVale(?Titulo $titulo, string $daOrigem, bool $prazoMudou): string
    {
        if ($titulo === null || $titulo->status === 'cancelado') {
            return $daOrigem;
        }
        $antes = $titulo->metadata[self::VENCIMENTO_DA_ORIGEM] ?? null;

        return ($antes === null ? $prazoMudou : $antes !== $daOrigem) ? $daOrigem : $titulo->vencimento->toDateString();
    }

    /** @return array{vencimento: string, metadata: array<string, mixed>} o mesmo, para a parcela do plano da venda */
    private function vencimentoDaParcela(Titulo $titulo, string $doPlano): array
    {
        $meta = (array) $titulo->metadata;
        $vale = ($meta[self::VENCIMENTO_DO_PLANO] ?? null) === $doPlano ? $titulo->vencimento->toDateString() : $doPlano;

        return ['vencimento' => $vale, 'metadata' => array_merge($meta, [self::VENCIMENTO_DO_PLANO => $doPlano])];
    }

    /**
     * Baixa dada por uma pessoa no Financeiro. O boleto do título pago no banco (`cobranca_id`) fica de fora: ele também
     * lança o pagamento na venda, e o destino do título da venda paga ali é a chave D2 da empresa (ADR 0482).
     * US-FIN-096: a conta agrupada também: o dinheiro entrou na parcela do agrupamento.
     */
    private function temRecebimentoDoFinanceiro(Titulo $titulo): bool
    {
        return (float) DB::table('fin_titulo_baixas')->where('business_id', $titulo->business_id)->where('titulo_id', $titulo->id)
            ->whereNull('transaction_payment_id')->whereNull('cobranca_id')->whereNotIn('meio_pagamento', TituloBaixa::MEIOS_SEM_CAIXA)->sum('valor_baixa') > 0.005
            || app(AgrupamentoDeTitulos::class)->doTitulo((int) $titulo->business_id, (int) $titulo->id) !== null;
    }

    /** Pago na tela de Despesas (líquido de troco). Não vira baixa (ADR 0482 D1). */
    private function pagoNaDespesa(int $transactionId): float
    {
        return (float) TransactionPayment::query()->where('transaction_id', $transactionId)
            ->selectRaw('COALESCE(SUM(IF(is_return = 1, -1 * amount, amount)), 0) AS pago')->value('pago');
    }

    /**
     * Quanto do pago em Despesas cabe neste título. Vai primeiro ao título da despesa e o que sobra ao restante que a
     * baixa em partes separou, na ordem; cada título calcula a sua parte sozinho, e a soma nunca passa do pago.
     */
    private function parteDaDespesaPaga(Titulo $titulo): float
    {
        $raiz = $titulo;
        for ($nivel = 0; $nivel < 12 && $raiz !== null && $raiz->origem === 'manual' && $raiz->titulo_pai_id; $nivel++) {
            // SUPERADMIN: Observer sem session — pai pelo business_id do próprio título
            $raiz = Titulo::query()->withoutGlobalScope(BusinessScopeImpl::class)
                ->where('business_id', $titulo->business_id)->find($raiz->titulo_pai_id);
        }
        if ($raiz === null || $raiz->origem !== 'despesa' || ! $raiz->origem_id) {
            return 0.0;
        }
        $pago = $this->pagoNaDespesa((int) $raiz->origem_id);
        foreach (collect([$raiz])->concat($pago > 0 ? $this->nascidosDe((int) $raiz->business_id, (int) $raiz->id) : []) as $t) {
            $ehEste = (int) $t->id === (int) $titulo->id;
            $cabe = min($pago, $this->abertoPorBaixas((int) $t->id, (float) ($ehEste ? $titulo->valor_total : $t->valor_total)));
            if ($ehEste) {
                return max(0.0, $cabe);
            }
            $pago -= $cabe;
        }

        return 0.0;
    }

    /**
     * Títulos vivos que nasceram deste numa baixa em partes, em qualquer nível, do mais antigo ao mais novo. As parcelas
     * do plano da venda também têm `titulo_pai_id`, mas são `origem = venda` e ficam de fora.
     *
     * @return \Illuminate\Support\Collection<int, Titulo>
     */
    private function nascidosDe(int $businessId, int $tituloId): \Illuminate\Support\Collection
    {
        $todos = collect();
        $fronteira = [$tituloId];
        for ($nivel = 0; $nivel < 12 && $fronteira !== []; $nivel++) {
            // SUPERADMIN: Observer sem session — filhos pelo business_id recebido
            $filhos = Titulo::query()->withoutGlobalScope(BusinessScopeImpl::class)->where('business_id', $businessId)
                ->whereIn('titulo_pai_id', $fronteira)->where('origem', 'manual')->where('status', '!=', 'cancelado')->orderBy('id')->get();
            $fronteira = $filhos->pluck('id')->diff($todos->pluck('id'))->values()->all();
            $todos = $todos->concat($filhos->whereIn('id', $fronteira));
        }

        return $todos;
    }

    /** Status da `transactions` (core), não do título — mesma convenção do SimuladorRegrasDre. */
    private const VENDA_FINAL = 'final';

    private const COMPRA_RECEBIDA = 'received';

    /**
     * ADR 0482 D2 — "pagar não desfaz a venda". Com a chave ligada NA EMPRESA, venda final ou
     * compra recebida, paga e não desfeita segue o caminho geral: o título nasce (ou é reaberto)
     * e o status sai das baixas, que o TransactionPaymentObserver grava — termina QUITADO.
     * Chave desligada = comportamento antigo (cancela), byte a byte.
     */
    private function pagaQueFicaQuitada(Transaction $tx): bool
    {
        if ($tx->payment_status !== 'paid' || ! empty($tx->cancelled_at)) {
            return false;
        }

        $efetiva = ($tx->type === 'sell' && $tx->status === self::VENDA_FINAL)
            || ($tx->type === 'purchase' && $tx->status === self::COMPRA_RECEBIDA);

        return $efetiva && RegrasDreDaEmpresa::ativa((int) $tx->business_id, 'd2');
    }

    /**
     * Venda/compra efetiva ainda a receber (ou a pagar), com título vivo: os pagamentos que já
     * existem têm de estar baixados nele. Despesa fica de fora (regra própria, Fase 5.5).
     */
    private function aReceberComTituloEfetivo(Transaction $tx, ?Titulo $titulo): bool
    {
        if ($titulo === null || ! in_array($titulo->status, ['aberto', 'parcial'], true) || ! empty($tx->cancelled_at)) {
            return false;
        }

        if (! in_array($tx->payment_status, ['due', 'partial'], true)) {
            return false;
        }

        return ($tx->type === 'sell' && $tx->status === self::VENDA_FINAL)
            || ($tx->type === 'purchase' && $tx->status === self::COMPRA_RECEBIDA);
    }

    /**
     * UC-FJV-04/06 — plano (e, com $aplicar, a execução) das baixas que faltam numa venda/compra a
     * receber: os pagamentos sem baixa, um a um, só enquanto cabem no aberto do título. O título pode
     * ter sido baixado por outro caminho sem vínculo com o pagamento (compensação de devolução, baixa
     * manual); baixar o pagamento por cima contaria o mesmo dinheiro duas vezes, no título e no caixa.
     * O que não cabe fica registrado para conferência. Sem $aplicar nada é gravado (simulação do
     * comando `financeiro:baixar-pagamentos-sem-baixa`). Null quando a transação não se aplica.
     *
     * @return array{titulo_id: int, aberto_antes: float, aberto_depois: float, itens: list<array{tp_id: int, valor: float, acao: string}>}|null
     */
    public function baixasQueFaltam(Transaction $tx, bool $aplicar): ?array
    {
        // SUPERADMIN: Observer/comando sem session — título pelo business_id da Transaction
        $titulo = Titulo::query()
            ->withoutGlobalScope(BusinessScopeImpl::class)
            ->where('business_id', $tx->business_id)
            ->where('origem', $tx->type === 'purchase' ? 'compra' : 'venda')
            ->where('origem_id', $tx->id)
            ->whereNull('parcela_numero')
            ->first();

        if (! $this->aReceberComTituloEfetivo($tx, $titulo)) {
            return null;
        }

        $centavos = fn ($v) => (int) round(((float) $v) * 100);
        $abertoAntes = $centavos($titulo->valor_aberto);
        $aberto = $abertoAntes;
        $itens = [];

        $pagamentos = TransactionPayment::query()
            ->where('transaction_id', $tx->id)
            ->where('business_id', $tx->business_id)
            // US-FIN-096: o troco primeiro. O que cabe no título é o pagamento já sem ele.
            ->orderByDesc('is_return')
            ->orderBy('id')
            ->get();

        foreach ($pagamentos as $tp) {
            $valor = $centavos($tp->amount);
            if (str_starts_with((string) $tp->transaction_no, self::PREFIXO_PAGAMENTO_DO_BOLETO_DO_TITULO)
                || $this->baixaAtivaPorTp((int) $tx->business_id, $tp) !== null) {
                continue;
            }

            // Pagamento zerado não é dinheiro: baixa e entrada no caixa de 0,00 só poluiriam o extrato.
            if ($valor <= 0) {
                $itens[] = ['tp_id' => (int) $tp->id, 'valor' => $valor / 100, 'acao' => 'zerado'];

                continue;
            }

            if ((int) $tp->is_return === 1) {
                $itens[] = ['tp_id' => (int) $tp->id, 'valor' => -$valor / 100, 'acao' => 'baixar'];
                $aberto += $valor;
                if ($aplicar) {
                    $this->registrarPagamento($tp);
                }

                continue;
            }

            if ($valor > $aberto) {
                $itens[] = ['tp_id' => (int) $tp->id, 'valor' => $valor / 100, 'acao' => 'nao_cabe'];
                if ($aplicar) {
                    app(FinanceiroAuditLogger::class)->warning(
                        'TituloAutoService.baixasQueFaltam: pagamento sem baixa não cabe no aberto do título — não baixado',
                        ['business_id' => $tx->business_id, 'tx_id' => $tx->id, 'tp_id' => $tp->id, 'titulo_id' => $titulo->id]
                    );
                }

                continue;
            }

            $itens[] = ['tp_id' => (int) $tp->id, 'valor' => $valor / 100, 'acao' => 'baixar'];
            $aberto -= $valor;
            if ($aplicar) {
                $this->registrarPagamento($tp);
            }
        }

        if ($aplicar) {
            $aberto = $centavos($titulo->fresh()?->valor_aberto ?? 0);
        }

        return [
            'titulo_id' => (int) $titulo->id,
            'aberto_antes' => $abertoAntes / 100,
            'aberto_depois' => $aberto / 100,
            'itens' => $itens,
        ];
    }

    private function ehBonificacao(Transaction $tx): bool
    {
        return $tx->type === 'sell' && $tx->sub_type === self::SUB_TYPE_BONIFICACAO;
    }

    /**
     * Cancela o título da venda que virou bonificação. Título que já recebeu baixa fica como
     * está: cancelar esconderia dinheiro que entrou no caixa, e isso é decisão de quem estorna.
     */
    private function cancelarTituloDeBonificacao(Transaction $tx): ?Titulo
    {
        // SUPERADMIN: Observer Transaction sem session — business_id da Transaction recebida
        $titulo = Titulo::query()
            ->withoutGlobalScope(BusinessScopeImpl::class)
            ->where('business_id', $tx->business_id)
            ->where('origem', 'venda')
            ->where('origem_id', $tx->id)
            ->whereNull('parcela_numero')
            ->first();

        if (! $titulo || $titulo->status === 'cancelado') {
            return $titulo;
        }

        if (in_array($titulo->status, ['parcial', 'quitado'], true)) {
            Log::warning('TituloAutoService: venda virou bonificação com título já baixado — título mantido', [
                'business_id' => $tx->business_id,
                'tx_id' => $tx->id,
                'titulo_id' => $titulo->id,
                'status' => $titulo->status,
            ]);

            return $titulo;
        }

        return $this->cancelarSeExistir($tx, motivo: 'venda marcada como bonificação (sem cobrança)');
    }

    /**
     * Registra pagamento (TransactionPayment) → cria TituloBaixa + CaixaMovimento.
     *
     * Idempotência: usa idempotency_key = "tp_{transaction_payment_id}". Re-chamada
     * com mesmo TransactionPayment não duplica baixa (UNIQUE business_id+idempotency_key).
     *
     * Se Titulo não existir ainda (caso edge: pagamento criado antes do auto-sync
     * processar), cria primeiro chamando sincronizarDeTransacao.
     *
     * @return TituloBaixa|null null se TransactionPayment não corresponder a sell/purchase
     */
    public function registrarPagamento(TransactionPayment $tp): ?TituloBaixa
    {
        // UC-COB-14: pagamento que o boleto do TÍTULO lançou na venda (PG-TIT-<cobrança>). A baixa
        // do título já foi (ou será) feita pelo OnCobrancaPagaCreateFinanceiroTitulo com o
        // cobranca_id; baixar de novo aqui contaria o mesmo dinheiro duas vezes.
        if (str_starts_with((string) $tp->transaction_no, self::PREFIXO_PAGAMENTO_DO_BOLETO_DO_TITULO)) {
            return null;
        }

        $tx = Transaction::find($tp->transaction_id);
        if (! $tx) {
            return null;
        }

        // P-154 — bonificação não tem título, então não tem baixa nem entrada no caixa.
        if ($this->ehBonificacao($tx)) {
            return null;
        }

        // US-FIN-096: a despesa não ganha baixa (ADR 0482 D1), mas o aberto dela acompanha cada pagamento. A situação da
        // despesa não serve de aviso: do segundo pagamento em partes em diante ela não muda.
        if ($tx->type === 'expense') {
            $this->sincronizarDeTransacao($tx);

            return null;
        }

        $origem = match ($tx->type) {
            'sell' => 'venda',
            'purchase' => 'compra',
            default => null,
        };

        if ($origem === null) {
            return null;
        }

        return DB::transaction(function () use ($tp, $tx, $origem) {
            // SUPERADMIN: Observer TransactionPayment sem session — business_id da Transaction associada
            // Garante que Titulo existe (caso edge: pagamento veio antes/junto de
            // criar a transação).
            $titulo = Titulo::query()
                ->withoutGlobalScope(BusinessScopeImpl::class)
                ->where('business_id', $tx->business_id)
                ->where('origem', $origem)
                ->where('origem_id', $tx->id)
                ->whereNull('parcela_numero')
                ->lockForUpdate()
                ->first();

            if (! $titulo) {
                $titulo = $this->sincronizarDeTransacao($tx);
                if (! $titulo) {
                    return null;
                }
                // SUPERADMIN: re-fetch com lock pelo ID recém-criado — Observer sem session
                // Re-fetch com lock pra atualizar valor_aberto consistentemente.
                $titulo = Titulo::query()
                    ->withoutGlobalScope(BusinessScopeImpl::class)
                    ->where('id', $titulo->id)
                    ->lockForUpdate()
                    ->first();
            }

            // Busca baixa "ativa" pra esse TP — não estornada, e ainda não estornada
            // por outra (cabeça da cadeia). Se achar ativa, é re-fire idempotente.
            $existenteAtiva = $this->baixaAtivaPorTp($tx->business_id, $tp);
            if ($existenteAtiva) {
                return $existenteAtiva;
            }

            // Baixa em partes pelo app: o título da venda (ou da compra) ficou quitado e o que falta está no restante. O pagamento
            // entra nele; no título quitado, o restante seguiria a receber e seria cobrado de novo.
            if ($titulo->status === 'quitado' && ! $tp->is_return) {
                $resto = $this->nascidosDe((int) $tx->business_id, (int) $titulo->id)
                    ->first(fn (Titulo $t) => (float) $t->valor_aberto > 0.005 && (float) $t->valor_aberto + 0.005 >= (float) $tp->amount);
                if ($resto !== null) {
                    // SUPERADMIN: re-lido com trava pelo id achado acima, na mesma empresa
                    $titulo = Titulo::query()->withoutGlobalScope(BusinessScopeImpl::class)->where('business_id', $tx->business_id)
                        ->lockForUpdate()->findOrFail($resto->id);
                }
            }

            // ADR 0175 (2026-05-20) — conta_bancaria_id agora é nullable em fin_titulo_baixas
            // e fin_caixa_movimentos. Bridge dispara mesmo sem fin_contas_bancarias cadastrada
            // (cenário PME que opera só PIX/dinheiro — caso real Larissa biz=4 ROTA LIVRE).
            // UI mostra pill "conta indefinida" + CTA "vincular conta agora".
            // Reconciliação pós-cadastro: `php artisan financeiro:vincular-baixas-sem-conta {biz} {conta_id}`.
            // UC-V436: sem conta escolhida no pagamento da venda, vale a combinada na parcela antes da primeira da empresa.
            $combinada = $origem === 'venda' && ! $tp->account_id ? $this->contaCombinadaNaParcela($titulo, $tp) : null;
            $contaBancaria = $combinada ?? $this->resolverContaBancaria($tx->business_id, $tp->account_id);

            if (! $contaBancaria) {
                // D7.a Wave 14 — log informativo via FinanceiroAuditLogger (PII redacted).
                // NÃO é mais no-op — apenas registra que baixa será criada sem conta vinculada.
                app(FinanceiroAuditLogger::class)->info(
                    'TituloAutoService.registrarPagamento: baixa sem conta — biz sem fin_contas_bancarias (ADR 0175)',
                    [
                        'business_id' => $tx->business_id,
                        'tp_id' => $tp->id,
                        'tx_id' => $tx->id,
                        'invoice_no' => $tx->invoice_no,
                    ]
                );
            }

            // US-FIN-096: o troco é dinheiro que sai. A baixa dele abate a do pagamento, e o recebido fica líquido.
            $troco = (int) $tp->is_return === 1;
            $valor = (float) $tp->amount;
            $entrou = ($origem === 'venda') !== $troco;

            // US-FIN-104: a parte paga com o vale da devolução quita a conta e não é dinheiro novo: baixa própria, sem conta nem caixa.
            $vale = $troco ? 0.0 : app(CreditoDeDevolucao::class)->parteDoPagamento($tp);
            $soVale = $valor - $vale < 0.005;
            $baixaDoVale = $vale <= 0 ? null : TituloBaixa::query()->withoutGlobalScope(BusinessScopeImpl::class)->create([
                'business_id' => $tx->business_id, 'titulo_id' => $titulo->id, 'conta_bancaria_id' => null, 'valor_baixa' => $vale,
                'data_baixa' => Carbon::parse($tp->paid_on ?: now(), config('app.timezone'))->toDateString(), 'meio_pagamento' => TituloBaixa::MEIO_VALE,
                // Tudo no vale: a multa e os juros do atraso ficam nesta baixa, que é a única.
                'juros' => $soVale ? (float) ($tp->getAttributes()['acrescimo_juros'] ?? 0) : 0, 'multa' => $soVale ? (float) ($tp->getAttributes()['acrescimo_multa'] ?? 0) : 0,
                'idempotency_key' => $this->idempotencyKeyParaBaixa($tx->business_id, $tp), 'transaction_payment_id' => $tp->id,
                'observacoes' => $tp->note ?: null, 'created_by' => $tp->created_by ?? $tx->created_by ?? 1,
            ]);
            $valor = round($valor - $vale, 4);
            if ($baixaDoVale !== null && $valor < 0.005) {
                $this->recalcularTitulo($titulo);
                $this->reaplicarPlanoDepoisDaBaixa($titulo);

                return $baixaDoVale;
            }

            // SUPERADMIN: Observer TransactionPayment registrarPagamento — INSERT TituloBaixa com business_id da Transaction
            $baixa = TituloBaixa::query()
                ->withoutGlobalScope(BusinessScopeImpl::class)
                ->create([
                    'business_id' => $tx->business_id,
                    'titulo_id' => $titulo->id,
                    'conta_bancaria_id' => $contaBancaria?->id,
                    'valor_baixa' => $troco ? -1 * $valor : $valor,
                    // UC-VLOJ-590: multa e juros recebidos na ficha ou na venda entram como receita à parte.
                    'juros' => (float) ($tp->getAttributes()['acrescimo_juros'] ?? 0),
                    'multa' => (float) ($tp->getAttributes()['acrescimo_multa'] ?? 0),
                    'data_baixa' => $tp->paid_on
                        ? Carbon::parse($tp->paid_on, config('app.timezone'))->toDateString()
                        : Carbon::now(config('app.timezone'))->toDateString(),
                    'meio_pagamento' => MeioDaFormaDePagamento::de((int) $tx->business_id, $tp->method),
                    'idempotency_key' => $this->idempotencyKeyParaBaixa($tx->business_id, $tp),
                    'transaction_payment_id' => $tp->id,
                    'observacoes' => $tp->note ?: null,
                    'created_by' => $tp->created_by ?? $tx->created_by ?? 1,
                ]);

            // Recalcula valor_aberto a partir das baixas líquidas (criado - estornado).
            $this->recalcularTitulo($titulo);
            $this->reaplicarPlanoDepoisDaBaixa($titulo); // UC-V436

            // US-FIN-072 — retenção da NFS-e quita parte do título, mas não é dinheiro em caixa.
            // UC-VLOJ-366: compra da funcionária descontada na folha também não: o salário já saiu menor.
            if (in_array((string) $tp->getAttribute('method'), [RetencaoNfseTituloService::METODO, \App\Services\Loja\CompraDaFuncionaria::METODO], true)) {
                return $baixa;
            }

            // SUPERADMIN: Observer TransactionPayment — INSERT CaixaMovimento com business_id da Transaction
            // Cria CaixaMovimento — entrada se receber (venda paga), saída se pagar (compra paga).
            // ADR 0175: conta_bancaria_id pode ser null se biz não tem fin_contas_bancarias cadastrada.
            CaixaMovimento::query()
                ->withoutGlobalScope(BusinessScopeImpl::class)
                ->create([
                    'business_id' => $tx->business_id,
                    'conta_bancaria_id' => $contaBancaria?->id,
                    'tipo' => $entrou ? 'entrada' : 'saida',
                    'valor' => round($tp->valorRecebido() - $vale, 4), // o vale não é dinheiro novo
                    'data' => $baixa->data_baixa,
                    'saldo_apos' => 0, // Snapshot real é responsabilidade de service de saldo (futuro)
                    'origem_tipo' => 'titulo_baixa',
                    'origem_id' => $baixa->id,
                    'descricao' => sprintf(
                        '%s %s — %s',
                        $troco ? 'Troco' : ($origem === 'venda' ? 'Recebimento' : 'Pagamento'),
                        $titulo->numero,
                        $tp->method ?? 'pagamento'
                    ),
                    'metadata' => [
                        'transaction_id' => $tx->id,
                        'transaction_payment_id' => $tp->id,
                        'invoice_no' => $tx->invoice_no,
                    ],
                    'created_by' => $tp->created_by ?? $tx->created_by ?? 1,
                ]);

            return $baixa;
        });
    }

    /**
     * UC-VLOJ-631: parcela de acordo recebida na ficha da cliente. O pagamento não tem venda; a baixa vai direto no título do
     * acordo, com a multa e os juros dele, e `cancelarPagamento` a desfaz como a de qualquer pagamento. Em partes o título
     * fica `parcial`, sem se dividir.
     */
    public function receber(TransactionPayment $pagamento, int $tituloId): void
    {
        DB::transaction(function () use ($pagamento, $tituloId): void {
            $biz = (int) $pagamento->business_id;
            // SUPERADMIN: a empresa é a do pagamento, sempre explícita; a trava faz o segundo recebimento ler o que o primeiro gravou.
            $titulo = Titulo::query()->withoutGlobalScope(BusinessScopeImpl::class)->where('business_id', $biz)->where('tipo', 'receber')
                ->where('cliente_id', $pagamento->payment_for)->where('origem_chave', 'like', AgrupamentoDeTitulos::PREFIXO_CHAVE.'%')->lockForUpdate()->find($tituloId);
            if ($titulo === null || ! in_array($titulo->status, ['aberto', 'parcial'], true)
                || round((float) $pagamento->amount * 100) > round((float) $titulo->valor_aberto * 100)) {
                throw new \App\Services\Loja\LojaException('A parcela do acordo mudou enquanto você recebia. Abra a ficha de novo e confira o valor.');
            }
            $conta = $this->resolverContaBancaria($biz, $pagamento->account_id);
            // SUPERADMIN: INSERT com o business_id do título conferido acima
            $baixa = TituloBaixa::query()->withoutGlobalScope(BusinessScopeImpl::class)->create([
                'business_id' => $biz, 'titulo_id' => $titulo->id, 'conta_bancaria_id' => $conta?->id, 'valor_baixa' => (float) $pagamento->amount,
                'juros' => (float) ($pagamento->getAttributes()['acrescimo_juros'] ?? 0), 'multa' => (float) ($pagamento->getAttributes()['acrescimo_multa'] ?? 0),
                'data_baixa' => Carbon::parse($pagamento->paid_on, config('app.timezone'))->toDateString(), 'meio_pagamento' => MeioDaFormaDePagamento::de($biz, $pagamento->method),
                'idempotency_key' => $this->idempotencyKeyParaBaixa($biz, $pagamento), 'transaction_payment_id' => $pagamento->id,
                'observacoes' => $pagamento->note ?: null, 'created_by' => $pagamento->created_by ?? 1,
            ]);
            $this->recalcularTitulo($titulo);
            // SUPERADMIN: idem
            CaixaMovimento::query()->withoutGlobalScope(BusinessScopeImpl::class)->create([
                'business_id' => $biz, 'conta_bancaria_id' => $conta?->id, 'tipo' => 'entrada', 'valor' => $pagamento->valorRecebido(), 'data' => $baixa->data_baixa, 'saldo_apos' => 0,
                'origem_tipo' => 'titulo_baixa', 'origem_id' => $baixa->id, 'descricao' => "Recebimento {$titulo->numero} — ".($pagamento->method ?? 'pagamento'),
                'metadata' => ['transaction_payment_id' => $pagamento->id], 'created_by' => $pagamento->created_by ?? 1,
            ]);
        });
        app(\App\Services\Sells\PagamentoDaVendaPeloFinanceiro::class)->sincronizarDoTitulo((int) $pagamento->business_id, $tituloId);
    }

    /**
     * Reverte pagamento — cria baixa de estorno (append-only, NÃO hard delete).
     * E lança CaixaMovimento de ajuste oposto pro ledger ficar consistente.
     */
    public function cancelarPagamento(TransactionPayment $tp): ?TituloBaixa
    {
        $despesa = Transaction::query()->where('type', 'expense')->find($tp->transaction_id);
        if ($despesa !== null) {
            $this->sincronizarDeTransacao($despesa); // US-FIN-096: não há baixa a estornar, só o aberto a refazer.

            return null;
        }

        // Pagamento com vale e dinheiro juntos tem duas baixas: as duas voltam.
        $ultimo = null;
        while (($estorno = $this->estornarBaixaDoPagamento($tp)) !== null) {
            $ultimo = $estorno;
        }

        return $ultimo;
    }

    /** Estorna uma baixa ativa do pagamento; null quando não há mais nenhuma. */
    private function estornarBaixaDoPagamento(TransactionPayment $tp): ?TituloBaixa
    {
        return DB::transaction(function () use ($tp) {
            // Busca a baixa "ativa" pra esse TP — não-estorno e ainda não estornada.
            $original = $this->baixaAtivaPorTp((int) $tp->business_id, $tp);

            if (! $original) {
                return null;
            }

            // SUPERADMIN: Observer TransactionPayment cancelarPagamento — busca Titulo pelo id da baixa original (biz da baixa)
            $titulo = Titulo::query()
                ->withoutGlobalScope(BusinessScopeImpl::class)
                ->where('id', $original->titulo_id)
                ->lockForUpdate()
                ->first();

            // SUPERADMIN: idem cancelarPagamento — INSERT estorno com business_id da baixa original
            // Cria baixa de estorno (valor negativo + estorno_de_id apontando).
            $estorno = TituloBaixa::query()
                ->withoutGlobalScope(BusinessScopeImpl::class)
                ->create([
                    'business_id' => $original->business_id,
                    'titulo_id' => $original->titulo_id,
                    'conta_bancaria_id' => $original->conta_bancaria_id,
                    'valor_baixa' => -1 * (float) $original->valor_baixa,
                    'juros' => -1 * (float) $original->getAttribute('juros'),
                    'multa' => -1 * (float) $original->getAttribute('multa'),
                    'data_baixa' => Carbon::now(config('app.timezone'))->toDateString(),
                    'meio_pagamento' => $original->meio_pagamento,
                    'idempotency_key' => $this->idempotencyKeyParaEstorno((int) $tp->business_id, $tp, $original),
                    'transaction_payment_id' => $tp->id,
                    'estorno_de_id' => $original->id,
                    'observacoes' => 'Estorno automático: TransactionPayment removido/zerado',
                    'created_by' => $tp->created_by ?? 1,
                ]);

            // Recalcula valor_aberto do título.
            $this->recalcularTitulo($titulo);
            $this->reaplicarPlanoDepoisDaBaixa($titulo); // UC-V436

            // SUPERADMIN: cancelarPagamento — busca movimento original pelo origem_id da baixa (biz preservado pela FK)
            // Lança CaixaMovimento oposto pra reverter o ledger.
            $movimentoOriginal = CaixaMovimento::query()
                ->withoutGlobalScope(BusinessScopeImpl::class)
                ->where('origem_tipo', 'titulo_baixa')
                ->where('origem_id', $original->id)
                ->first();

            if ($movimentoOriginal) {
                // SUPERADMIN: idem — INSERT estorno CaixaMovimento com business_id do movimento original
                CaixaMovimento::query()
                    ->withoutGlobalScope(BusinessScopeImpl::class)
                    ->create([
                        'business_id' => $movimentoOriginal->business_id,
                        'conta_bancaria_id' => $movimentoOriginal->conta_bancaria_id,
                        'tipo' => 'ajuste',
                        'valor' => $movimentoOriginal->valor,
                        'data' => Carbon::now(config('app.timezone'))->toDateString(),
                        'saldo_apos' => 0,
                        'origem_tipo' => 'titulo_baixa',
                        'origem_id' => $estorno->id,
                        'descricao' => sprintf('Estorno do movimento #%d', $movimentoOriginal->id),
                        'metadata' => [
                            'estorna_movimento_id' => $movimentoOriginal->id,
                            'transaction_payment_id' => $tp->id,
                        ],
                        'created_by' => $tp->created_by ?? 1,
                    ]);
            }

            if (empty($tp->transaction_id)) { // parcela de acordo: as vendas dele voltam a dever (UC-VLOJ-632)
                app(\App\Services\Sells\PagamentoDaVendaPeloFinanceiro::class)->sincronizarDoTitulo((int) $original->business_id, (int) $original->titulo_id);
            }

            return $estorno;
        });
    }

    /**
     * Recalcula valor_aberto do Titulo a partir da soma líquida das baixas.
     * Status: aberto (= total) / parcial (entre 0 e total) / quitado (<= 0).
     *
     * NÃO atualiza status='cancelado' — esse é manual via cancelarSeExistir.
     */
    public function recalcularTitulo(Titulo $titulo): void
    {
        $valorTotal = (float) $titulo->valor_total;
        $valorAberto = round($this->abertoPorBaixas((int) $titulo->id, $valorTotal) - $this->parteDaDespesaPaga($titulo), 2);

        if ($titulo->status === 'cancelado') {
            // Cancelado fica cancelado — só atualiza valor_aberto pra refletir baixas.
            $titulo->valor_aberto = $valorAberto;
            $titulo->save();
            return;
        }

        $titulo->valor_aberto = $valorAberto;

        if ($valorAberto <= 0) {
            $titulo->status = 'quitado';
        } elseif ($valorAberto < $valorTotal) {
            $titulo->status = 'parcial';
        } else {
            $titulo->status = 'aberto';
        }

        $titulo->save();
    }

    /**
     * Aberto do título = bruto − Σ baixas líquidas (estornos entram negativos), nunca < 0.
     * Fonte única do aberto de venda/compra: recalcularTitulo() e a re-sincronização
     * (US-FIN-073) leem daqui, então as duas não divergem.
     */
    public function abertoPorBaixas(int $tituloId, float $valorTotal): float
    {
        // SUPERADMIN: Observer/Job sem session — soma baixas pelo titulo_id (biz preservado pela FK Titulo)
        $somaBaixas = (float) TituloBaixa::query()
            ->withoutGlobalScope(BusinessScopeImpl::class)
            ->where('titulo_id', $tituloId)
            ->sum('valor_baixa');

        return round(max(0.0, $valorTotal - $somaBaixas), 2);
    }

    /**
     * Vencimento do titulo: prefere transaction.due_date; senão calcula de pay_term;
     * fallback: 30 dias após emissão.
     */
    private function calcularVencimento(Transaction $tx): string
    {
        if (! empty($tx->due_date)) {
            return Carbon::parse($tx->due_date, config('app.timezone'))->toDateString();
        }

        $base = Carbon::parse($tx->transaction_date, config('app.timezone'));

        if (! empty($tx->pay_term_number) && ! empty($tx->pay_term_type)) {
            return ($tx->pay_term_type === 'months'
                ? $base->copy()->addMonths((int) $tx->pay_term_number)
                : $base->copy()->addDays((int) $tx->pay_term_number)
            )->toDateString();
        }

        return $base->copy()->addDays(30)->toDateString();
    }

    /**
     * Sequencial business-isolado, prefixado (R000001 receber, P000001 pagar).
     * lockForUpdate pra evitar dupla numeração em concorrência.
     */
    private function proximoNumero(int $businessId, string $tipo): string
    {
        $prefix = $tipo === 'receber' ? 'R' : 'P';

        // SUPERADMIN: Observer/Job sem session — sequencial business-isolado, business_id explícito como param
        // US-FIN-096: o maior da própria série (R000001). O último por id podia ser da série `R-00001` do Financeiro, e
        // a contagem voltava ao começo, com dois títulos do mesmo número.
        $ultimo = (int) Titulo::query()
            ->withoutGlobalScope(BusinessScopeImpl::class)
            ->withTrashed()
            ->where('business_id', $businessId)
            ->where('numero', 'like', $prefix . '%')
            ->where('numero', 'not like', $prefix . '-%')
            ->lockForUpdate()
            ->selectRaw('MAX(CAST(SUBSTRING(numero, 2) AS UNSIGNED)) as maior')
            ->value('maior');

        return $prefix . str_pad((string) ($ultimo + 1), 6, '0', STR_PAD_LEFT);
    }

    /**
     * Resolve a ContaBancaria pra usar na baixa.
     *  - Se TransactionPayment.account_id mapeia 1-1 a fin_contas_bancarias.account_id, usa.
     *  - Senão, fallback: primeira conta ativa para boleto do business.
     *  - Senão (último recurso), primeira conta bancária do business.
     *
     * Retorna null se o business ainda não cadastrou nenhuma conta no Financeiro.
     * Caller decide como degradar (registrarPagamento faz no-op gracioso).
     *
     * fix BUG-2 (2026-05-08): antes lançava DomainException, o que bloqueava o
     * save do TransactionPayment no UltimatePOS core (ROTA LIVRE biz=4 sem
     * fin_contas_bancarias). Financeiro é módulo opcional — não pode quebrar
     * fluxo core de Sells/Purchases.
     */
    private function resolverContaBancaria(int $businessId, ?int $accountId): ?ContaBancaria
    {
        if ($accountId) {
            // SUPERADMIN: Observer/Job sem session — busca conta por account_id (UltimatePOS) + business_id explícito
            $conta = ContaBancaria::query()
                ->withoutGlobalScope(BusinessScopeImpl::class)
                ->where('business_id', $businessId)
                ->where('account_id', $accountId)
                ->first();

            if ($conta) {
                return $conta;
            }
        }

        // SUPERADMIN: fallback conta ativa pra boleto — sem session, business_id explícito
        $conta = ContaBancaria::query()
            ->withoutGlobalScope(BusinessScopeImpl::class)
            ->where('business_id', $businessId)
            ->where('ativo_para_boleto', true)
            ->orderBy('id')
            ->first();

        if ($conta) {
            return $conta;
        }

        // SUPERADMIN: último recurso — primeira conta do business sem filtro boleto
        return ContaBancaria::query()
            ->withoutGlobalScope(BusinessScopeImpl::class)
            ->where('business_id', $businessId)
            ->orderBy('id')
            ->first();
    }

    /**
     * UC-V436: a conta combinada na parcela que este pagamento da venda quita. Com a 1ª já paga, o pagamento entra no título
     * da venda, mas abate a próxima em aberto: a conta é a dela. Um pagamento é uma baixa só: o que passa de uma parcela
     * para a outra fica na conta da primeira que ele quita.
     *
     * null = nada combinado, e segue a regra de sempre. Fica de fora o que o banco avisou: esse dinheiro já está na conta da
     * cobrança. O troco sai de onde o pagamento dele entrou.
     */
    private function contaCombinadaNaParcela(Titulo $titulo, TransactionPayment $tp): ?ContaBancaria
    {
        if (str_starts_with((string) $tp->transaction_no, RecebimentoDeFora::MARCA_DA_COBRANCA)) {
            return null;
        }
        $biz = (int) $titulo->business_id;
        $contaId = null;

        if ((int) $tp->is_return === 1) {
            $pagamento = TransactionPayment::query()->where('business_id', $biz)->where('transaction_id', $tp->transaction_id)
                ->where('is_return', 0)->where('id', '<', $tp->id)->orderByDesc('id')->first();
            if ($pagamento?->account_id) {
                return null;
            }
            $contaId = $pagamento === null ? null : $this->baixaAtivaPorTp($biz, $pagamento)?->conta_bancaria_id;
        }

        if ($contaId === null) {
            $parcela = (float) $titulo->valor_aberto > 0.005 ? $titulo
                // SUPERADMIN: Observer sem session — parcelas do plano pelo business_id do título da venda
                : Titulo::query()->withoutGlobalScope(BusinessScopeImpl::class)->where('business_id', $biz)
                    ->where('titulo_pai_id', $titulo->id)->where('origem', 'venda')->whereNotNull('parcela_numero')
                    ->whereIn('status', ['aberto', 'parcial'])->where('valor_aberto', '>', 0)->orderBy('parcela_numero')->first();
            $contaId = $parcela?->conta_bancaria_id;
        }

        // SUPERADMIN: Observer sem session — conta só da própria empresa; a excluída não volta
        return $contaId === null ? null : ContaBancaria::query()->withoutGlobalScope(BusinessScopeImpl::class)
            ->where('business_id', $biz)->whereKey($contaId)->first();
    }

    private function tituloComRetencaoNfse(Transaction $tx): ?Titulo
    {
        // SUPERADMIN: Observer Transaction sem session — business_id da Transaction recebida
        $titulo = Titulo::query()
            ->withoutGlobalScope(BusinessScopeImpl::class)
            ->where('business_id', $tx->business_id)
            ->where('origem', 'venda')
            ->where('origem_id', $tx->id)
            ->whereNull('parcela_numero')
            ->where('status', '!=', 'cancelado')
            ->first();

        return is_array($titulo?->metadata['retencao_nfse'] ?? null) ? $titulo : null;
    }

    /**
     * Acha a baixa "ativa" pra um TransactionPayment: não é estorno (estorno_de_id null)
     * e ainda não foi estornada por outra. Cabeça da cadeia atual.
     */
    private function baixaAtivaPorTp(int $businessId, TransactionPayment $tp): ?TituloBaixa
    {
        // SUPERADMIN: Observer/Job sem session — busca baixa ativa por transaction_payment_id + business_id explícito
        return TituloBaixa::query()
            ->withoutGlobalScope(BusinessScopeImpl::class)
            ->where('business_id', $businessId)
            ->where('transaction_payment_id', $tp->id)
            ->whereNull('estorno_de_id')
            ->whereNotIn('id', function ($q) use ($businessId) {
                $q->select('estorno_de_id')
                    ->from('fin_titulo_baixas')
                    ->where('business_id', $businessId)
                    ->whereNotNull('estorno_de_id');
            })
            ->first();
    }

    /**
     * Idempotency key pra baixa nova vinculada a um TP. Suporta múltiplas
     * baixas pro mesmo TP (caso de updated → estorno+nova): sufixo _v<N>.
     */
    private function idempotencyKeyParaBaixa(int $businessId, TransactionPayment $tp): string
    {
        $base = 'tp_' . $tp->id;

        // SUPERADMIN: Observer/Job sem session — checa idempotência por transaction_payment_id + business_id explícito
        // Se ainda nenhuma baixa pra esse tp, usa key simples.
        $temBaixaAnterior = TituloBaixa::query()
            ->withoutGlobalScope(BusinessScopeImpl::class)
            ->where('business_id', $businessId)
            ->where('transaction_payment_id', $tp->id)
            ->whereNull('estorno_de_id')
            ->exists();

        if (! $temBaixaAnterior) {
            return $base;
        }

        // SUPERADMIN: idem — conta versões prévias pra gerar sufixo _v<N>
        // Conta versões prévias e gera sufixo.
        $versoes = TituloBaixa::query()
            ->withoutGlobalScope(BusinessScopeImpl::class)
            ->where('business_id', $businessId)
            ->where('transaction_payment_id', $tp->id)
            ->whereNull('estorno_de_id')
            ->count();

        return $base . '_v' . ($versoes + 1);
    }

    /**
     * Idempotency key pra row de estorno apontando pra uma baixa específica.
     * Garante UNIQUE mesmo se a mesma baixa for estornada em retry.
     */
    private function idempotencyKeyParaEstorno(int $businessId, TransactionPayment $tp, TituloBaixa $original): string
    {
        return 'estorno_baixa_' . $original->id;
    }

    // ════════════════════════════════════════════════════════════════════
    // ADR 0183 — Ponte cash_registers (core UPOS) → fin_titulos
    // ════════════════════════════════════════════════════════════════════

    /**
     * Cria fin_titulo consolidado a partir de fechamento de caixa físico.
     *
     * Disparado pelo OnCashRegisterClosedCreateFinanceiroTitulo listener
     * (event CashRegisterClosed). Pode ser chamado direto via comando
     * artisan pra backfill manual de caixas antigos pré-Observer.
     *
     * Multi-tenant Tier 0 (ADR 0093): business_id sempre vem do CashRegister.
     *
     * Pegadinhas mitigadas (ADR 0183):
     *   P1 idempotência fin_titulos.UNIQUE(business_id,origem='caixa',origem_id)
     *   P2 business_id=0 → skip + log
     *   P5 data fin_titulo = closed_at (não created_at)
     *   P6 caixa vazio (total<=0) → skip silencioso
     *   P7 user_id NULL → metadata.user_name='Sistema'
     *   P13 multi-business cross-pollution → assert business_id consistente
     */
    public function sincronizarDeCashRegister(CashRegister $cr): ?Titulo
    {
        return OtelHelper::spanBiz('financeiro.titulo_auto.cash_register', function () use ($cr): ?Titulo {
            return $this->sincronizarDeCashRegisterInternal($cr);
        }, [
            'cash_register_id' => $cr->id,
            'business_id'      => $cr->business_id,
            'status'           => $cr->status,
        ]);
    }

    private function sincronizarDeCashRegisterInternal(CashRegister $cr): ?Titulo
    {
        // P2 — business_id zerado (legacy data)
        if (! $cr->business_id) {
            Log::warning('[adr_0183][caixa] cash_register sem business_id — skip', [
                'cash_register_id' => $cr->id,
            ]);
            return null;
        }

        // R5 — só processa caixa FECHADO
        if ($cr->status !== 'close') {
            return null;
        }

        // SUPERADMIN: sync CashRegister sem session — business_id deduzido do CashRegister recebido
        // P1 — idempotência (já lançado)
        $existente = Titulo::withoutGlobalScopes()
            ->where('business_id', $cr->business_id)
            ->where('origem', 'caixa')
            ->where('origem_id', $cr->id)
            ->first();
        if ($existente) {
            return $existente; // retorna existente pra caller saber o ID
        }

        // P6 — compute totals; skip se caixa vazio
        $totals = $this->computeCashRegisterTotals($cr);
        if ($totals['total'] <= 0.001) {
            return null;
        }

        // P4 — detect location via primeira transaction linked
        $location = $this->detectLocationFromCashRegister($cr);

        // SUPERADMIN: sync CashRegister sem session — conta-mãe filtrada por business_id do CashRegister
        // R3 — conta-mãe Caixa do business (criada via seed da migration PR A)
        $contaCaixa = ContaBancaria::withoutGlobalScopes()
            ->where('business_id', $cr->business_id)
            ->where('tipo_conta', 'caixa')
            ->first();

        if (! $contaCaixa) {
            // Defensive fallback — caso migration PR A seed não tenha rodado pro business
            Log::warning('[adr_0183][caixa] Conta-mãe tipo_conta=caixa não encontrada — pulando', [
                'cash_register_id' => $cr->id,
                'business_id'      => $cr->business_id,
            ]);
            return null;
        }

        // P7 — user_id NULL fallback
        $userId   = $cr->user_id;
        $userName = 'Sistema';
        if ($userId) {
            // SUPERADMIN: sync sem session — resolve nome do user por id do CashRegister (label-only)
            $user = \App\User::withoutGlobalScopes()->find($userId);
            if ($user) {
                $userName = trim(($user->first_name ?? '') . ' ' . ($user->last_name ?? ''));
                $userName = $userName !== '' ? $userName : ('User#' . $userId);
            }
        }

        // R5 — data = closed_at (não created_at)
        $dataFechamento = $cr->closed_at
            ? Carbon::parse($cr->closed_at)
            : Carbon::parse($cr->updated_at);

        // R8 — metadata.breakdown sempre 5 keys (mesmo zero)
        $metadata = [
            'source'        => 'cash_register_fechamento',
            'user_id'       => $userId,
            'user_name'     => $userName,
            'location_id'   => $location['id'] ?? null,
            'location_name' => $location['name'] ?? null,
            'caixa_id'      => $cr->id,
            'breakdown'     => [
                'cash'   => (float) $totals['cash'],
                'card'   => (float) $totals['card'],
                'cheque' => (float) $totals['cheque'],
                'other'  => (float) $totals['other'],
                'total'  => (float) $totals['total'],
            ],
            'opened_at'   => $cr->created_at?->toDateTimeString(),
            'closed_at'   => $dataFechamento->toDateTimeString(),
            'closing_amount' => (float) $cr->closing_amount,
        ];

        // Cria titulo dentro de transaction (rollback em falha)
        return DB::transaction(function () use ($cr, $totals, $contaCaixa, $dataFechamento, $userName, $metadata) {
            // US-FIN-085: criação pelo LancamentoDeTitulo; o número CX- segue fixo (não usa a sequência R-).
            return app(LancamentoDeTitulo::class)->criar([
                'business_id'       => $cr->business_id,
                'numero'            => 'CX-' . $cr->id, // CX prefix pra distinguir de R/P
                'tipo'              => 'receber',       // fechamento = entrada de dinheiro
                'status'            => 'quitado',       // dinheiro JÁ está no caixa físico
                'cliente_descricao' => "Fechamento caixa #{$cr->id} · {$userName}",
                'valor_total'       => $totals['total'],
                'valor_aberto'      => 0,               // status=quitado → aberto=0
                'moeda'             => 'BRL',
                'emissao'           => $dataFechamento->toDateString(),
                'vencimento'        => $dataFechamento->toDateString(),
                'competencia_mes'   => $dataFechamento->format('Y-m'),
                'origem'            => 'caixa',
                'origem_id'         => $cr->id,
                'observacoes'       => "Auto-gerado via fechamento caixa #{$cr->id} (ADR 0183)",
                'metadata'          => $metadata,
                'created_by'        => $cr->user_id ?? 1, // user que fechou OU System fallback
            ]);
        });
    }

    /**
     * Soma transactions do caixa por método de pagamento.
     *
     * P3 — NÃO usar whereNull('parent_id') (coluna não existe em cash_register_transactions).
     * Estornos viram type=debit nova linha — overcount mínimo.
     *
     * UC-FCX-08 (2026-12-24): a venda da tela passou a entrar no turno, então este total só leva o que o Financeiro
     * ainda não tem. Fica de fora a venda (ou despesa) com conta própria, que já tem a baixa dela, e a abertura do
     * caixa, que é troco e não receita. O sinal da reserva fica de fora no dia em que entra (UC-VLOJ-542) e conta no
     * turno em que virou venda, se ela não tiver conta própria; o retido é lançado à parte.
     */
    private function computeCashRegisterTotals(CashRegister $cr): array
    {
        $rows = DB::table('cash_register_transactions')
            ->where('cash_register_id', $cr->id)
            ->where(fn ($q) => $q->whereNull('transaction_type')->orWhere('transaction_type', '<>', 'initial'))
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('transactions as v')
                ->join('fin_titulos as f', fn ($j) => $j->on('f.business_id', '=', 'v.business_id')->whereNull('f.deleted_at')
                    ->where('f.status', '<>', 'cancelado')->whereIn('f.origem', ['venda', 'despesa'])
                    ->on('f.origem_id', '=', DB::raw('COALESCE(v.return_parent_id, v.id)')))
                ->where('v.business_id', $cr->business_id)
                ->whereColumn('v.id', 'cash_register_transactions.transaction_id'))
            // Vale-presente e saldo da cliente: dinheiro na gaveta que a loja ainda deve (UC-VLOJ-600).
            ->when(Schema::hasColumn('cash_register_transactions', 'sem_receita'), fn ($q) => $q->whereNull('sem_receita'))
            ->when(Schema::hasColumn('loja_pedidos', 'sinal_turno_id'), fn ($q) => $q->whereNotExists(fn ($e) => $e->selectRaw('1')->from('loja_pedidos as s')->where('s.business_id', $cr->business_id)
                ->where(fn ($w) => $w->whereColumn('s.sinal_turno_id', 'cash_register_transactions.id')->orWhereColumn('s.sinal_volta_turno_id', 'cash_register_transactions.id'))))
            ->selectRaw('
                SUM(CASE WHEN pay_method="cash"            AND type="credit" THEN amount ELSE 0 END) as cash_credit,
                SUM(CASE WHEN pay_method="cash"            AND type="debit"  THEN amount ELSE 0 END) as cash_debit,
                SUM(CASE WHEN pay_method="card"            AND type="credit" THEN amount ELSE 0 END) as card_credit,
                SUM(CASE WHEN pay_method="card"            AND type="debit"  THEN amount ELSE 0 END) as card_debit,
                SUM(CASE WHEN pay_method="cheque"          AND type="credit" THEN amount ELSE 0 END) as cheque_credit,
                SUM(CASE WHEN pay_method="cheque"          AND type="debit"  THEN amount ELSE 0 END) as cheque_debit,
                SUM(CASE WHEN pay_method NOT IN ("cash","card","cheque") AND type="credit" THEN amount ELSE 0 END) as other_credit,
                SUM(CASE WHEN pay_method NOT IN ("cash","card","cheque") AND type="debit"  THEN amount ELSE 0 END) as other_debit
            ')
            ->first();

        $sinais = $this->sinaisQueViraramVenda($cr);
        $cash   = (float) ($rows->cash_credit   ?? 0) - (float) ($rows->cash_debit   ?? 0) + ($sinais['dinheiro'] ?? 0.0);
        $card   = (float) ($rows->card_credit   ?? 0) - (float) ($rows->card_debit   ?? 0) + ($sinais['cartao'] ?? 0.0);
        $cheque = (float) ($rows->cheque_credit ?? 0) - (float) ($rows->cheque_debit ?? 0);
        $other  = (float) ($rows->other_credit  ?? 0) - (float) ($rows->other_debit  ?? 0) + ($sinais['pix'] ?? 0.0);

        return [
            'cash'   => $cash,
            'card'   => $card,
            'cheque' => $cheque,
            'other'  => $other,
            'total'  => $cash + $card + $cheque + $other,
        ];
    }

    /**
     * Sinal, por forma, das reservas que viraram venda neste turno e cuja venda não tem conta própria no Financeiro.
     *
     * @return array<string, float>
     */
    private function sinaisQueViraramVenda(CashRegister $cr): array
    {
        if (! Schema::hasColumn('loja_pedidos', 'sinal_turno_id')) {
            return [];
        }

        return DB::table('loja_pedidos as p')->join('transactions as v', fn ($j) => $j->on('v.id', '=', 'p.venda_id')->on('v.business_id', '=', 'p.business_id'))
            ->where('p.business_id', $cr->business_id)->whereNotNull('p.sinal_turno_id')->where('v.status', self::VENDA_FINAL)->whereNull('v.cancelled_at')
            ->where('v.created_by', $cr->user_id)->whereBetween('v.created_at', [$cr->created_at, $cr->closed_at ?? now()])
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('fin_titulos as f')->whereColumn('f.business_id', 'v.business_id')->whereColumn('f.origem_id', 'v.id')
                ->where('f.origem', 'venda')->where('f.status', '<>', 'cancelado')->whereNull('f.deleted_at'))
            ->groupBy('p.sinal_forma')->selectRaw('p.sinal_forma, SUM(p.sinal) as valor')->pluck('valor', 'sinal_forma')->map(fn ($v) => (float) $v)->all();
    }

    /**
     * Local do caixa, lido de `cash_registers.location_id`.
     *
     * A ADR 0183 (D4) dizia que a coluna não existe, e o código buscava
     * `transactions.cash_register_id`, que é a que não existe: a consulta quebrava em todo
     * fechamento e o listener só registrava o erro. A coluna veio na migration de 2019-09-04.
     */
    private function detectLocationFromCashRegister(CashRegister $cr): array
    {
        if (! $cr->location_id) {
            return ['id' => null, 'name' => null];
        }

        $nome = DB::table('business_locations')
            ->where('business_id', $cr->business_id)
            ->where('id', $cr->location_id)
            ->value('name');

        return ['id' => (int) $cr->location_id, 'name' => $nome];
    }
}

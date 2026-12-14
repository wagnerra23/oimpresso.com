<?php

declare(strict_types=1);

namespace Modules\Associacoes\Services;

use DomainException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Associacoes\Entities\Associacao;
use Modules\Associacoes\Entities\Associada;
use Modules\Financeiro\Contracts\CriaTituloAReceber;
use Modules\Financeiro\Dto\NovoTituloAReceber;
use Modules\Financeiro\Models\Titulo;
use Modules\RecurringBilling\Models\Invoice;
use Modules\RecurringBilling\Models\Plan;
use Modules\RecurringBilling\Models\Subscription;
use Modules\RecurringBilling\Services\AssinaturaService;
use Modules\RecurringBilling\Services\InvoiceGeneratorService;
use Modules\RecurringBilling\Services\RegistrosDaCobrancaRecorrente;

/**
 * Mensalidade das associadas (ADR 0470) — UM sistema financeiro, nenhum razão novo.
 *
 * Espelha a {@see CobrancaVivaFibro}: a cobrança é da Cobrança Recorrente (RecurringBilling) e o
 * recebível é do Financeiro.
 *  - Um plano "Mensalidade <associação>" por associação (slug `mensalidade-associacao-<id>`),
 *    com o valor da ficha. Uma assinatura por associada (o `contact` dela), vencendo no dia da ficha.
 *  - A fatura da competência sai pelo gerador da Cobrança Recorrente, restrito a esta assinatura.
 *  - Cada fatura vira título a receber pela porta pública do Financeiro ({@see CriaTituloAReceber}),
 *    com a MESMA origem `recurring:<fatura>` que a Cobrança Recorrente usa: nunca há dois títulos
 *    para a mesma fatura, mesmo com `recurringbilling.titulo_no_financeiro` ligado depois.
 *  - Cada associação é uma empresa ([W] 2026-12-02, ADR 0470 D0): a mensalidade é cobrada na
 *    empresa da sessão, e o Financeiro dela É o caixa da associação. Sem centro de custo por
 *    associação e sem caso especial de "empresa própria". Tudo no `business_id` da associada.
 *  - Situação: em dia / atrasada (N meses) / sem mensalidade, lida dos títulos ABERTOS e VENCIDOS
 *    das faturas da assinatura de mensalidade daquele contato.
 */
final class MensalidadesDaAssociada
{
    public const PREFIXO_PLANO = 'mensalidade-associacao-';

    /** Só gera a fatura quando o vencimento está até N dias à frente. */
    public const ANTECEDENCIA_DIAS = 35;

    public const DIA_PADRAO = 10;

    public function __construct(
        private readonly AssinaturaService $assinaturas,
        private readonly InvoiceGeneratorService $faturas,
        private readonly RegistrosDaCobrancaRecorrente $rb,
    ) {}

    /**
     * Cria (ou reaproveita) plano e assinatura e lança no Financeiro a mensalidade que vence.
     *
     * @return array{assinatura_id: int, vencimento: string, titulos: int}
     */
    public function gerar(Associada $associada): array
    {
        $biz = (int) $associada->business_id;
        /** @var Associacao $associacao */
        $associacao = Associacao::query()->where('business_id', $biz)->findOrFail((int) $associada->associacao_id);

        if ($associada->situacao !== 'ativa') {
            throw new DomainException('Associada desligada não gera mensalidade.');
        }

        $valor = round((float) ($associacao->mensalidade_valor ?? 0), 2);
        if ($valor <= 0) {
            throw new DomainException('Defina o valor da mensalidade na ficha da associação.');
        }
        if (! app()->bound(CriaTituloAReceber::class)) {
            throw new DomainException('O Financeiro não está ativo: a mensalidade precisa dele para virar conta a receber.');
        }

        return DB::transaction(function () use ($associada, $associacao, $biz, $valor) {
            $plano = $this->plano($associacao, $valor);
            $assinatura = $this->assinatura($associada, $associacao, $plano, $valor);

            $vence = Carbon::parse($assinatura->next_due_date)->startOfDay();
            $dias = (int) Carbon::today()->diffInDays($vence, false);
            // Já existe fatura em aberto vencendo de hoje em diante: gerar de novo não antecipa
            // a competência seguinte (entre os dias 6 e 10 a janela de 35 dias alcança o mês seguinte).
            $jaFaturadoAFrente = Invoice::query()->where('business_id', $biz)
                ->where('subscription_id', (int) $assinatura->id)
                ->where('status', '!=', 'canceled')
                ->whereDate('vencimento', '>=', Carbon::today()->toDateString())
                ->exists();
            if ($dias <= self::ANTECEDENCIA_DIAS && ! $jaFaturadoAFrente) {
                $this->faturas->run($biz, Carbon::today()->toDateString(), false, max(0, $dias), [(int) $assinatura->id]);
            }

            $nome = (string) DB::table('contacts')->where('business_id', $biz)->where('id', (int) $associada->contact_id)->value('name');
            $titulos = 0;
            Invoice::query()->where('business_id', $biz)->where('subscription_id', (int) $assinatura->id)
                ->whereIn('status', ['open', 'overdue'])->orderBy('vencimento')->get()
                ->each(function (Invoice $fatura) use ($associacao, $nome, &$titulos) {
                    if ($this->lancarTituloDaMensalidadeIgnorandoFlag($fatura, $associacao, $nome) !== null) {
                        $titulos++;
                    }
                });

            return [
                'assinatura_id' => (int) $assinatura->id,
                'vencimento' => Carbon::parse($assinatura->fresh()?->next_due_date ?? $assinatura->next_due_date)->toDateString(),
                'titulos' => $titulos,
            ];
        });
    }
    /**
     * Situação da mensalidade da associada.
     *
     * @return array{situacao: string, meses: int}  situacao = em_dia | atrasada | sem_mensalidade
     */
    public function situacao(Associada $associada): array
    {
        return $this->situacoes((int) $associada->business_id, [(int) $associada->contact_id])[(int) $associada->contact_id]
            ?? ['situacao' => 'sem_mensalidade', 'meses' => 0];
    }

    /**
     * Situação de várias associadas da mesma empresa, em poucas consultas (para a lista).
     *
     * @param list<int> $contactIds
     * @return array<int, array{situacao: string, meses: int}>
     */
    public function situacoes(int $businessId, array $contactIds): array
    {
        $out = [];
        foreach ($contactIds as $c) {
            $out[(int) $c] = ['situacao' => 'sem_mensalidade', 'meses' => 0];
        }
        if ($contactIds === [] || ! $this->temTabelas()) {
            return $out;
        }
        $assinaturas = $this->assinaturasDeMensalidade($businessId, $contactIds);
        if ($assinaturas === []) {
            return $out;
        }
        foreach ($assinaturas as $contato) {
            $out[$contato] = ['situacao' => 'em_dia', 'meses' => 0];
        }
        $faturas = $this->rb->assinaturaPorFatura($businessId, array_keys($assinaturas));
        $porChave = [];
        foreach ($faturas as $faturaId => $assinaturaId) {
            $porChave[NovoTituloAReceber::chave('recurring', (int) $faturaId)] = $assinaturas[(int) $assinaturaId];
        }
        foreach (array_chunk(array_keys($porChave), 1000) as $chaves) {
            DB::table('fin_titulos')->where('business_id', $businessId)->where('tipo', 'receber')
                ->whereIn('status', ['aberto', 'parcial'])->whereDate('vencimento', '<', Carbon::today()->toDateString())
                ->whereNull('deleted_at')->whereIn('origem_chave', $chaves)
                ->pluck('origem_chave')
                ->each(function ($chave) use (&$out, $porChave) {
                    $contato = $porChave[(string) $chave];
                    $out[$contato] = ['situacao' => 'atrasada', 'meses' => $out[$contato]['meses'] + 1];
                });
        }

        return $out;
    }

    /**
     * Últimas mensalidades da associada (as faturas e o título de cada uma no Financeiro).
     *
     * @return list<array{numero: string, vencimento: string, valor: float, situacao: string}>
     */
    public function historico(Associada $associada, int $limite = 12): array
    {
        $biz = (int) $associada->business_id;
        if (! $this->temTabelas()) {
            return [];
        }
        $assinaturas = array_keys($this->assinaturasDeMensalidade($biz, [(int) $associada->contact_id]));
        if ($assinaturas === []) {
            return [];
        }
        $faturas = Invoice::query()->where('business_id', $biz)->whereIn('subscription_id', $assinaturas)
            ->orderByDesc('vencimento')->limit($limite)->get(['id', 'numero_documento', 'vencimento', 'valor', 'status']);
        $titulos = DB::table('fin_titulos')->where('business_id', $biz)->whereNull('deleted_at')
            ->whereIn('origem_chave', $faturas->map(fn (Invoice $f) => NovoTituloAReceber::chave('recurring', (int) $f->id))->all())
            ->get(['origem_chave', 'status', 'vencimento'])->keyBy('origem_chave');
        $hoje = Carbon::today()->toDateString();

        return $faturas->map(function (Invoice $f) use ($titulos, $hoje) {
            $t = $titulos->get(NovoTituloAReceber::chave('recurring', (int) $f->id));
            $vence = Carbon::parse($f->getAttribute('vencimento'))->toDateString();
            $situacao = match (true) {
                $t === null => 'sem_titulo',
                $t->status === 'quitado' => 'paga',
                $t->status === 'cancelado' => 'cancelada',
                $vence < $hoje => 'atrasada',
                default => 'aberta',
            };

            return [
                'numero' => (string) $f->getAttribute('numero_documento'),
                'vencimento' => $vence,
                'valor' => (float) $f->getAttribute('valor'),
                'situacao' => $situacao,
            ];
        })->values()->all();
    }

    /** Próximo vencimento no dia combinado: este mês se ainda não passou, senão o próximo. */
    public static function proximoVencimento(int $dia, ?Carbon $hoje = null): Carbon
    {
        $hoje = ($hoje ?? Carbon::today())->copy()->startOfDay();
        $dia = max(1, min(28, $dia));
        $neste = $hoje->copy()->day($dia);

        return $neste->gte($hoje) ? $neste : $hoje->copy()->startOfMonth()->addMonth()->day($dia);
    }

    private function plano(Associacao $associacao, float $valor): Plan
    {
        $biz = (int) $associacao->business_id;
        $nome = Str::limit('Mensalidade '.$associacao->nome, 180, '');
        /** @var Plan|null $plano */
        $plano = Plan::query()->where('business_id', $biz)->where('slug', self::PREFIXO_PLANO.$associacao->id)->first();
        if ($plano === null) {
            return Plan::query()->create([
                'business_id' => $biz,
                'slug' => self::PREFIXO_PLANO.$associacao->id,
                'name' => $nome,
                'description' => 'Mensalidade das associadas (ADR 0470). Valor e dia vêm da ficha da associação.',
                'valor' => $valor,
                'ciclo' => 'mensal',
                'trial_days' => 0,
                'ativo' => true,
                'metadata' => ['origem' => 'mensalidade_associacao', 'associacao_id' => (int) $associacao->id],
            ]);
        }
        // Valor novo na ficha vale para as próximas faturas; fatura já gerada não muda.
        if (round((float) $plano->valor, 2) !== $valor || $plano->name !== $nome) {
            $plano->forceFill(['valor' => $valor, 'name' => $nome, 'ativo' => true])->save();
        }

        return $plano;
    }
    /** Reaproveita a assinatura viva da associada neste plano; senão cria, vencendo no dia da ficha. */
    private function assinatura(Associada $associada, Associacao $associacao, Plan $plano, float $valor): Subscription
    {
        $biz = (int) $associada->business_id;
        /** @var Subscription|null $viva */
        $viva = Subscription::query()->where('business_id', $biz)->where('plan_id', (int) $plano->id)
            ->where('contact_id', (int) $associada->contact_id)
            ->whereIn('status', ['active', 'past_due', 'trialing', 'paused'])
            ->orderByDesc('id')->first();
        if ($viva !== null) {
            return $viva;
        }

        $vence = self::proximoVencimento((int) ($associacao->mensalidade_dia ?? self::DIA_PADRAO));
        $r = $this->assinaturas->criar($biz, [
            'plan_id' => (int) $plano->id,
            'contact_id' => (int) $associada->contact_id,
            'status' => 'active',
            'start_date' => $vence->toDateString(),
            'payment_method' => 'pix',
            'metadata' => [
                'origem' => 'mensalidade_associacao',
                'associacao_id' => (int) $associacao->id,
                'associada_id' => (int) $associada->id,
                'ciclo' => 'mensal',
                'valor' => $valor,
            ],
        ]);
        if (empty($r['ok'])) {
            throw new DomainException((string) ($r['error'] ?? 'Não foi possível criar a assinatura da mensalidade.'));
        }
        /** @var Subscription $nova */
        $nova = $r['subscription'];
        // A 1ª mensalidade vence no dia combinado (o criar() da Cobrança Recorrente põe 1 ciclo depois).
        $nova->forceFill(['next_due_date' => $vence->toDateString()])->save();

        return $nova;
    }

    /**
     * Assinaturas de mensalidade (não canceladas) dos contatos: id da assinatura → contato.
     *
     * @param list<int> $contactIds
     * @return array<int, int>
     */
    private function assinaturasDeMensalidade(int $businessId, array $contactIds): array
    {
        $out = [];
        foreach (array_chunk(array_values(array_unique(array_map('intval', $contactIds))), 1000) as $lote) {
            $this->rb->assinaturasAtivasPorPrefixoDePlano($businessId, self::PREFIXO_PLANO, $lote)
                ->each(function ($r) use (&$out) {
                    $out[(int) $r->id] = (int) $r->contact_id;
                });
        }

        return $out;
    }

    /**
     * O título a receber da fatura DA MENSALIDADE, pela porta do Financeiro (idempotente pela origem).
     *
     * EXCEÇÃO ESTREITA E EXPLÍCITA — [W] 2026-12-02, opção (a) da ADR 0470: só a mensalidade das
     * associadas lança título mesmo com `recurringbilling.titulo_no_financeiro` desligada. A flag
     * continua desligada para TODOS os outros planos: o gerador da Cobrança Recorrente segue
     * chamando a {@see \Modules\RecurringBilling\Services\TituloDaFatura}, que respeita a flag.
     * Este método só é chamado por {@see self::gerar()}, para faturas de assinatura com plano
     * `mensalidade-associacao-*`. Mesma chave de origem `recurring:<fatura>`: ligar a flag depois
     * não cria título em dobro.
     */
    private function lancarTituloDaMensalidadeIgnorandoFlag(Invoice $fatura, Associacao $associacao, string $nomeAssociada): ?Titulo
    {
        $biz = (int) $fatura->getAttribute('business_id');
        // Na empresa dona do SaaS a cobrança paga já vira título PG- (mesma regra da TituloDaFatura).
        if ($biz === (int) config('app.saas_owner_business_id')) {
            return null;
        }
        $vence = Carbon::parse($fatura->getAttribute('vencimento'));
        $numero = (string) $fatura->getAttribute('numero_documento');

        return app(CriaTituloAReceber::class)->criarAReceber(new NovoTituloAReceber(
            businessId: $biz,
            contatoId: $fatura->getAttribute('contact_id') !== null ? (int) $fatura->getAttribute('contact_id') : null,
            valor: (string) $fatura->getAttribute('valor'),
            vencimento: $vence,
            // O nome da associada na descrição deixa a busca da lista do Financeiro achar a mensalidade dela.
            descricao: Str::limit(trim("Mensalidade {$associacao->nome} · {$nomeAssociada} · {$numero}"), 250, ''),
            origemTipo: 'recurring',
            origemId: (int) $fatura->getKey(),
            competenciaMes: $vence->format('Y-m'),
            observacoes: "Mensalidade da associada (fatura {$numero}, Cobrança Recorrente)",
            metadata: [
                'source' => 'mensalidade_associacao',
                'rb_invoice_id' => (int) $fatura->getKey(),
                'rb_subscription_id' => (int) $fatura->getAttribute('subscription_id'),
                'associacao_id' => (int) $associacao->id,
                'numero_documento' => $numero,
            ],
        ));
    }

    /**
     * Títulos de mensalidade dos contatos (faturas das assinaturas `mensalidade-associacao-*`), lidos
     * do Financeiro. Cada linha: id, cliente_id, status, valor_total, valor_aberto, vencimento,
     * competencia_mes. É a mesma fonte da {@see self::situacoes()}.
     *
     * @param list<int> $contactIds
     * @return \Illuminate\Support\Collection<int, object>
     */
    public function titulosDeMensalidade(int $businessId, array $contactIds): \Illuminate\Support\Collection
    {
        if ($contactIds === [] || ! $this->temTabelas()) {
            return collect();
        }
        $assinaturas = $this->assinaturasDeMensalidade($businessId, $contactIds);
        if ($assinaturas === []) {
            return collect();
        }
        $chaves = $this->rb->idsDasFaturas($businessId, array_keys($assinaturas))->map(fn ($id) => NovoTituloAReceber::chave('recurring', (int) $id))->all();
        $out = collect();
        foreach (array_chunk($chaves, 1000) as $lote) {
            $out = $out->merge(DB::table('fin_titulos')->where('business_id', $businessId)->where('tipo', 'receber')
                ->whereNull('deleted_at')->whereIn('origem_chave', $lote)
                ->get(['id', 'cliente_id', 'status', 'valor_total', 'valor_aberto', 'vencimento', 'competencia_mes']));
        }

        return $out->values();
    }

    /**
     * "Marcar como pago": quita no Financeiro os títulos de mensalidade ABERTOS da associada, com uma
     * baixa (`fin_titulo_baixas`) em cada um — o mesmo registro da baixa da Visão Unificada do
     * Financeiro (quitação total, conta ativa da empresa). Nenhuma marca local: quem diz que está
     * pago é o Financeiro.
     *
     * @return array{titulos: int, valor: float}
     */
    public function pagar(Associada $associada, int $autor, string $meio = 'pix'): array
    {
        $biz = (int) $associada->business_id;
        $abertos = $this->titulosDeMensalidade($biz, [(int) $associada->contact_id])
            ->filter(fn ($t) => in_array($t->status, ['aberto', 'parcial'], true) && (float) $t->valor_aberto > 0)->values();
        if ($abertos->isEmpty()) {
            return ['titulos' => 0, 'valor' => 0.0];
        }
        // US-ASSOC-032: a baixa cai na "Conta que recebe" da regra da mensalidade; sem ela, a regra
        // antiga (a primeira conta da empresa, a de boleto antes).
        $contaId = $this->contaQueRecebe($biz, (int) $associada->associacao_id);
        if ($contaId === null) {
            throw new DomainException('Cadastre uma conta bancária no Financeiro para registrar o recebimento.');
        }
        $conta = (object) ['id' => $contaId];
        $meio = in_array($meio, Titulo::FORMAS_PAGAMENTO, true) ? $meio : 'pix';
        $total = 0.0;
        DB::transaction(function () use ($abertos, $biz, $conta, $meio, $autor, &$total) {
            foreach ($abertos as $t) {
                /** @var Titulo $titulo */
                $titulo = Titulo::query()->where('business_id', $biz)->lockForUpdate()->findOrFail((int) $t->id);
                if (! in_array($titulo->status, ['aberto', 'parcial'], true)) {
                    continue;
                }
                $valor = (float) $titulo->valor_aberto;
                \Modules\Financeiro\Models\TituloBaixa::query()->create([
                    'business_id' => $biz,
                    'titulo_id' => (int) $titulo->id,
                    'conta_bancaria_id' => (int) $conta->id,
                    'valor_baixa' => $valor,
                    'data_baixa' => now()->toDateString(),
                    'meio_pagamento' => $meio,
                    'idempotency_key' => (string) Str::uuid(),
                    'observacoes' => 'Mensalidade recebida (Associação › Mensalidades)',
                    'created_by' => $autor,
                ]);
                $titulo->forceFill(['valor_aberto' => 0, 'status' => 'quitado', 'updated_by' => $autor])->save();
                $total += $valor;
            }
        });

        return ['titulos' => $abertos->count(), 'valor' => round($total, 2)];
    }

    /**
     * Contas bancárias do Financeiro desta empresa, para a "Conta que recebe" (US-ASSOC-032).
     * Nome da conta vem do núcleo (`accounts.name`), com banco e agência para diferenciar.
     *
     * @return list<array{id: int, nome: string}>
     */
    public function contasDoFinanceiro(int $businessId): array
    {
        if (! DB::getSchemaBuilder()->hasTable('fin_contas_bancarias')) {
            return [];
        }
        $temContas = DB::getSchemaBuilder()->hasTable('accounts');

        return DB::table('fin_contas_bancarias as c')
            ->when($temContas, fn ($q) => $q->leftJoin('accounts as a', function ($j) {
                $j->on('a.id', '=', 'c.account_id')->on('a.business_id', '=', 'c.business_id');
            }))
            ->where('c.business_id', $businessId)->whereNull('c.deleted_at')
            ->orderByDesc('c.ativo_para_boleto')->orderBy('c.id')
            ->get($temContas ? ['c.id', 'c.banco_codigo', 'c.agencia', 'a.name as nome'] : ['c.id', 'c.banco_codigo', 'c.agencia'])
            ->map(function ($c) {
                $nome = trim((string) ($c->nome ?? ''));
                $extra = trim(implode(' · ', array_filter([$c->banco_codigo ? 'banco '.$c->banco_codigo : null, $c->agencia ? 'ag. '.$c->agencia : null])));

                return ['id' => (int) $c->id, 'nome' => trim(($nome !== '' ? $nome : 'Conta #'.$c->id).($extra !== '' ? ' · '.$extra : ''))];
            })->values()->all();
    }

    /**
     * A conta que recebe a mensalidade da associação: a escolhida na regra, se ainda for desta empresa
     * e não estiver apagada; senão a primeira conta da empresa (regra anterior). Null = sem conta.
     */
    public function contaQueRecebe(int $businessId, int $associacaoId): ?int
    {
        $contas = $this->contasDoFinanceiro($businessId);
        if ($contas === []) {
            return null;
        }
        $escolhida = (int) (Associacao::query()->where('business_id', $businessId)->whereKey($associacaoId)->value('mensalidade_conta_id') ?? 0);
        foreach ($contas as $c) {
            if ($c['id'] === $escolhida) {
                return $escolhida;
            }
        }

        return $contas[0]['id'];
    }

    /**
     * "Gerar para novas associadas" (US-ASSOC-032): com a chave ligada e valor na regra, a associada
     * ativa ganha a assinatura da mensalidade na hora. Desligada (ou sem valor), não faz nada (null).
     * Regra recusada (sem Financeiro etc.) sobe como DomainException para quem chamou avisar.
     *
     * @return array{assinatura_id: int, vencimento: string, titulos: int}|null
     */
    public function gerarSeAutomatica(Associada $associada): ?array
    {
        $associacao = Associacao::query()->where('business_id', (int) $associada->business_id)->find((int) $associada->associacao_id);
        if ($associacao === null || ! $associacao->mensalidade_auto || (float) ($associacao->mensalidade_valor ?? 0) <= 0 || $associada->situacao !== 'ativa') {
            return null;
        }

        return $this->gerar($associada);
    }

    /** "Suspender": pausa a assinatura de mensalidade na Cobrança Recorrente (não gera mais fatura). */
    public function suspender(Associada $associada): int
    {
        $biz = (int) $associada->business_id;
        $n = 0;
        foreach (array_keys($this->assinaturasDeMensalidade($biz, [(int) $associada->contact_id])) as $id) {
            $r = $this->assinaturas->pausar($biz, (int) $id, null, 'Suspensa em Associação › Mensalidades');
            if (! empty($r['ok'])) {
                $n++;
            }
        }

        return $n;
    }

    private function temTabelas(): bool
    {
        return DB::getSchemaBuilder()->hasTable('rb_subscriptions') && DB::getSchemaBuilder()->hasTable('fin_titulos');
    }
}
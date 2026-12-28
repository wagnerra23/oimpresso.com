<?php

declare(strict_types=1);

namespace Modules\Associacoes\Services;

use App\Services\Funcoes\FuncoesDaEmpresa;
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

    public const AVISO_ISENTA = 'Associado isento: não há mensalidade para gerar.';

    public const AVISO_SUSPENSA = 'A mensalidade está suspensa. Retome antes de gerar.';

    public function __construct(
        private readonly AssinaturaService $assinaturas,
        private readonly InvoiceGeneratorService $faturas,
        private readonly RegistrosDaCobrancaRecorrente $rb,
    ) {}

    /**
     * Cria (ou reaproveita) plano e assinatura e lança no Financeiro a mensalidade que vence.
     *
     * @return array{assinatura_id: int, vencimento: string, titulos: int, novos: int}
     */
    public function gerar(Associada $associada): array
    {
        $biz = (int) $associada->business_id;
        /** @var Associacao $associacao */
        $associacao = Associacao::query()->where('business_id', $biz)->findOrFail((int) $associada->associacao_id);

        if ($associada->situacao !== 'ativa') {
            throw new DomainException('Associado desligado não gera mensalidade.');
        }
        if ($this->suspensa($associada)) {
            throw new DomainException(self::AVISO_SUSPENSA);
        }

        // Categoria, isenção e desconto social decidem o valor de cada um.
        $valor = app(CategoriasEValores::class)->valorDe($associada, $associacao);
        if ($valor <= 0 && ($associada->categoria_id !== null || $associada->desconto_pct !== null)) {
            throw new DomainException(self::AVISO_ISENTA);
        }
        if ($valor <= 0) {
            throw new DomainException('Defina o valor da mensalidade na ficha da associação.');
        }
        if (! app()->bound(CriaTituloAReceber::class)) {
            throw new DomainException('O Financeiro não está ativo: a mensalidade precisa dele para virar conta a receber.');
        }

        return DB::transaction(function () use ($associada, $associacao, $biz, $valor) {
            // Um pedido por vez na associação: dois "Gerar" ao mesmo tempo não criam dois planos, duas
            // assinaturas nem dois títulos do mesmo mês. A trava vem antes de qualquer leitura.
            Associacao::query()->where('business_id', $biz)->whereKey((int) $associacao->id)->lockForUpdate()->first(['id']);
            $antes = $this->titulosDeMensalidade($biz, [(int) $associada->contact_id])->count();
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
            $aVencer = null;
            Invoice::query()->where('business_id', $biz)->where('subscription_id', (int) $assinatura->id)
                ->whereIn('status', ['open', 'overdue'])->orderBy('vencimento')->get()
                ->each(function (Invoice $fatura) use ($associacao, $nome, &$titulos, &$aVencer) {
                    if ($this->lancarTituloDaMensalidadeIgnorandoFlag($fatura, $associacao, $nome) !== null) {
                        $titulos++;
                    }
                    $dia = Carbon::parse($fatura->getAttribute('vencimento'))->toDateString();
                    if ($aVencer === null && $dia >= Carbon::today()->toDateString()) {
                        $aVencer = $dia;
                    }
                });

            return [
                'assinatura_id' => (int) $assinatura->id,
                // O que já está em aberto vence antes da próxima cobrança da assinatura.
                'vencimento' => $aVencer ?? Carbon::parse($assinatura->fresh()?->next_due_date ?? $assinatura->next_due_date)->toDateString(),
                'titulos' => $titulos,
                // A Cobrança Recorrente pode ter lançado o título ao gerar a fatura: conta pela diferença.
                'novos' => max(0, $this->titulosDeMensalidade($biz, [(int) $associada->contact_id])->count() - $antes),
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
        // Valor igual ao da associação usa o plano dela; valor próprio (categoria ou desconto) usa um
        // plano por valor, para mudar um associado não mexer na cobrança dos outros.
        $proprio = round((float) ($associacao->mensalidade_valor ?? 0), 2) !== $valor;
        $slug = self::PREFIXO_PLANO.$associacao->id.($proprio ? '-v'.(int) round($valor * 100) : '');
        /** @var Plan|null $plano */
        $plano = Plan::query()->where('business_id', $biz)->where('slug', $slug)->first();
        if ($plano === null) {
            return Plan::query()->create([
                'business_id' => $biz,
                'slug' => $slug,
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
        $mudouValor = round((float) $plano->valor, 2) !== $valor;
        if ($mudouValor || $plano->name !== $nome) {
            $plano->forceFill(['valor' => $valor, 'name' => $nome, 'ativo' => true])->save();
        }
        if ($mudouValor) {
            $this->levarValorAosContratos($biz, (int) $plano->id, $valor);
        }

        return $plano;
    }

    /** O contrato novo guarda o próprio preço: quando a associação muda o dela, ele muda junto, como quem já era associado. */
    private function levarValorAosContratos(int $biz, int $planoId, float $valor): void
    {
        Subscription::query()->where('business_id', $biz)->where('plan_id', $planoId)->where('status', '!=', 'canceled')
            ->chunkById(500, function ($contratos) use ($valor): void {
                foreach ($contratos as $s) {
                    $meta = (array) $s->metadata;
                    if (round((float) ($meta['valor'] ?? 0), 2) !== $valor) {
                        unset($meta['valor_cheio']); // o valor cheio passa a ser este
                        $s->forceFill(['metadata' => ['valor' => $valor] + $meta])->save();
                    }
                }
            });
    }

    /** Reaproveita a assinatura viva da associada neste plano; senão cria, vencendo no dia da ficha. */
    private function assinatura(Associada $associada, Associacao $associacao, Plan $plano, float $valor): Subscription
    {
        $biz = (int) $associada->business_id;
        /** @var Subscription|null $viva */
        $viva = Subscription::query()->where('business_id', $biz)->whereIn('plan_id', $this->planosDaAssociacao($biz, (int) $associacao->id))
            ->where('contact_id', (int) $associada->contact_id)
            ->whereIn('status', ['active', 'past_due', 'trialing', 'paused'])
            ->orderByDesc('id')->lockForUpdate()->first();
        if ($viva !== null) {
            // Mudou a categoria ou o desconto: a mesma assinatura passa para o plano do valor novo.
            if ((int) $viva->plan_id !== (int) $plano->id) {
                $viva->forceFill(['plan_id' => (int) $plano->id, 'metadata' => ['valor' => $valor] + (array) $viva->metadata])->save();
            }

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
     * Financeiro (quitação total, conta ativa da empresa). Só o que já venceu ou vence até o fim deste
     * mês: um segundo clique não acha mais nada e não baixa o mês seguinte. Receber adiantado é escolha
     * dita na tela, que manda o título exato em $adiantar; repetir o mesmo pedido também não anda para o
     * próximo. Nenhuma marca local: quem diz que está pago é o Financeiro.
     *
     * @param  list<int>  $adiantar  títulos a vencer que a pessoa escolheu receber agora
     * @return array{titulos: int, valor: float, a_vencer: int}
     */
    public function pagar(Associada $associada, int $autor, string $meio = 'pix', array $adiantar = []): array
    {
        $biz = (int) $associada->business_id;
        $abertos = $this->titulosDeMensalidade($biz, [(int) $associada->contact_id])
            ->filter(fn ($t) => in_array($t->status, ['aberto', 'parcial'], true) && (float) $t->valor_aberto > 0)
            ->sortBy(fn ($t) => [(string) $t->vencimento, (int) $t->id])->values();
        $aVencer = $abertos->reject(fn ($t) => $this->devido($t));
        $abertos = $abertos->filter(fn ($t) => $this->devido($t) || in_array((int) $t->id, $adiantar, true))->values();
        if ($abertos->isEmpty()) {
            return ['titulos' => 0, 'valor' => 0.0, 'a_vencer' => $aVencer->count()];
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
        $quitados = 0;
        DB::transaction(function () use ($abertos, $biz, $conta, $meio, $autor, &$total, &$quitados) {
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
                $quitados++;
            }
        });

        return ['titulos' => $quitados, 'valor' => round($total, 2), 'a_vencer' => 0];
    }

    /** Venceu ou vence até o fim deste mês. */
    private function devido(object $titulo): bool
    {
        return substr((string) $titulo->vencimento, 0, 10) <= Carbon::today()->endOfMonth()->toDateString();
    }

    /**
     * A próxima mensalidade a vencer, só para quem não deve nada: é o que a tela oferece receber adiantado.
     *
     * @param  \Illuminate\Support\Collection<int, object>  $titulos  de uma associada
     * @return array{id: int, vencimento: string, valor: float}|null
     */
    public function adiantavel(\Illuminate\Support\Collection $titulos): ?array
    {
        $abertos = $titulos->filter(fn ($t) => in_array($t->status, ['aberto', 'parcial'], true) && (float) $t->valor_aberto > 0)
            ->sortBy(fn ($t) => [(string) $t->vencimento, (int) $t->id]);
        $t = $abertos->first();
        if ($t === null || $this->devido($t)) {
            return null;
        }

        return ['id' => (int) $t->id, 'vencimento' => substr((string) $t->vencimento, 0, 10), 'valor' => (float) $t->valor_aberto];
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
     * @return array{assinatura_id: int, vencimento: string, titulos: int, novos: int}|null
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

    /** "Retomar": volta a cobrar a partir do próximo vencimento. Os meses parados não são cobrados. */
    public function retomar(Associada $associada): int
    {
        if ($associada->situacao !== 'ativa') {
            throw new DomainException('Associado desligado não retoma a mensalidade.');
        }
        $biz = (int) $associada->business_id;
        $n = 0;
        foreach ($this->suspensas($biz, [(int) $associada->contact_id]) as $id => $contato) {
            $r = $this->assinaturas->retomar($biz, (int) $id);
            if (! empty($r['ok'])) {
                $n++;
            }
        }

        return $n;
    }

    /**
     * Encerra a cobrança de quem saiu: cancela toda assinatura de mensalidade do contato, também a
     * suspensa. Nenhum título já lançado muda: o que ficou em aberto continua no Financeiro e quem
     * decide se cobra ou cancela é a diretoria.
     *
     * @return array{assinaturas: int, em_aberto: int}
     */
    public function encerrar(Associada $associada, string $motivo = 'Desligada da associação'): array
    {
        if (! $this->temTabelas()) {
            return ['assinaturas' => 0, 'em_aberto' => 0];
        }
        $biz = (int) $associada->business_id;
        $contato = (int) $associada->contact_id;
        $emAberto = $this->titulosDeMensalidade($biz, [$contato])
            ->filter(fn ($t) => in_array($t->status, ['aberto', 'parcial'], true) && (float) $t->valor_aberto > 0)->count();
        $ids = Subscription::query()->where('business_id', $biz)->where('contact_id', $contato)
            ->where('status', '!=', 'canceled')
            ->whereIn('plan_id', $this->planosDeMensalidade($biz))->pluck('id');
        $n = 0;
        foreach ($ids as $id) {
            $r = $this->assinaturas->cancelar($biz, (int) $id, $motivo);
            if (! empty($r['ok'])) {
                $n++;
            }
        }

        return ['assinaturas' => $n, 'em_aberto' => $emAberto];
    }

    /** Tem assinatura de mensalidade que ainda gera cobrança? */
    public function cobrando(Associada $associada): bool
    {
        return $this->temTabelas() && Subscription::query()->where('business_id', (int) $associada->business_id)->where('contact_id', (int) $associada->contact_id)
            ->whereIn('status', ['active', 'past_due', 'trialing'])->whereIn('plan_id', $this->planosDeMensalidade((int) $associada->business_id))->exists();
    }

    /** A única assinatura de mensalidade da associada está suspensa? */
    public function suspensa(Associada $associada): bool
    {
        return $this->suspensas((int) $associada->business_id, [(int) $associada->contact_id]) !== [];
    }

    /**
     * Assinaturas de mensalidade suspensas dos contatos: id da assinatura → contato.
     *
     * @param list<int> $contactIds
     * @return array<int, int>
     */
    public function suspensas(int $businessId, array $contactIds): array
    {
        if ($contactIds === [] || ! $this->temTabelas()) {
            return [];
        }
        $out = [];
        $planos = $this->planosDeMensalidade($businessId);
        foreach (array_chunk($contactIds, 1000) as $lote) {
            Subscription::query()->where('business_id', $businessId)->where('status', 'paused')
                ->whereIn('plan_id', $planos)->whereIn('contact_id', $lote)->get(['id', 'contact_id'])
                ->each(function (Subscription $s) use (&$out) {
                    $out[(int) $s->id] = (int) $s->contact_id;
                });
        }

        return $out;
    }

    /**
     * Acerta a cobrança já existente com o valor de hoje (mudou a categoria, o desconto acabou). Isento
     * para de ser cobrado. Fatura e título já lançados não mudam.
     *
     * @return string igual|mudou|encerrou
     */
    public function ajustar(Associada $associada): string
    {
        if (! $this->temTabelas() || $associada->situacao !== 'ativa') {
            return 'igual';
        }
        $biz = (int) $associada->business_id;
        $associacao = Associacao::withoutGlobalScopes()->where('business_id', $biz)->findOrFail((int) $associada->associacao_id); // SUPERADMIN: também roda no comando, sem sessão; empresa explícita.
        $viva = Subscription::query()->where('business_id', $biz)->whereIn('plan_id', $this->planosDaAssociacao($biz, (int) $associacao->id))
            ->where('contact_id', (int) $associada->contact_id)->whereIn('status', ['active', 'past_due', 'trialing', 'paused'])->latest('id')->first();
        if ($viva === null) {
            return 'igual';
        }
        $valor = app(CategoriasEValores::class)->valorDe($associada, $associacao);
        if ($valor <= 0) {
            if ($associada->categoria_id === null && $associada->desconto_pct === null) {
                return 'igual'; // a associação ficou sem valor na ficha: não é isenção
            }
            $this->encerrar($associada, 'Associado isento');

            return 'encerrou';
        }
        $antes = (int) $viva->plan_id;
        DB::transaction(fn () => $this->assinatura($associada, $associacao, $this->plano($associacao, $valor), $valor));

        return (int) $viva->fresh()?->plan_id === $antes ? 'igual' : 'mudou';
    }

    /** @return list<int> o plano da associação e os de valor próprio dela */
    private function planosDaAssociacao(int $businessId, int $associacaoId): array
    {
        $slug = self::PREFIXO_PLANO.$associacaoId;

        return Plan::query()->where('business_id', $businessId)->where(fn ($q) => $q->where('slug', $slug)->orWhere('slug', 'like', $slug.'-v%'))
            ->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    /** @return list<int> */
    private function planosDeMensalidade(int $businessId): array
    {
        return Plan::query()->where('business_id', $businessId)->where('slug', 'like', self::PREFIXO_PLANO.'%')
            ->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    private function temTabelas(): bool
    {
        return DB::getSchemaBuilder()->hasTable('rb_subscriptions') && DB::getSchemaBuilder()->hasTable('fin_titulos');
    }
}
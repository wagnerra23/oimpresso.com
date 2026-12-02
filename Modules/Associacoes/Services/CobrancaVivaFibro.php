<?php

declare(strict_types=1);

namespace Modules\Associacoes\Services;

use App\Services\VivaFibro\Planos;
use App\Utils\ContactUtil;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\RecurringBilling\Models\Plan;
use Modules\RecurringBilling\Models\Subscription;
use Modules\RecurringBilling\Services\AssinaturaService;
use RuntimeException;

/**
 * Cobrança dos planos VivaFibro (US-ASSOC-018 · ADR 0471).
 *
 * Preço pela faixa de associados ativos, 30 dias grátis, anual = 10 meses, sem fidelidade, acima
 * da última faixa sob consulta. A tabela mora SÓ em config('vivafibro') e é lida por
 * {@see Planos} (C1-04: nenhum valor fora da tabela aprovada; nada fixo neste arquivo).
 * Reusa a cobrança recorrente do oimpresso (RecurringBilling): um plano por plano × faixa × ciclo
 * na empresa que vende, a associação como cliente pelo CNPJ e uma assinatura em trial.
 * Inadimplente (past_due/canceled) perde o Premium sem apagar nada ({@see self::suspensa()}).
 */
class CobrancaVivaFibro
{
    public function __construct(
        private readonly AssinaturaService $assinaturas,
        private readonly AgregadoDaRede $agregado,
    ) {}

    /** Índice da faixa (0, 1, 2) ou null acima da última (sob consulta). */
    public static function faixa(int $ativos): ?int
    {
        return Planos::faixa($ativos);
    }

    /** Valor da cobrança no ciclo; null quando é sob consulta ou o plano não existe. */
    public static function valor(string $plano, int $ativos, string $ciclo): ?float
    {
        if (! self::planoExiste($plano) || ! in_array($ciclo, self::ciclos(), true)) {
            return null;
        }

        return Planos::valor($plano, $ativos, $ciclo);
    }

    /** @return list<string> */
    public static function ciclos(): array
    {
        return array_keys((array) config('vivafibro.ciclos'));
    }

    public static function planoExiste(string $plano): bool
    {
        return is_array(config("vivafibro.planos.{$plano}"));
    }

    public static function trialDias(): int
    {
        return (int) config('vivafibro.trial_dias');
    }

    /**
     * Associados ativos que contam para a faixa. Só o número sai da empresa da associação, e pelo
     * único leitor de outra empresa, o {@see AgregadoDaRede} (ADR 0464 D4).
     */
    public function ativos(int $empresaDaRede, object $a): int
    {
        return (int) ($this->agregado->porAssociacao($empresaDaRede, [(int) $a->id])[0]['ativas'] ?? 0);
    }

    /** @return array<string, mixed> Resumo para o dossiê. */
    public function resumo(int $empresaDaRede, int $associacaoId): array
    {
        $a = DB::table('assoc_associacoes')->where('business_id', $empresaDaRede)->where('id', $associacaoId)->first();
        $ativos = $a ? $this->ativos($empresaDaRede, $a) : 0;
        $assinatura = null;
        if ($a && ! empty($a->assinatura_id) && Schema::hasTable('rb_subscriptions')) {
            $s = DB::table('rb_subscriptions')->where('business_id', $empresaDaRede)->where('id', (int) $a->assinatura_id)->first(['id', 'status', 'next_due_date', 'plan_id']);
            if ($s) {
                $assinatura = [
                    'id' => (int) $s->id,
                    'status' => (string) $s->status,
                    'vence' => $s->next_due_date,
                    'plano' => (string) (DB::table('rb_plans')->where('id', $s->plan_id)->value('name') ?? ''),
                ];
            }
        }
        $faixa = self::faixa($ativos);

        return [
            'ativos' => $ativos,
            'faixa' => $faixa === null ? null : Planos::faixas()[$faixa],
            'precos' => [
                'associacao' => ['mensal' => self::valor('associacao', $ativos, 'mensal'), 'anual' => self::valor('associacao', $ativos, 'anual')],
                'premium' => ['mensal' => self::valor('premium', $ativos, 'mensal'), 'anual' => self::valor('premium', $ativos, 'anual')],
            ],
            'assinatura' => $assinatura,
        ];
    }

    /** Gera (ou troca) a assinatura da associação, com 30 dias grátis. Devolve o id da assinatura. */
    public function assinar(int $empresaDaRede, int $associacaoId, string $plano, string $ciclo, int $usuario): int
    {
        if (! self::planoExiste($plano) || ! in_array($ciclo, self::ciclos(), true)) {
            throw new RuntimeException('Plano ou ciclo inválido.');
        }
        $a = DB::table('assoc_associacoes')->where('business_id', $empresaDaRede)->where('id', $associacaoId)->first();
        if ($a === null) {
            throw new RuntimeException('Associação não encontrada.');
        }
        $ativos = $this->ativos($empresaDaRede, $a);
        $valor = self::valor($plano, $ativos, $ciclo);
        if ($valor === null) {
            throw new RuntimeException('Acima da última faixa de associados ativos o preço é sob consulta.');
        }
        $faixa = (int) self::faixa($ativos);

        $planoRb = $this->planoDaFaixa($empresaDaRede, $plano, $faixa, $ciclo);

        $contato = $this->contato($empresaDaRede, $a, $usuario);

        if (! empty($a->assinatura_id)) {
            $this->assinaturas->cancelar($empresaDaRede, (int) $a->assinatura_id, 'troca de plano VivaFibro');
        }
        $r = $this->assinaturas->criar($empresaDaRede, [
            'plan_id' => $planoRb->id,
            'contact_id' => $contato,
            'status' => 'trialing',
            'start_date' => now()->addDays(self::trialDias())->toDateString(),
            'payment_method' => 'pix',
            'metadata' => ['origem' => 'vivafibro', 'associacao_id' => (int) $a->id, 'ciclo' => $ciclo, 'valor' => $valor],
        ]);
        if (empty($r['ok'])) {
            throw new RuntimeException((string) ($r['error'] ?? 'Não foi possível criar a assinatura.'));
        }
        $id = (int) $r['subscription']->id;
        DB::table('assoc_associacoes')->where('id', $a->id)->update(['assinatura_id' => $id, 'plano' => $plano, 'updated_at' => now()]);

        return $id;
    }

    /**
     * Plano do RecurringBilling para plano × faixa × ciclo, com o valor da tabela aprovada.
     * Se a tabela (config) mudou por decisão de [W], o plano passa a cobrar o valor novo.
     */
    public function planoDaFaixa(int $empresaDaRede, string $plano, int $faixa, string $ciclo): Plan
    {
        $valor = (float) (Planos::mensal($plano, $faixa) * Planos::meses($ciclo));
        $planoRb = Plan::firstOrCreate(
            ['business_id' => $empresaDaRede, 'slug' => "vivafibro-{$plano}-f{$faixa}-{$ciclo}"],
            [
                'name' => sprintf('VivaFibro %s · até %d ativos (%s)', (string) config("vivafibro.planos.{$plano}.nome"), Planos::faixas()[$faixa], $ciclo),
                'description' => 'Plano VivaFibro (WR Sistemas). Teste grátis; sem fidelidade.',
                'valor' => $valor,
                'ciclo' => $ciclo,
                'trial_days' => self::trialDias(),
                'ativo' => true,
                'metadata' => ['origem' => 'vivafibro', 'plano' => $plano, 'faixa' => $faixa],
            ]
        );
        if (abs((float) $planoRb->valor - $valor) > 0.001) {
            $planoRb->update(['valor' => $valor]);
        }

        return $planoRb;
    }

    /**
     * Virada de ciclo (C1-03 · ADR 0471 D2), diária antes do rb:generate-invoices:
     *  - teste que acabou vira assinatura ativa com a 1ª mensalidade vencendo no último dia do
     *    teste (pré-pago); sem pagamento, a empresa fica só leitura até pagar;
     *  - perto do vencimento, a faixa é recalculada pelos associados ativos de hoje e o próximo
     *    ciclo já sai na faixa nova. A faixa nunca muda no meio de um ciclo já cobrado.
     *
     * @return array{ativadas: int, reajustadas: int}
     */
    public function virarCiclo(int $empresaDaRede, ?Carbon $hoje = null, int $antecedenciaDias = 3): array
    {
        $hoje ??= Carbon::today();
        $ativadas = 0;
        $reajustadas = 0;
        $subs = Subscription::query()->withoutGlobalScopes() // SUPERADMIN: cron da empresa vendedora, filtrada abaixo.
            ->where('business_id', $empresaDaRede)->whereIn('status', ['trialing', 'active'])->get();
        foreach ($subs as $sub) {
            $meta = (array) ($sub->metadata ?? []);
            if (($meta['origem'] ?? null) !== 'vivafibro') {
                continue;
            }
            if ($sub->status === 'trialing') {
                if (Carbon::parse((string) $sub->start_date)->lte($hoje)) {
                    $sub->forceFill(['status' => 'active', 'next_due_date' => Carbon::parse((string) $sub->start_date)->toDateString()])->save();
                    $ativadas++;
                }

                continue;
            }
            $vence = Carbon::parse((string) $sub->next_due_date);
            if ($vence->gt($hoje->copy()->addDays($antecedenciaDias)) || ($meta['faixa_conferida_para'] ?? null) === $vence->toDateString()) {
                continue;
            }
            $a = DB::table('assoc_associacoes')->where('business_id', $empresaDaRede)->where('id', (int) ($meta['associacao_id'] ?? 0))->first();
            $plano = (string) ($a->plano ?? '');
            $ciclo = (string) ($meta['ciclo'] ?? 'mensal');
            $faixa = $a !== null ? self::faixa($this->ativos($empresaDaRede, $a)) : null;
            if ($faixa !== null && self::planoExiste($plano)) {
                $novo = $this->planoDaFaixa($empresaDaRede, $plano, $faixa, $ciclo);
                if ((int) $sub->plan_id !== (int) $novo->id) {
                    $sub->plan_id = $novo->id;
                    $reajustadas++;
                }
                $meta['valor'] = (float) $novo->valor;
            }
            $meta['faixa_conferida_para'] = $vence->toDateString();
            $sub->metadata = $meta;
            $sub->save();
        }

        return ['ativadas' => $ativadas, 'reajustadas' => $reajustadas];
    }

    /**
     * A empresa da associação perde o Premium quando a assinatura da rede está vencida ou cancelada.
     * Lê só o status, pelo vínculo `empresa_id` (nenhum dado de associada cruza).
     */
    public static function suspensa(int $empresaDaAssociacao): bool
    {
        if (! Schema::hasTable('rb_subscriptions') || ! Schema::hasColumn('assoc_associacoes', 'assinatura_id')) {
            return false;
        }
        $vinculo = DB::table('assoc_associacoes')->where('empresa_id', $empresaDaAssociacao)->whereNotNull('assinatura_id')->first(['business_id', 'assinatura_id']);
        if ($vinculo === null) {
            return false;
        }
        $status = DB::table('rb_subscriptions')->where('business_id', (int) $vinculo->business_id)->where('id', (int) $vinculo->assinatura_id)->value('status');

        return in_array($status, ['past_due', 'canceled'], true);
    }

    private function contato(int $biz, object $a, int $usuario): int
    {
        $cnpj = preg_replace('/\D/', '', (string) $a->cnpj);
        if ($cnpj !== '') {
            $existente = DB::table('contacts')->where('business_id', $biz)->whereNull('deleted_at')->get(['id', 'tax_number'])
                ->first(fn ($c) => preg_replace('/\D/', '', (string) $c->tax_number) === $cnpj);
            if ($existente) {
                return (int) $existente->id;
            }
        }
        $r = app(ContactUtil::class)->createNewContact([
            'business_id' => $biz,
            'type' => 'customer',
            'name' => $a->nome,
            'supplier_business_name' => $a->nome,
            'tax_number' => $a->cnpj,
            'city' => $a->cidade,
            'state' => $a->uf ?: 'SC',
            'country' => 'Brasil',
            'mobile' => '',
            'created_by' => $usuario,
        ]);
        if (empty($r['success']) || empty($r['data'])) {
            throw new RuntimeException('Não foi possível cadastrar a associação como cliente.');
        }

        return (int) $r['data']->id;
    }
}

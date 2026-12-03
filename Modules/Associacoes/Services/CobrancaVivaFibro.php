<?php

declare(strict_types=1);

namespace Modules\Associacoes\Services;

use App\Services\VivaFibro\Planos;
use App\Utils\ContactUtil;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Modules\RecurringBilling\Models\Plan;
use Modules\RecurringBilling\Models\Subscription;
use Modules\RecurringBilling\Services\AssinaturaService;
use RuntimeException;

/**
 * Cobrança dos planos VivaFibro (US-ASSOC-018 · ADR 0476).
 *
 * Preço pela faixa de associados ativos, teste grátis (prazo em config/vivafibro.php), anual com
 * desconto (multiplicador em config/vivafibro.php), sem fidelidade, acima da última faixa sob consulta. A tabela mora SÓ em config('vivafibro') e é lida por
 * {@see Planos} (C1-04: nenhum valor fora da tabela aprovada; nada fixo neste arquivo).
 * Reusa a cobrança recorrente do oimpresso (RecurringBilling): um plano por plano × faixa × ciclo
 * na empresa que vende, a associação como cliente pelo CNPJ e uma assinatura em trial.
 * Inadimplente (past_due/canceled): ler nunca para — só a escrita, no middleware de só leitura (ADR 0476 D3).
 */
class CobrancaVivaFibro
{
    public function __construct(
        private readonly AssinaturaService $assinaturas,
        private readonly AgregadoDaPlataforma $agregado,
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
     * Ciclo da config (mensal/anual, o que a tela e o cadastro falam) no vocabulário do RecurringBilling
     * (rb_plans.ciclo é enum monthly/quarterly/semiannual/yearly/custom; o gerador de faturas avança o
     * vencimento por ele). Ciclo sem tradução é recusado: nunca gravar ciclo inválido (o MySQL não estrito
     * gravaria vazio e o anual seria cobrado todo mês).
     */
    public const CICLO_RECORRENTE = ['mensal' => 'monthly', 'anual' => 'yearly'];

    public static function cicloRecorrente(string $ciclo): string
    {
        return self::CICLO_RECORRENTE[$ciclo] ?? throw new RuntimeException("Ciclo VivaFibro sem tradução para o RecurringBilling: {$ciclo}");
    }

    /**
     * Associados ativos que contam para a faixa. Só o número sai da empresa da associação, e pelo
     * único leitor de outra empresa, o {@see AgregadoDaPlataforma} (ADR 0464 D4 · ADR 0469).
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

        $faixas = Planos::faixas();

        return [
            'ativos' => $ativos,
            'faixa' => $faixa === null ? null : $faixas[$faixa],
            // prazo, multiplicador do anual e última faixa vêm da config (a tela não escreve número)
            'trial_dias' => self::trialDias(),
            'meses_anual' => Planos::meses('anual'),
            'faixa_ultima' => (int) (end($faixas) ?: 0),
            'precos' => [
                'associacao' => ['mensal' => self::valor('associacao', $ativos, 'mensal'), 'anual' => self::valor('associacao', $ativos, 'anual')],
                'premium' => ['mensal' => self::valor('premium', $ativos, 'mensal'), 'anual' => self::valor('premium', $ativos, 'anual')],
            ],
            'assinatura' => $assinatura,
        ];
    }

    /** Gera (ou troca) a assinatura da associação, com o teste grátis da config. Devolve o id da assinatura. */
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

        // Trocar de plano NÃO reabre o teste grátis e nunca cobra retroativo:
        //  - em teste: mantém o fim do teste original;
        //  - ativa com vencimento futuro: herda o próximo vencimento (o período pago continua);
        //  - cancelada ou pausada (inclusive cancelada no teste): ciclo novo pré-pago, vencendo hoje;
        //  - atrasada ou com mensalidade em aberto: recusa até regularizar.
        $anterior = empty($a->assinatura_id) ? null : DB::table('rb_subscriptions')->where('business_id', $empresaDaRede)
            ->where('id', (int) $a->assinatura_id)->first(['id', 'status', 'start_date', 'next_due_date']);
        if ($anterior !== null) {
            $deve = DB::table('rb_invoices')->where('business_id', $empresaDaRede)->where('subscription_id', (int) $anterior->id)
                ->whereIn('status', ['open', 'overdue'])->whereNull('deleted_at')->exists();
            if ($anterior->status === 'past_due' || $deve) {
                throw new RuntimeException('Há mensalidade em aberto: regularize o pagamento antes de trocar de plano.');
            }
        }
        $emTeste = $anterior === null || $anterior->status === 'trialing';
        $herda = $anterior !== null && $anterior->status === 'active' && ! empty($anterior->next_due_date)
            && Carbon::parse((string) $anterior->next_due_date)->gt(Carbon::today());
        $inicio = match (true) {
            $anterior === null => now()->addDays(self::trialDias())->toDateString(),
            $emTeste => Carbon::parse((string) $anterior->start_date)->toDateString(),
            default => Carbon::today()->toDateString(),
        };
        $proximo = $herda ? Carbon::parse((string) $anterior->next_due_date)->toDateString() : Carbon::today()->toDateString();
        if (! empty($a->assinatura_id)) {
            $this->assinaturas->cancelar($empresaDaRede, (int) $a->assinatura_id, 'troca de plano VivaFibro');
        }
        $r = $this->assinaturas->criar($empresaDaRede, [
            'plan_id' => $planoRb->id,
            'contact_id' => $contato,
            'status' => $emTeste ? 'trialing' : 'active',
            'start_date' => $inicio,
            'payment_method' => 'pix',
            'metadata' => ['origem' => 'vivafibro', 'associacao_id' => (int) $a->id, 'ciclo' => $ciclo, 'valor' => $valor],
        ]);
        if (empty($r['ok'])) {
            throw new RuntimeException((string) ($r['error'] ?? 'Não foi possível criar a assinatura.'));
        }
        $id = (int) $r['subscription']->id;
        if (! $emTeste) {
            DB::table('rb_subscriptions')->where('id', $id)->update(['next_due_date' => $proximo, 'updated_at' => now()]);
        }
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
                'ciclo' => self::cicloRecorrente($ciclo),
                'trial_days' => self::trialDias(),
                // nota de SERVIÇO (NFS-e, pelo listener da Associacoes): o NfeBrasil não emite NF-e de produto
                'fiscal_type' => 'nfse',
                'fiscal_servico' => (string) config('vivafibro.nfse.item_lista_servico'),
                'ativo' => true,
                'metadata' => ['origem' => 'vivafibro', 'plano' => $plano, 'faixa' => $faixa],
            ]
        );
        // Plano já existente: valor, ciclo e tipo fiscal sempre os da config (corrige plano antigo gravado errado).
        $certo = ['valor' => $valor, 'ciclo' => self::cicloRecorrente($ciclo), 'fiscal_type' => 'nfse'];
        if (abs((float) $planoRb->valor - $valor) > 0.001 || $planoRb->ciclo !== $certo['ciclo'] || $planoRb->fiscal_type !== 'nfse') {
            $planoRb->update($certo);
        }

        return $planoRb;
    }

    /**
     * Virada de ciclo (C1-03 · ADR 0476 D2), diária antes do rb:generate-invoices:
     *  - teste que acabou vira assinatura ativa com a 1ª mensalidade vencendo no último dia do
     *    teste (pré-pago); sem pagamento, a empresa fica só leitura até pagar;
     *  - perto do vencimento, a faixa é recalculada pelos associados ativos de hoje e o próximo
     *    ciclo já sai na faixa nova. A faixa nunca muda no meio de um ciclo já cobrado.
     *
     * @return array{ativadas: int, reajustadas: int}
     */
    public function virarCiclo(int $empresaDaRede, ?Carbon $hoje = null, ?int $antecedenciaDias = null): array
    {
        $hoje ??= Carbon::today();
        $antecedenciaDias ??= (int) config('vivafibro.antecedencia_faixa_dias');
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
                    // A 1ª fatura já sai na faixa de hoje: quem ganhou associados durante o teste paga a faixa certa.
                    if ($this->conferirFaixa($empresaDaRede, $sub, $meta)) {
                        $reajustadas++;
                    }
                    $meta['faixa_conferida_para'] = Carbon::parse((string) $sub->start_date)->toDateString();
                    $sub->metadata = $meta;
                    $sub->forceFill(['status' => 'active', 'next_due_date' => Carbon::parse((string) $sub->start_date)->toDateString()])->save();
                    $ativadas++;
                }

                continue;
            }
            $vence = Carbon::parse((string) $sub->next_due_date);
            if ($vence->gt($hoje->copy()->addDays($antecedenciaDias)) || ($meta['faixa_conferida_para'] ?? null) === $vence->toDateString()) {
                continue;
            }
            if ($this->conferirFaixa($empresaDaRede, $sub, $meta)) {
                $reajustadas++;
            }
            $meta['faixa_conferida_para'] = $vence->toDateString();
            $sub->metadata = $meta;
            $sub->save();
        }

        return ['ativadas' => $ativadas, 'reajustadas' => $reajustadas];
    }

    /**
     * Confere a faixa pelos associados ativos de hoje e põe a assinatura no plano dela (plan_id e
     * metadata.valor). Faixa nula (acima da última, sob consulta) ou plano desconhecido: mantém o plano e
     * avisa no log. Devolve true quando trocou de plano.
     *
     * @param  array<string, mixed>  $meta
     */
    private function conferirFaixa(int $empresaDaRede, Subscription $sub, array &$meta): bool
    {
        $a = DB::table('assoc_associacoes')->where('business_id', $empresaDaRede)->where('id', (int) ($meta['associacao_id'] ?? 0))->first();
        $plano = (string) ($a->plano ?? '');
        $ciclo = (string) ($meta['ciclo'] ?? 'mensal');
        $faixa = $a !== null ? self::faixa($this->ativos($empresaDaRede, $a)) : null;
        if ($faixa === null || ! self::planoExiste($plano)) {
            Log::warning('vivafibro.faixa.sem_faixa', ['business_id' => $empresaDaRede, 'subscription_id' => (int) $sub->id, 'plano' => $plano]);

            return false;
        }
        $novo = $this->planoDaFaixa($empresaDaRede, $plano, $faixa, $ciclo);
        $meta['valor'] = (float) $novo->valor;
        if ((int) $sub->plan_id === (int) $novo->id) {
            return false;
        }
        $sub->plan_id = $novo->id;

        return true;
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

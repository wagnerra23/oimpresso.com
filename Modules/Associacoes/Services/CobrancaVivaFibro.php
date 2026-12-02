<?php

declare(strict_types=1);

namespace Modules\Associacoes\Services;

use App\Utils\ContactUtil;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\RecurringBilling\Models\Plan;
use Modules\RecurringBilling\Services\AssinaturaService;
use RuntimeException;

/**
 * Cobrança dos planos VivaFibro (US-ASSOC-018 · preços aprovados por [W] em 2026-12-02).
 *
 * Preço pela faixa de associados ativos: Associação R$ 79/139/219 e Premium R$ 199/279/399 (até
 * 50/200/500). 30 dias grátis; anual = 10 meses; sem fidelidade; acima de 500, sob consulta.
 * Reusa a cobrança recorrente do oimpresso (RecurringBilling): um plano por plano × faixa × ciclo
 * na empresa que vende, a associação como cliente pelo CNPJ e uma assinatura em trial.
 * Inadimplente (past_due/canceled) perde o Premium sem apagar nada ({@see self::suspensa()}).
 */
class CobrancaVivaFibro
{
    public const PRECOS = ['associacao' => [79, 139, 219], 'premium' => [199, 279, 399]];

    public const LIMITES = [50, 200, 500];

    public const CICLOS = ['mensal', 'anual'];

    public const TRIAL_DIAS = 30;

    public function __construct(private readonly AssinaturaService $assinaturas) {}

    /** Índice da faixa (0, 1, 2) ou null acima de 500 (sob consulta). */
    public static function faixa(int $ativos): ?int
    {
        foreach (self::LIMITES as $i => $limite) {
            if ($ativos <= $limite) {
                return $i;
            }
        }

        return null;
    }

    /** Valor da cobrança no ciclo; null quando é sob consulta. */
    public static function valor(string $plano, int $ativos, string $ciclo): ?float
    {
        $f = self::faixa($ativos);
        if ($f === null || ! isset(self::PRECOS[$plano])) {
            return null;
        }
        $mensal = (float) self::PRECOS[$plano][$f];

        return $ciclo === 'anual' ? $mensal * 10 : $mensal;
    }

    /** Associados ativos que contam para a faixa (só o número sai da empresa da associação). */
    public function ativos(int $empresaDaRede, object $a): int
    {
        if (! empty($a->empresa_id)) {
            return (int) DB::table('assoc_associadas')->where('business_id', (int) $a->empresa_id)->where('situacao', 'ativa')->count();
        }

        return (int) DB::table('assoc_associadas')->where('business_id', $empresaDaRede)->where('associacao_id', (int) $a->id)->where('situacao', 'ativa')->count();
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
            'faixa' => $faixa === null ? null : self::LIMITES[$faixa],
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
        if (! isset(self::PRECOS[$plano]) || ! in_array($ciclo, self::CICLOS, true)) {
            throw new RuntimeException('Plano ou ciclo inválido.');
        }
        $a = DB::table('assoc_associacoes')->where('business_id', $empresaDaRede)->where('id', $associacaoId)->first();
        if ($a === null) {
            throw new RuntimeException('Associação não encontrada.');
        }
        $ativos = $this->ativos($empresaDaRede, $a);
        $valor = self::valor($plano, $ativos, $ciclo);
        if ($valor === null) {
            throw new RuntimeException('Acima de 500 associados ativos o preço é sob consulta.');
        }
        $faixa = (int) self::faixa($ativos);

        $planoRb = Plan::firstOrCreate(
            ['business_id' => $empresaDaRede, 'slug' => "vivafibro-{$plano}-f{$faixa}-{$ciclo}"],
            [
                'name' => sprintf('VivaFibro %s · até %d ativos (%s)', $plano === 'premium' ? 'Associação Premium' : 'Associação', self::LIMITES[$faixa], $ciclo),
                'description' => 'Plano VivaFibro (WR Sistemas). 30 dias grátis; sem fidelidade.',
                'valor' => $valor,
                'ciclo' => $ciclo,
                'trial_days' => self::TRIAL_DIAS,
                'ativo' => true,
                'metadata' => ['origem' => 'vivafibro', 'plano' => $plano, 'faixa' => $faixa],
            ]
        );

        $contato = $this->contato($empresaDaRede, $a, $usuario);

        if (! empty($a->assinatura_id)) {
            $this->assinaturas->cancelar($empresaDaRede, (int) $a->assinatura_id, 'troca de plano VivaFibro');
        }
        $r = $this->assinaturas->criar($empresaDaRede, [
            'plan_id' => $planoRb->id,
            'contact_id' => $contato,
            'status' => 'trialing',
            'start_date' => now()->addDays(self::TRIAL_DIAS)->toDateString(),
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

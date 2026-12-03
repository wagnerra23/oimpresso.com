<?php

declare(strict_types=1);

namespace App\Services\VivaFibro;

use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Situação da assinatura VivaFibro de uma empresa de associação (C1-07 · ADR 0476 D3).
 *
 * `livre` (empresa sem assinatura VivaFibro: nada muda), `teste`, `ativa` ou `somente_leitura`.
 * Somente leitura quando: o teste acabou e não há pagamento; há mensalidade vencida em aberto; ou
 * a assinatura está atrasada, pausada (após a carência) ou cancelada (na hora, com aviso próprio). "Acabou"/"vencida" só conta depois da carência
 * de config('vivafibro.carencia_dias'): a fatura nasce no dia do vencimento (pré-paga), e a associação
 * precisa de tempo para pagar o Pix/boleto antes de cair em só leitura (ADR 0476 D3, provisório). Nenhuma leitura ou exportação que a plataforma oferece para (dado não é refém);
 * só a gravação, pelo {@see \App\Http\Middleware\SomenteLeituraSemAssinatura}.
 *
 * Lê só status e datas pelo vínculo `empresa_id` — nenhum dado de associado cruza empresas.
 */
class SituacaoAssinatura
{
    public const LIVRE = 'livre';

    public const TESTE = 'teste';

    public const ATIVA = 'ativa';

    public const SOMENTE_LEITURA = 'somente_leitura';

    public const AVISO = 'Sua associação está em modo somente leitura: o teste grátis acabou ou há mensalidade em aberto. Você continua lendo tudo; nenhuma leitura ou exportação que a plataforma oferece é bloqueada. Para voltar a gravar, regularize o pagamento.';

    public const AVISO_CANCELADA = 'Sua associação está em modo somente leitura: a assinatura foi cancelada — fale com a VivaFibro para reativar. Você continua lendo tudo; nenhuma leitura ou exportação que a plataforma oferece é bloqueada.';

    public const AVISO_PAUSADA = 'Sua associação está em modo somente leitura: a assinatura está pausada — fale com a VivaFibro. Você continua lendo tudo; nenhuma leitura ou exportação que a plataforma oferece é bloqueada.';

    /** O aviso certo para a situação da empresa (cancelada e pausada têm o seu). */
    public function aviso(int $empresa): string
    {
        return match ($this->de($empresa)['motivo'] ?? null) {
            'assinatura_canceled' => self::AVISO_CANCELADA,
            'assinatura_paused' => self::AVISO_PAUSADA,
            default => self::AVISO,
        };
    }

    /** @var array<int, array{situacao: string, motivo: ?string}> memo por requisição */
    private array $memo = [];

    /** @return array{situacao: string, motivo: ?string} */
    public function de(int $empresa): array
    {
        return $this->memo[$empresa] ??= $this->calcular($empresa, Carbon::today());
    }

    public function somenteLeitura(int $empresa): bool
    {
        return $this->de($empresa)['situacao'] === self::SOMENTE_LEITURA;
    }

    /** @return array{situacao: string, motivo: ?string} */
    public function calcular(int $empresa, Carbon $hoje): array
    {
        if ($empresa <= 0) {
            return ['situacao' => self::LIVRE, 'motivo' => null];
        }
        try {
            $v = DB::table('assoc_associacoes')->where('empresa_id', $empresa)->whereNotNull('assinatura_id')
                ->first(['business_id', 'assinatura_id']);
        } catch (QueryException) {
            return ['situacao' => self::LIVRE, 'motivo' => null]; // ambiente sem Associacoes/RecurringBilling
        }
        if ($v === null) {
            return ['situacao' => self::LIVRE, 'motivo' => null];
        }
        $vendedora = (int) $v->business_id;
        $s = DB::table('rb_subscriptions')->where('business_id', $vendedora)->where('id', (int) $v->assinatura_id)
            ->first(['id', 'status', 'start_date', 'next_due_date', 'paused_at', 'updated_at']);
        if ($s === null) {
            return ['situacao' => self::LIVRE, 'motivo' => null];
        }

        $limite = $hoje->copy()->subDays(max(0, (int) config('vivafibro.carencia_dias', 0)))->toDateString();
        // Cancelada: grava normalmente até o fim do período JÁ PAGO (sem carência); depois, só leitura com
        // aviso próprio (não é falta de pagamento a regularizar). Sem nada pago, só leitura na hora.
        if ($s->status === 'canceled') {
            $pagou = DB::table('rb_invoices')->where('business_id', $vendedora)->where('subscription_id', (int) $s->id)
                ->where('status', 'paid')->whereNull('deleted_at')->exists();
            $emAberto = DB::table('rb_invoices')->where('business_id', $vendedora)->where('subscription_id', (int) $s->id)
                ->whereIn('status', ['open', 'overdue'])->whereNull('deleted_at')->where('vencimento', '<=', $hoje->toDateString())->exists();
            if ($pagou && ! $emAberto && ! empty($s->next_due_date) && Carbon::parse((string) $s->next_due_date)->gt($hoje)) {
                return ['situacao' => self::ATIVA, 'motivo' => 'cancelada_ate_fim_do_periodo_pago'];
            }

            return ['situacao' => self::SOMENTE_LEITURA, 'motivo' => 'assinatura_canceled'];
        }
        // Pausada: só depois da carência, contada de quando pausou.
        if ($s->status === 'paused' && Carbon::parse((string) ($s->paused_at ?? $s->updated_at ?? $hoje))->lt(Carbon::parse($limite))) {
            return ['situacao' => self::SOMENTE_LEITURA, 'motivo' => 'assinatura_paused'];
        }
        // Atrasada (past_due): decide a fatura vencida há mais que a carência, logo abaixo.
        $vencida = DB::table('rb_invoices')->where('business_id', $vendedora)->where('subscription_id', (int) $s->id)
            ->whereIn('status', ['open', 'overdue'])->whereNull('deleted_at')
            ->where('vencimento', '<', $limite)->exists();
        if ($vencida) {
            return ['situacao' => self::SOMENTE_LEITURA, 'motivo' => 'mensalidade_vencida'];
        }
        if ($s->status === 'trialing') {
            // O teste vai até `start_date` (o dia em que a cobrança começa), inclusive, mais a carência.
            return Carbon::parse((string) $s->start_date)->lt(Carbon::parse($limite))
                ? ['situacao' => self::SOMENTE_LEITURA, 'motivo' => 'teste_encerrado']
                : ['situacao' => self::TESTE, 'motivo' => null];
        }

        return ['situacao' => self::ATIVA, 'motivo' => null];
    }

    public function esquecer(?int $empresa = null): void
    {
        if ($empresa === null) {
            $this->memo = [];
        } else {
            unset($this->memo[$empresa]);
        }
    }
}

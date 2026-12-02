<?php

declare(strict_types=1);

namespace App\Services\VivaFibro;

use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Situação da assinatura VivaFibro de uma empresa de associação (C1-07 · ADR 0471 D3).
 *
 * `livre` (empresa sem assinatura VivaFibro: nada muda), `teste`, `ativa` ou `somente_leitura`.
 * Somente leitura quando: o teste acabou e não há pagamento; há mensalidade vencida em aberto; ou
 * a assinatura está atrasada, pausada ou cancelada. Ler e exportar NUNCA param (dado não é refém);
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

    public const AVISO = 'Sua associação está em modo somente leitura: o teste grátis acabou ou há mensalidade em aberto. Você continua vendo e exportando tudo; para voltar a gravar, regularize o pagamento.';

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
            ->first(['id', 'status', 'start_date']);
        if ($s === null) {
            return ['situacao' => self::LIVRE, 'motivo' => null];
        }

        if (in_array($s->status, ['past_due', 'paused', 'canceled'], true)) {
            return ['situacao' => self::SOMENTE_LEITURA, 'motivo' => 'assinatura_'.$s->status];
        }
        $vencida = DB::table('rb_invoices')->where('business_id', $vendedora)->where('subscription_id', (int) $s->id)
            ->whereIn('status', ['open', 'overdue'])->whereNull('deleted_at')
            ->where('vencimento', '<', $hoje->toDateString())->exists();
        if ($vencida) {
            return ['situacao' => self::SOMENTE_LEITURA, 'motivo' => 'mensalidade_vencida'];
        }
        if ($s->status === 'trialing') {
            // O teste vai até `start_date` (o dia em que a cobrança começa), inclusive.
            return Carbon::parse((string) $s->start_date)->lt($hoje)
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

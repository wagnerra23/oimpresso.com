<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Financeiro\Models\PagamentoSemDestino;
use Modules\PaymentGateway\Models\Cobranca;
use Modules\PaymentGateway\Models\PaymentGatewayCredential;
use Modules\PaymentGateway\Services\Cnab\Inter\BoletoInterPorArquivo;
use Modules\PaymentGateway\Services\Cnab\RetornoDoDia;

/**
 * O lembrete deste título pode sair hoje, ou falta alguma coisa do banco? — [W] 2026-12-24.
 *
 * Três esperas:
 *  - `pagamento_sem_destino` (US-FIN-103): o dinheiro desta dívida entrou e espera alguém dizer para onde vai, ou a
 *    mensalidade está paga no banco e a conta ainda não caiu. A mensagem cobraria quem já pagou;
 *  - `sem_linha_digitavel`: o cliente não teria como pagar. Vale também para a mensalidade da empresa que cobra por
 *    boleto (`fiscal.boleto_fatura_recorrente_business_ids`) enquanto o boleto dela não existe;
 *  - `retorno_nao_lido`: o pagamento só aparece aqui quando o retorno do dia é aplicado. Antes disso, a mensagem
 *    cobraria quem já pagou.
 *
 * Quem espera não perde o lugar: a linha do lembrete fica com o motivo e o job tenta de novo no mesmo dia, quando o
 * retorno chega ({@see \Modules\Financeiro\Listeners\RefazerReguaAposRetorno}). Só lê. Tier 0: `business_id` explícito.
 */
final class EsperaDoBanco
{
    public const SEM_LINHA = 'sem_linha_digitavel';

    public const SEM_RETORNO = 'retorno_nao_lido';

    public const PAGO = 'pagamento_sem_destino';

    /** Motivos que o job pode tentar de novo no mesmo dia. */
    public const MOTIVOS = [self::SEM_LINHA, self::SEM_RETORNO, self::PAGO];

    /** @var array<string, bool> */
    private array $lidos = [];

    public function __construct(
        private readonly CobrancaAbertaDoTitulo $abertas,
        private readonly MeioDePagarDoTitulo $meio,
        private readonly RetornoDoDia $retorno,
    ) {}

    /** @return self::SEM_LINHA|self::SEM_RETORNO|self::PAGO|null */
    public function motivo(int $businessId, object $titulo, Carbon $hoje): ?string
    {
        $cobrancas = $this->abertas->abertas($businessId, (int) $titulo->id);
        if ($this->jaPagou($businessId, $titulo, $cobrancas->isNotEmpty())) {
            return self::PAGO;
        }
        $soPorBoleto = ($titulo->origem ?? null) === 'recurring'
            && in_array($businessId, array_map('intval', (array) config('fiscal.boleto_fatura_recorrente_business_ids', [])), true);
        if (($soPorBoleto || $cobrancas->contains(fn (Cobranca $c) => BoletoInterPorArquivo::esperaOBanco($c)))
            && $this->meio->de($businessId, $titulo) === null) {
            return self::SEM_LINHA;
        }

        foreach ($this->porArquivo($businessId, $cobrancas->pluck('payment_gateway_credential_id')->filter()->unique()->values()->all()) as $credencial) {
            $chave = "{$businessId}:{$credencial}:{$hoje->toDateString()}";
            if (! ($this->lidos[$chave] ??= $this->retorno->lido($businessId, $credencial, $hoje))) {
                return self::SEM_RETORNO;
            }
        }

        return null;
    }

    /** O cliente pagou, e o sistema sabe: há pagamento sem destino desta dívida, ou a mensalidade foi paga e não resta outra cobrança dela em aberto. */
    private function jaPagou(int $businessId, object $titulo, bool $temOutraAberta): bool
    {
        $pagas = $this->abertas->pagas($businessId, (int) $titulo->id);
        if (! $temOutraAberta && ($titulo->origem ?? null) === 'recurring' && $pagas->contains(fn (Cobranca $c) => $c->getAttribute('origem_type') === 'invoice')) {
            return true;
        }

        return Schema::hasTable('fin_pagamentos_sem_destino')
            && DB::table('fin_pagamentos_sem_destino')->where('business_id', $businessId)->where('status', PagamentoSemDestino::STATUS_PENDENTE)
                ->where(fn ($q) => $q->where('titulo_id', (int) $titulo->id)->orWhereIn('cobranca_id', $pagas->map(fn (Cobranca $c) => (int) $c->getKey())->all()))->exists();
    }

    /**
     * @param  array<int, mixed>  $credenciais
     * @return list<int> as que trocam arquivo com o banco
     */
    private function porArquivo(int $businessId, array $credenciais): array
    {
        if ($credenciais === []) {
            return [];
        }

        // SUPERADMIN: a régua roda em fila, sem sessão; o business_id de quem chama filtra.
        return PaymentGatewayCredential::withoutGlobalScopes()->where('business_id', $businessId)
            ->whereIn('id', $credenciais)->get(['id', 'gateway_key'])
            ->filter(fn (PaymentGatewayCredential $c) => str_ends_with((string) $c->getAttribute('gateway_key'), '_cnab'))
            ->map(fn (PaymentGatewayCredential $c) => (int) $c->getKey())->values()->all();
    }
}

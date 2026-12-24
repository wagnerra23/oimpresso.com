<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services;

use Illuminate\Support\Carbon;
use Modules\PaymentGateway\Models\Cobranca;
use Modules\PaymentGateway\Models\PaymentGatewayCredential;
use Modules\PaymentGateway\Services\Cnab\Inter\BoletoInterPorArquivo;
use Modules\PaymentGateway\Services\Cnab\RetornoDoDia;

/**
 * O lembrete deste título pode sair hoje, ou falta alguma coisa do banco? — [W] 2026-12-24.
 *
 * Duas esperas, as duas do boleto por arquivo:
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

    /** Motivos que o job pode tentar de novo no mesmo dia. */
    public const MOTIVOS = [self::SEM_LINHA, self::SEM_RETORNO];

    /** @var array<string, bool> */
    private array $lidos = [];

    public function __construct(
        private readonly CobrancaAbertaDoTitulo $abertas,
        private readonly MeioDePagarDoTitulo $meio,
        private readonly RetornoDoDia $retorno,
    ) {}

    /** @return self::SEM_LINHA|self::SEM_RETORNO|null */
    public function motivo(int $businessId, object $titulo, Carbon $hoje): ?string
    {
        $cobrancas = $this->abertas->abertas($businessId, (int) $titulo->id);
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

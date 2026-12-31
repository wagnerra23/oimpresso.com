<?php

declare(strict_types=1);

namespace Modules\RecurringBilling\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\PaymentGateway\Contracts\PaymentGatewayContract;
use Modules\PaymentGateway\Models\Cobranca;
use Modules\PaymentGateway\Services\Cnab\Inter\BoletoInterPorArquivo;
use Modules\PaymentGateway\Services\CobrancaVivaDaDivida;
use Modules\RecurringBilling\Models\Invoice;
use RuntimeException;

/**
 * US-FIN-103: a mensalidade foi recebida por fora do boleto (dinheiro, Pix direto) → o boleto que o cliente ainda pode
 * pagar cai no banco. Antes ele seguia valendo, sem aviso, e o cliente podia pagar duas vezes. Molde: CancelarCobrancasDaVendaJob.
 *
 * No Inter por arquivo ninguém é chamado: o pedido de baixa entra no próximo arquivo de envio, que uma pessoa sobe no banco.
 * O boleto que já foi no arquivo e ainda não voltou não aceita baixa: fica para quando o banco registrar (`CobrancaEmitida`).
 * Se mesmo assim o cliente pagar, a cobrança cancelada que recebe dinheiro vira pendência no Financeiro.
 *
 * Só age com a fatura ainda paga na hora de rodar: baixa estornada no meio do caminho não derruba o boleto.
 */
class CancelarCobrancasDaFaturaPagaJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public const TIPO_ALERTA = 'cobranca_cancelamento_falhou';

    public int $tries = 3;

    public int $backoff = 60;

    public function __construct(
        public readonly int $businessId,
        public readonly int $faturaId,
    ) {}

    /** Despacha só quando há o que cancelar, e depois que o recebimento estiver gravado. */
    public static function seHouver(int $businessId, int $faturaId): void
    {
        if (self::vivas($businessId, $faturaId)->isNotEmpty()) {
            self::dispatch($businessId, $faturaId)->afterCommit();
        }
    }

    public function handle(PaymentGatewayContract $gateway): void
    {
        // SUPERADMIN: job sem sessão; a empresa vem do construtor e filtra a busca.
        $paga = Invoice::withoutGlobalScopes()->where('business_id', $this->businessId)->whereKey($this->faturaId)->where('status', 'paid')->exists();
        if (! $paga) {
            return;
        }
        $falhas = [];
        foreach (self::vivas($this->businessId, $this->faturaId) as $cobranca) {
            try {
                $gateway->cancelar($cobranca, 'Mensalidade recebida');
            } catch (\Throwable $e) {
                $falhas[] = "#{$cobranca->getKey()}: {$e->getMessage()}";
                Log::warning('rb.fatura-paga: o banco não cancelou a cobrança', ['business_id' => $this->businessId,
                    'fatura_id' => $this->faturaId, 'cobranca_id' => $cobranca->getKey(), 'erro' => $e->getMessage()]);
            }
        }
        if ($falhas !== []) {
            // Relança: a que já caiu saiu da lista, e a fila tenta de novo só as que seguem em aberto.
            throw new RuntimeException('Cobranças da mensalidade paga não canceladas no banco: '.implode('; ', $falhas));
        }
    }

    /** @return Collection<int, Cobranca> o que o cliente ainda pode pagar, mais o boleto que espera o arquivo de envio */
    public static function vivas(int $businessId, int $faturaId): Collection
    {
        // SUPERADMIN: roda sem sessão; o business_id de quem chama filtra.
        $naFila = Cobranca::withoutGlobalScopes()->where('business_id', $businessId)->where('origem_type', 'invoice')->where('origem_id', $faturaId)
            ->where('status', 'pending')->where('payload_gateway->arquivo_situacao', BoletoInterPorArquivo::A_ENVIAR)->orderBy('id')->get()->toBase();

        return app(CobrancaVivaDaDivida::class)->pagaveis($businessId, 'invoice', $faturaId)
            ->reject(fn (Cobranca $c) => BoletoInterPorArquivo::situacao($c) === BoletoInterPorArquivo::NO_ARQUIVO)
            ->concat($naFila)->unique(fn (Cobranca $c) => $c->getKey())->values();
    }

    /** Esgotou as tentativas: vira alerta da empresa, um por fatura. Falha ao gravar o alerta não derruba o failed(). */
    public function failed(\Throwable $exception): void
    {
        try {
            $agora = now();
            $chave = sprintf('%s:fatura:%d:%d', self::TIPO_ALERTA, $this->businessId, $this->faturaId);
            DB::table('mcp_alertas_eventos')->updateOrInsert(['chave_idempotencia' => $chave], [
                'business_id' => $this->businessId, 'tipo' => self::TIPO_ALERTA, 'severidade' => 'high', 'status' => 'aberto',
                'titulo' => 'Mensalidade recebida com cobrança não cancelada no banco',
                'descricao' => mb_substr("Fatura #{$this->faturaId}: {$exception->getMessage()}", 0, 1000),
                'metadata' => json_encode(['origem' => self::class, 'fatura_id' => $this->faturaId], JSON_UNESCAPED_UNICODE),
                'criado_em' => $agora, 'created_at' => $agora, 'updated_at' => $agora,
            ]);
        } catch (\Throwable $t) {
            Log::error('rb.fatura-paga: alerta não gravado', ['business_id' => $this->businessId, 'erro' => $t->getMessage()]);
        }
    }
}

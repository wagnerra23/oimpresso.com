<?php

declare(strict_types=1);

namespace Modules\PaymentGateway\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\PaymentGateway\Contracts\PaymentGatewayContract;
use Modules\PaymentGateway\Models\Cobranca;
use RuntimeException;

/**
 * UC-VCAN-17/18 · venda cancelada → cancela no banco as cobranças em aberto dela.
 *
 * Decisão [W] 2026-12-11: o boleto cai junto com a venda. Quem pode cancelar a venda tem a
 * autoridade sobre a cobrança dela; não é um privilégio à parte.
 *
 * Antes, cancelar a venda cancelava o título e deixava o boleto/Pix vivo no banco: a cascata só
 * procurava boleto em `transaction_documents`, que nenhum código grava. O cliente conseguia pagar
 * uma venda cancelada. Auditoria: memory/sessions/2026-12-11-auditoria-integridade-pontes-entre-modulos.md
 *
 * Quais cobranças: da empresa da venda, em aberto (`pending`/`emitida`/`vencida`), ligadas à venda
 * direto (`origem_type='sale'`) ou ao título dela (`origem_type='fin_titulo'`). Cobrança paga nunca
 * é tocada (a venda com dinheiro recebido já é recusada antes; devolver é ação do Financeiro).
 *
 * Despachado pela cascata depois do commit (a venda cancelada já está gravada). Cada cobrança
 * cancelada sai da lista sozinha (status `cancelada`), então o retry só refaz as que falharam.
 * Esgotou as tentativas → alerta da empresa em `mcp_alertas_eventos`, um por venda.
 */
class CancelarCobrancasDaVendaJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public const TIPO_ALERTA = 'cobranca_cancelamento_falhou';

    public const ABERTAS = ['pending', 'emitida', 'vencida'];

    public int $tries = 3;

    public int $backoff = 60;

    public function __construct(
        public readonly int $businessId,
        public readonly int $transactionId,
        public readonly string $motivo,
    ) {}

    public function handle(PaymentGatewayContract $gateway): void
    {
        $falhas = [];
        foreach ($this->abertas() as $cobranca) {
            try {
                if (trim((string) $cobranca->gateway_external_id) === '') {
                    // Nunca chegou ao banco (o provedor falhou na emissão): não há o que cancelar lá.
                    $cobranca->update(['status' => 'cancelada']);

                    continue;
                }
                // O serviço chama o driver do banco e só então grava `cancelada`.
                $gateway->cancelar($cobranca, 'Venda cancelada: ' . $this->motivo);
            } catch (\Throwable $e) {
                $falhas[] = "#{$cobranca->id}: {$e->getMessage()}";
                Log::warning('CancelarCobrancasDaVendaJob: o banco não cancelou a cobrança', [
                    'business_id' => $this->businessId,
                    'transaction_id' => $this->transactionId,
                    'cobranca_id' => $cobranca->id,
                    'erro' => $e->getMessage(),
                ]);
            }
        }

        if ($falhas !== []) {
            // Relança: a fila tenta de novo só as que seguem em aberto.
            throw new RuntimeException('Cobranças da venda não canceladas no banco: ' . implode('; ', $falhas));
        }
    }

    /** @return \Illuminate\Support\Collection<int, Cobranca> */
    public function abertas()
    {
        $titulos = DB::table('fin_titulos')
            ->where('business_id', $this->businessId)
            ->where('origem', 'venda')
            ->where('origem_id', $this->transactionId)
            ->pluck('id');

        // SUPERADMIN: job sem sessão; a empresa vem do construtor e filtra a busca.
        return Cobranca::withoutGlobalScopes()
            ->where('business_id', $this->businessId)
            ->whereIn('status', self::ABERTAS)
            ->where(function ($q) use ($titulos) {
                $q->where(fn ($s) => $s->where('origem_type', 'sale')->where('origem_id', $this->transactionId));
                if ($titulos->isNotEmpty()) {
                    $q->orWhere(fn ($s) => $s->where('origem_type', 'fin_titulo')->whereIn('origem_id', $titulos->all()));
                }
            })
            ->orderBy('id')
            ->get();
    }

    /**
     * Esgotou as tentativas: a venda está cancelada e a cobrança segue aberta no banco. Vira alerta
     * da empresa (molde: CancelarNfeJob::failed). Falha ao gravar o alerta não derruba o failed().
     */
    public function failed(\Throwable $exception): void
    {
        self::alertar($this->businessId, $this->transactionId, 'Venda cancelada com cobrança não cancelada no banco', "Venda #{$this->transactionId}: {$exception->getMessage()}");
    }

    /** O cliente pagou a cobrança de uma venda já cancelada, e o dinheiro virou pendência. Cobrança de outra coisa, ou de venda viva: nada. */
    public static function avisarPagamento(Cobranca $cobranca): void
    {
        $biz = (int) $cobranca->getAttribute('business_id');
        $origem = (int) $cobranca->getAttribute('origem_id');
        $venda = match ($cobranca->getAttribute('origem_type')) {
            'sale' => $origem,
            'fin_titulo' => (int) DB::table('fin_titulos')->where('business_id', $biz)->where('id', $origem)->where('origem', 'venda')->value('origem_id'),
            default => 0,
        };
        $numero = $venda === 0 ? null : DB::table('transactions')->where('business_id', $biz)->where('id', $venda)->where('type', 'sell')->where('status', 'cancelled')->value('invoice_no');
        if ($numero !== null) {
            self::alertar($biz, $venda, 'Venda cancelada recebeu pagamento',
                "Venda {$numero}: o cliente pagou a cobrança #{$cobranca->getKey()}. O dinheiro está em Financeiro, Cobrança, esperando decisão.");
        }
    }

    /** Um alerta por venda cancelada: o mais novo toma o lugar. Falha ao gravar não derruba quem chamou. */
    private static function alertar(int $businessId, int $transactionId, string $titulo, string $descricao): void
    {
        try {
            $agora = now();
            $chave = sprintf('%s:%d:%d', self::TIPO_ALERTA, $businessId, $transactionId);
            $dados = [
                'severidade' => 'high',
                'titulo' => $titulo,
                'descricao' => mb_substr($descricao, 0, 1000),
                'metadata' => json_encode(['origem' => self::class, 'transaction_id' => $transactionId], JSON_UNESCAPED_UNICODE),
                'updated_at' => $agora,
            ];
            DB::table('mcp_alertas_eventos')->where('chave_idempotencia', $chave)->exists()
                ? DB::table('mcp_alertas_eventos')->where('chave_idempotencia', $chave)->update($dados)
                : DB::table('mcp_alertas_eventos')->insert($dados + [
                    'business_id' => $businessId, 'tipo' => self::TIPO_ALERTA,
                    'chave_idempotencia' => $chave, 'status' => 'aberto',
                    'criado_em' => $agora, 'created_at' => $agora,
                ]);
        } catch (\Throwable $t) {
            Log::error('CancelarCobrancasDaVendaJob: alerta não gravado', ['business_id' => $businessId, 'erro' => $t->getMessage()]);
        }
    }
}

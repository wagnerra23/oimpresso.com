<?php

declare(strict_types=1);

namespace Modules\Marketplaces\Jobs;

use App\BusinessLocation;
use App\Transaction;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Marketplaces\Entities\ContaVendedor;
use Modules\Marketplaces\Entities\Marketplace;
use Modules\Marketplaces\Entities\PedidoMarketplace;
use Modules\Marketplaces\Services\FalhaDoPedido;
use Modules\Marketplaces\Services\Fiscal\CfopDoPedido;
use Modules\NfeBrasil\Models\NfeEmissao;
use Modules\NfeBrasil\Services\NfeService;
use Throwable;

/**
 * Emite a NF-e (modelo 55) de uma venda de marketplace (US-MKT-009).
 *
 * Só emite quando TUDO vale, e a decisão fica em `avaliar()` (testável sem SEFAZ): flag
 * `marketplaces.nfe.automatica` ligada, venda da empresa vinda de pedido de marketplace, fora do
 * Full, destinatário completo vindo do faturamento do ML e CFOP configurado pelo contador.
 * A emissão usa a interface combinada com a frente Fiscal (#9921):
 * `NfeService::emitirParaTransaction($venda, '55', false, $destinatario, $cfop)` — o destinatário
 * nas chaves de `contacts` e o CFOP vencendo o da regra em todos os itens.
 * Venda que já tem NF-e 55 não é emitida de novo. Falha definitiva (motivo de `avaliar()`, nota
 * rejeitada ou exceção) é gravada no pedido (`mkt_orders.falha_*`, etapa `nfe`) sem dado pessoal;
 * exceção também leva o job a `failed_jobs`. Sem reprocesso automático (decisão B3 pendente).
 */
class EmitirNfeDoPedidoJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    /** Motivos de `avaliar()` que não são falha do pedido: a nota nem devia sair por aqui. */
    private const SEM_FALHA = ['emissão automática desligada (marketplaces.nfe.automatica)', 'venda sem pedido de marketplace'];

    /** Situações da NF-e que não autorizam a nota. */
    private const STATUS_FALHA = ['rejeitada', 'denegada', 'erro_envio', 'inutilizada'];

    public function __construct(public int $businessId, public int $transactionId)
    {
    }

    /** @return array{pode: bool, motivo: ?string, cfop: ?string, destinatario?: array<string, mixed>} */
    public static function avaliar(int $businessId, int $transactionId): array
    {
        $nao = fn (string $m) => ['pode' => false, 'motivo' => $m, 'cfop' => null];

        if (! config('marketplaces.nfe.automatica', false)) {
            return $nao('emissão automática desligada (marketplaces.nfe.automatica)');
        }
        // SUPERADMIN: job sem sessão; empresa explícita na consulta.
        $venda = Transaction::withoutGlobalScopes()->where('business_id', $businessId)->where('id', $transactionId)->first();
        $pedido = PedidoMarketplace::withoutGlobalScopes()->where('business_id', $businessId)->where('transaction_id', $transactionId)->first();
        if ($venda === null || $pedido === null) {
            return $nao('venda sem pedido de marketplace');
        }

        $ufEmitente = BusinessLocation::query()->where('business_id', $businessId)->where('id', $venda->location_id)->value('state');
        $destinatario = (array) ($pedido->buyer_external ?? []);
        $cfop = CfopDoPedido::resolver($ufEmitente, $destinatario['uf'] ?? null, $pedido->shipping_type);
        if ($pedido->shipping_type === 'fulfillment') {
            return $nao('venda saída do estoque Full: CFOP depende de decisão do contador');
        }
        if (empty($destinatario['documento']) || empty($destinatario['uf']) || empty($destinatario['destinatario']['tax_number'])) {
            return $nao('destinatário incompleto (documento e UF vêm do billing_info do ML)');
        }
        if ($cfop === null) {
            return $nao('CFOP do marketplace não configurado (depende do contador)');
        }

        $dest = (array) $destinatario['destinatario'];
        if (empty($dest['city_code']) && ! self::municipioEncontrado($dest)) {
            // Sem código, o NfeService usaria o município do EMITENTE: a nota sairia errada.
            return $nao('município do destinatário não encontrado na tabela de cidades');
        }

        // Venda intermediada: a NF-e diz quem intermediou e o cadastro do vendedor lá (grupo YB, rejeições 434 a 436).
        if (Marketplace::query()->where('id', $pedido->marketplace_id)->value('slug') === Marketplace::MERCADO_LIVRE) {
            // SUPERADMIN: job sem sessão; empresa explícita na consulta.
            $conta = ContaVendedor::withoutGlobalScopes()->where('business_id', $businessId)->where('id', $pedido->account_id)->first();
            $dest['intermediador'] = [
                'cnpj' => (string) config('marketplaces.mercado_livre.cnpj_intermediador'),
                'id' => (string) ($conta?->seller_nickname ?: $conta?->seller_id_external),
            ];
        }

        return ['pode' => true, 'motivo' => null, 'cfop' => $cfop, 'destinatario' => $dest];
    }

    /**
     * Mesma busca que o NfeService faz quando falta o código do município: UF + `descricao LIKE
     * <nome em maiúsculas>%` em `cidades`. Reproduzida aqui para recusar ANTES de emitir.
     *
     * @param  array<string, mixed>  $dest
     */
    private static function municipioEncontrado(array $dest): bool
    {
        $cidade = strtoupper(substr((string) ($dest['city'] ?? ''), 0, 40));
        if ($cidade === '' || empty($dest['state'])) {
            return false;
        }

        return DB::table('cidades')->where('uf', strtoupper((string) $dest['state']))
            ->where('descricao', 'like', $cidade.'%')->whereNull('deleted_at')
            ->whereNotNull('officeimpresso_codigo')->exists();
    }

    public function handle(): void
    {
        $falhas = app(FalhaDoPedido::class);
        $avaliacao = self::avaliar($this->businessId, $this->transactionId);
        if (! $avaliacao['pode']) {
            if (in_array($avaliacao['motivo'], self::SEM_FALHA, true)) {
                Log::info('marketplaces: NF-e do pedido não emitida', [
                    'business_id' => $this->businessId,
                    'transaction_id' => $this->transactionId,
                    'motivo' => $avaliacao['motivo'],
                ]);
            } else {
                $falhas->registrarPorVenda($this->businessId, $this->transactionId, FalhaDoPedido::ETAPA_NFE, 'NF-e não emitida: '.$avaliacao['motivo']);
            }

            return;
        }

        $jaTem = NfeEmissao::query()->where('business_id', $this->businessId)->where('transaction_id', $this->transactionId)
            ->where('modelo', '55')->whereNotIn('status', self::STATUS_FALHA)->exists();
        if ($jaTem) {
            return;
        }

        // SUPERADMIN: job sem sessão; empresa explícita na consulta.
        $venda = Transaction::withoutGlobalScopes()->where('business_id', $this->businessId)->where('id', $this->transactionId)->firstOrFail();

        try {
            $emissao = app(NfeService::class)->emitirParaTransaction($venda, '55', false, $avaliacao['destinatario'], $avaliacao['cfop']);
            Log::info('marketplaces: NF-e do pedido processada', [
                'business_id' => $this->businessId,
                'transaction_id' => $this->transactionId,
                'status' => $emissao->status,
                'cfop' => $avaliacao['cfop'],
            ]);
        } catch (Throwable $e) {
            // A mensagem do NfeService pode trazer dado do destinatário: no pedido e no log vai só
            // o nome da exceção; a pilha completa fica em failed_jobs. Na fila, `fail()` chama o
            // `failed()`; fora dela (chamada direta) chamamos nós.
            if ($this->job !== null) {
                $this->fail($e);
            } else {
                $this->failed($e);
            }

            return;
        }

        if (in_array((string) $emissao->status, self::STATUS_FALHA, true)) {
            $falhas->registrarPorVenda($this->businessId, $this->transactionId, FalhaDoPedido::ETAPA_NFE, 'NF-e '.$emissao->status.' na SEFAZ');
        } else {
            $falhas->limparPorVenda($this->businessId, $this->transactionId, FalhaDoPedido::ETAPA_NFE);
        }
    }

    public function failed(Throwable $e): void
    {
        app(FalhaDoPedido::class)->registrarPorVenda(
            $this->businessId, $this->transactionId, FalhaDoPedido::ETAPA_NFE,
            'falha ao emitir a NF-e: '.class_basename($e),
        );
    }
}

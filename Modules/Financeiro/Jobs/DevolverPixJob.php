<?php

declare(strict_types=1);

namespace Modules\Financeiro\Jobs;

use App\Tenancy\ContextoEmpresa;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Financeiro\Models\Titulo;
use Modules\Financeiro\Models\TituloBaixa;
use Modules\Financeiro\Services\BaixaManual;
use Modules\Financeiro\Services\TituloAutoService;
use Modules\PaymentGateway\Contracts\PaymentGatewayContract;
use Modules\PaymentGateway\Models\Cobranca;

/**
 * Pede a devolução ao banco e, aceita, tira da conta o que voltou para o cliente (US-FIN-102). Uma tentativa só: sem
 * resposta, a devolução fica "sem resposta" para a pessoa conferir no banco, porque repetir poderia devolver duas vezes.
 */
final class DevolverPixJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 1;

    public function __construct(public readonly int $businessId, public readonly int $devolucaoId)
    {
    }

    public function handle(PaymentGatewayContract $gateway, ContextoEmpresa $contexto): void
    {
        $contexto->comEmpresa($this->businessId, function () use ($gateway): void {
            $tabela = fn () => DB::table('fin_devolucoes_pix')->where('business_id', $this->businessId)->where('id', $this->devolucaoId);
            if ($tabela()->where('situacao', 'pedida')->update(['situacao' => 'enviando', 'updated_at' => now()]) === 0) {
                return; // já foi
            }
            $d = $tabela()->first();
            $cobranca = Cobranca::query()->where('business_id', $this->businessId)->findOrFail($d->cobranca_id);
            try {
                $gateway->refund($cobranca, (int) $d->centavos, (string) $d->motivo);
            } catch (\Throwable $e) {
                report($e);
                $recusou = $e instanceof \Modules\PaymentGateway\Exceptions\GatewayUnavailableException ? $e->recusado() : $e instanceof \Modules\PaymentGateway\Exceptions\PaymentGatewayException;
                $tabela()->update(['situacao' => $recusou ? 'recusada' : 'sem_resposta', 'updated_at' => now()]);

                return;
            }
            DB::transaction(fn () => $this->reabrir($d));
            $tabela()->update(['situacao' => 'devolvida', 'updated_at' => now()]);
        });
    }

    private function reabrir(object $d): void
    {
        $baixa = TituloBaixa::query()->where('business_id', $this->businessId)->where('cobranca_id', $d->cobranca_id)->where('valor_baixa', '>', 0)->orderBy('id')->first();
        if ($baixa === null) {
            return; // o Pix não baixou conta nenhuma: não há o que reabrir
        }
        $titulo = Titulo::query()->where('business_id', $this->businessId)->lockForUpdate()->findOrFail($baixa->titulo_id);
        TituloBaixa::create(['business_id' => $this->businessId, 'titulo_id' => $titulo->id, 'conta_bancaria_id' => $baixa->conta_bancaria_id, 'valor_baixa' => -$d->centavos / 100, 'data_baixa' => now()->toDateString(),
            'meio_pagamento' => $baixa->meio_pagamento, 'idempotency_key' => (string) Str::uuid(), 'observacoes' => "Pix devolvido: {$d->motivo}", 'created_by' => $d->created_by]);
        app(TituloAutoService::class)->recalcularTitulo($titulo);
        app(BaixaManual::class)->acertarOrigem($this->businessId, (int) $titulo->id);
    }
}

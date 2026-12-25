<?php

declare(strict_types=1);

namespace Modules\Financeiro\Jobs;

use App\Tenancy\ContextoEmpresa;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\DB;
use Modules\Financeiro\Models\Titulo;
use Modules\Financeiro\Services\Rotinas\Negativar;
use Modules\PaymentGateway\Exceptions\GatewayUnavailableException;
use Modules\PaymentGateway\Exceptions\PaymentGatewayException;
use Modules\PaymentGateway\Models\Cobranca;
use Modules\PaymentGateway\Services\PaymentGatewayService;

/** Leva ao Asaas o pedido ou a retirada da negativação de uma conta (US-FIN-107). O resultado fica escrito na conta. */
final class NegativarNoAsaasJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 1;

    public function __construct(public readonly int $businessId, public readonly int $tituloId, public readonly string $acao, public readonly int $userId)
    {
    }

    public function handle(PaymentGatewayService $gateway, ContextoEmpresa $contexto): void
    {
        $contexto->comEmpresa($this->businessId, fn () => $this->acao === 'pedir' ? $this->pedir($gateway) : $this->retirar($gateway));
    }

    private function pedir(PaymentGatewayService $gateway): void
    {
        $p = $this->linha('pedindo');
        if ($p === null) {
            return;
        }
        // Pago enquanto o pedido esperava na fila: ninguém é negativado por uma conta paga.
        if (! $this->emAberto()) {
            $this->fica('retirada', 'Negativação não pedida: a conta não está mais em aberto.');

            return;
        }
        $cobranca = Cobranca::query()->where('business_id', $this->businessId)->findOrFail($p->cobranca_id);
        try {
            $pedido = $gateway->negativar($cobranca, Negativar::devedor($this->businessId, (int) Titulo::query()->where('business_id', $this->businessId)->whereKey($this->tituloId)->value('cliente_id')));
        } catch (PaymentGatewayException $e) {
            [$recusou, $porque] = self::motivo($e);
            $this->fica($recusou ? 'aprovada' : 'sem_resposta', $recusou ? 'O Asaas não aceitou a negativação'.$porque.'.' : 'O Asaas não respondeu ao pedido de negativação. Peça de novo: se ele já existir lá, é o mesmo.');

            return;
        }
        $this->fica('negativada', 'Negativação pedida ao Asaas.', ['pedido' => $pedido]);
        if (! $this->emAberto()) { // pago durante o pedido: o aviso da baixa passou antes de haver o que retirar
            $this->fica('retirando', null);
            $this->retirar($gateway);
        }
    }

    private function retirar(PaymentGatewayService $gateway): void
    {
        $p = $this->linha('retirando');
        if ($p === null) {
            return;
        }
        $cobranca = Cobranca::query()->where('business_id', $this->businessId)->findOrFail($p->cobranca_id);
        try {
            $gateway->retirarNegativacao($cobranca, (string) $p->pedido);
        } catch (PaymentGatewayException $e) {
            [$recusou, $porque] = self::motivo($e);
            $this->fica('negativada', $recusou ? 'O Asaas não aceitou retirar a negativação'.$porque.'. Confira no site dele.' : 'O Asaas não respondeu à retirada da negativação. Peça de novo em Negativar pelo Asaas.');

            return;
        }
        $this->fica('retirada', 'Retirada da negativação pedida ao Asaas.');
    }

    private function emAberto(): bool
    {
        return Titulo::query()->where('business_id', $this->businessId)->whereKey($this->tituloId)->whereIn('status', ['aberto', 'parcial'])->exists();
    }

    private function linha(string $situacao): ?object
    {
        return DB::table('fin_protestos')->where('business_id', $this->businessId)->where('titulo_id', $this->tituloId)->where('situacao', $situacao)->first();
    }

    /** @param array<string, mixed> $mais */
    private function fica(string $situacao, ?string $texto, array $mais = []): void
    {
        DB::table('fin_protestos')->where('business_id', $this->businessId)->where('titulo_id', $this->tituloId)->update(['situacao' => $situacao, 'updated_at' => now()] + $mais);
        if ($texto !== null) {
            DB::table('fin_titulo_comments')->insert(['business_id' => $this->businessId, 'titulo_id' => $this->tituloId, 'user_id' => $this->userId, 'body' => $texto, 'created_at' => now()]);
        }
    }

    /** @return array{0: bool, 1: string} o Asaas leu e negou, ou nem chegou a responder */
    private static function motivo(PaymentGatewayException $e): array
    {
        $gateway = $e instanceof GatewayUnavailableException;

        return [! $gateway || $e->recusado(), $gateway && $e->motivo !== null ? ': '.rtrim($e->motivo, '. ') : ''];
    }
}

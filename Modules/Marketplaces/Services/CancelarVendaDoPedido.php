<?php

declare(strict_types=1);

namespace Modules\Marketplaces\Services;

use App\Domain\Fsm\Models\SaleProcessStage;
use App\Domain\Fsm\Services\ExecuteStageActionService;
use App\Services\Sells\CancelamentoDaVenda;
use App\Transaction;
use App\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Modules\Marketplaces\Database\Seeders\FsmProcessoVendaMarketplaceSeeder;
use Modules\Marketplaces\Entities\ContaVendedor;
use Modules\Marketplaces\Entities\Marketplace;
use Modules\Marketplaces\Entities\PedidoMarketplace;
use Modules\NfeBrasil\Models\NfeEmissao;
use RuntimeException;
use Spatie\Permission\Models\Role;
use Throwable;

/**
 * Pedido CANCELADO no Mercado Livre → desfaz a venda que ele gerou (US-MKT-007 · UC-PEDIDO-07).
 *
 * Não tem conta própria: executa a ação `cancelar_pedido` do processo `venda_marketplace`, e quem devolve
 * estoque, lote e título é o `CancelamentoDaVenda` do núcleo, uma vez só (venda já cancelada não devolve de novo).
 *
 * Só desfaz a venda que ainda não foi enviada, sem nota autorizada e sem dinheiro recebido. Fora disso a venda
 * fica como está e o motivo vai para o pedido (`mkt_orders.falha_*`), para alguém decidir: a mercadoria está na
 * rua ou a nota vale, e devolver sozinho criaria estoque que não existe.
 *
 * Tier 0: roda em job sem sessão; a empresa vem de quem chama e entra em toda consulta.
 */
class CancelarVendaDoPedido
{
    public const CANCELADO = 'cancelled';

    private const ACAO = 'cancelar_pedido';

    /**
     * Situação do envio no Mercado Livre (`status`, ou `ready_to_ship/substatus`) → a mercadoria já saiu? O que não está
     * aqui é desconhecido e vira pendência, nunca "não enviado". `ready_to_ship` sozinho fica fora de propósito: o pacote
     * coletado ou na agência ainda aparece com esse status, e só o `substatus` conta.
     * ⚠️ Lista tirada da documentação indexada do ML (a página recusou leitura automática, 403, em 2026-12-28): conferir
     * com um envio real. `dropped_off` (entregue na agência) não tem definição lá; foi lido como "saiu".
     */
    private const ENVIO_SAIU = [
        'pending' => false, 'handling' => false, 'cancelled' => false,
        'ready_to_ship/ready_to_print' => false, 'ready_to_ship/printed' => false,
        'ready_to_ship/picked_up' => true, 'ready_to_ship/authorized_by_carrier' => true,
        'ready_to_ship/dropped_off' => true, 'ready_to_ship/in_hub' => true,
        'shipped' => true, 'delivered' => true, 'not_delivered' => true,
    ];

    private const SEM_ENVIO = 'sem envio';

    public function __construct(
        private ExecuteStageActionService $fsm,
        private CancelamentoDaVenda $cancelamento,
        private FalhaDoPedido $falhas,
        private ContasVendedor $contas,
    ) {
    }

    /** Exceção = falha que vale tentar de novo; o motivo fica no pedido até uma tentativa dar certo. */
    public function cancelar(int $businessId, int $pedidoId): void
    {
        try {
            // Antes da transação: a trava do pedido não pode ficar esperando a rede.
            $envio = $this->envio($businessId, $pedidoId);
        } catch (Throwable $e) {
            $this->falhas->registrar($businessId, $pedidoId, FalhaDoPedido::ETAPA_CANCELAMENTO,
                'pedido cancelado no Mercado Livre, mas não deu para consultar se a mercadoria já saiu; a venda não foi cancelada: '.class_basename($e));

            throw $e;
        }

        try {
            $motivo = DB::transaction(fn (): ?string => $this->desfazer($businessId, $pedidoId, $envio));
        } catch (Throwable $e) {
            $this->falhas->registrar($businessId, $pedidoId, FalhaDoPedido::ETAPA_CANCELAMENTO,
                'pedido cancelado no Mercado Livre, mas a venda não foi cancelada: '.class_basename($e));

            throw $e;
        }

        if ($motivo !== null) {
            $this->falhas->registrar($businessId, $pedidoId, FalhaDoPedido::ETAPA_CANCELAMENTO, $motivo);

            return;
        }
        $this->falhas->limpar($businessId, $pedidoId, FalhaDoPedido::ETAPA_CANCELAMENTO);
        // Pedido cancelado não vai mais virar venda: a pendência antiga dessa etapa perde o sentido.
        $this->falhas->limpar($businessId, $pedidoId, FalhaDoPedido::ETAPA_VENDA);
    }

    /**
     * Situação do envio: a que veio no pedido ou, quando ele traz só o `shipping.id` ou `ready_to_ship` sem `substatus`, a
     * de `GET /shipments/{id}` com o token da conta. Nulo = não há venda de pé, nada a consultar. Falha na consulta é exceção, para tentar de novo.
     */
    private function envio(int $businessId, int $pedidoId): ?string
    {
        // SUPERADMIN: job sem sessão; empresa explícita nas três consultas.
        $pedido = PedidoMarketplace::withoutGlobalScopes()->where('business_id', $businessId)->where('id', $pedidoId)->first();
        if ($pedido === null || $pedido->status_external !== self::CANCELADO || $pedido->transaction_id === null
            // SUPERADMIN: idem.
            || ! Transaction::withoutGlobalScopes()->where('business_id', $businessId)->where('id', $pedido->transaction_id)->where('status', '<>', 'cancelled')->exists()) {
            return null;
        }

        $envio = (array) (((array) $pedido->raw_payload)['shipping'] ?? []);
        $noPedido = (string) ($envio['status'] ?? '');
        if ($noPedido === '' || ($noPedido === 'ready_to_ship' && empty($envio['substatus']))) {
            if (empty($envio['id'])) {
                // `ready_to_ship` sem detalhe e sem como consultar: fica desconhecido e vira pendência.
                return $noPedido === '' ? self::SEM_ENVIO : $noPedido;
            }
            // SUPERADMIN: idem.
            $conta = ContaVendedor::withoutGlobalScopes()->where('business_id', $businessId)->where('id', $pedido->account_id)->firstOrFail();
            $base = (string) Marketplace::query()->where('id', $pedido->marketplace_id)->value('api_base_url');
            $resposta = Http::withToken($this->contas->tokenValido($conta))->acceptJson()->withHeaders(['x-format-new' => 'true'])
                ->timeout(15)->get($base.'/shipments/'.rawurlencode((string) $envio['id']));
            if (! $resposta->successful()) {
                // Sem `throw()`: a mensagem dele leva o corpo, que tem o endereço do comprador, para o registro do aviso.
                throw new RuntimeException('Mercado Livre devolveu HTTP '.$resposta->status().' para o envio.');
            }
            $envio = (array) $resposta->json();
            if (empty($envio['status'])) {
                throw new RuntimeException('Mercado Livre devolveu o envio sem status.');
            }
        }

        $status = (string) $envio['status'];

        return $status === 'ready_to_ship' && ! empty($envio['substatus']) ? $status.'/'.$envio['substatus'] : $status;
    }

    /** Nulo quando não há venda de pé; senão, por que ela não pôde ser desfeita. */
    private function desfazer(int $businessId, int $pedidoId, ?string $envio): ?string
    {
        // SUPERADMIN: job sem sessão, empresa explícita. A trava é a mesma do PedidoParaVenda: a venda sendo criada
        // em paralelo termina antes, e aí é vista aqui; a que vier depois já encontra o pedido cancelado.
        $pedido = PedidoMarketplace::withoutGlobalScopes()->where('business_id', $businessId)->where('id', $pedidoId)->lockForUpdate()->first();
        if ($pedido === null || $pedido->status_external !== self::CANCELADO || $pedido->transaction_id === null) {
            return null;
        }
        // SUPERADMIN: job sem sessão; empresa explícita na consulta.
        $venda = Transaction::withoutGlobalScopes()->where('business_id', $businessId)->where('id', $pedido->transaction_id)->first();
        if ($venda === null || $venda->getAttribute('status') === 'cancelled') {
            return null;
        }

        if ($envio === null) {
            throw new RuntimeException('A venda nasceu depois da consulta do envio.');
        }
        $saiu = $envio === self::SEM_ENVIO ? false : (self::ENVIO_SAIU[$envio] ?? null);
        $etapa = SaleProcessStage::query()->where('id', $venda->current_stage_id)->value('key');
        if ($etapa !== FsmProcessoVendaMarketplaceSeeder::INICIAL || $saiu === true) {
            return 'pedido cancelado no Mercado Livre, mas a venda já foi enviada: quando a mercadoria voltar, faça a devolução pela venda';
        }
        if ($saiu === null) {
            return "pedido cancelado no Mercado Livre, mas a situação do envio ({$envio}) não é conhecida: confira lá se a mercadoria saiu e cancele a venda ou faça a devolução";
        }
        // O cancelamento do núcleo cancelaria a nota na SEFAZ junto; aqui essa decisão é de uma pessoa.
        if (NfeEmissao::query()->where('business_id', $businessId)->where('transaction_id', $venda->id)->where('status', 'autorizada')->exists()) {
            return 'pedido cancelado no Mercado Livre, mas a venda tem nota fiscal autorizada: cancele a venda e a nota, ou faça a devolução';
        }
        $pendencias = $this->cancelamento->pendencias($businessId, (int) $venda->id);
        if ($pendencias !== []) {
            return 'pedido cancelado no Mercado Livre, mas a venda não pôde ser cancelada: '.implode(' ', $pendencias);
        }

        $this->fsm->execute($venda, self::ACAO, $this->sistema($businessId), [
            'motivo' => 'Pedido cancelado no Mercado Livre',
            'origem' => 'mercado_livre:'.$pedido->order_id_external,
        ]);

        return null;
    }

    /**
     * O próprio sistema como autor, com o papel `marketplaces.system` que o processo já reserva para a notificação
     * do marketplace. Só em memória: nada é gravado, nenhum usuário ganha o papel e o histórico fica sem usuário.
     */
    private function sistema(int $businessId): User
    {
        $papel = Role::query()->where('business_id', $businessId)->where('name', 'marketplaces.system#'.$businessId)->get();

        return (new User())->setRelation('roles', $papel);
    }
}

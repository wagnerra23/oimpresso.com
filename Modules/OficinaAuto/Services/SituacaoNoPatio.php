<?php

declare(strict_types=1);

namespace Modules\OficinaAuto\Services;

use App\Contracts\Financeiro\CobrancaDasVendas;
use App\Domain\Oficina\TiposVeiculo;
use Illuminate\Contracts\Auth\Access\Authorizable;
use Modules\OficinaAuto\Entities\ServiceOrder;
use Modules\OficinaAuto\Entities\Vehicle;

/**
 * O que o cartão do Pátio diz além dos dados da OS: o que falta para avançar, a resposta do cliente
 * e o pagamento. Só leitura, e nada é recalculado aqui: a conferência é a do StageGateEvaluator (a
 * mesma que barra o avanço no servidor) e o pagamento é o do Financeiro.
 *
 * Tier 0 (ADR 0093): recebe a OS já filtrada pela empresa; o Financeiro recebe o business_id da OS.
 */
final class SituacaoNoPatio
{
    private const PROCESSO = 'oficina_mecanica_os';

    /**
     * Etapa → ação que o botão do cartão oferece (as mesmas chaves do OficinaAutoFsmSeeder e do
     * CARD_PRIMARY_ACTION em Board.tsx). Em aprovação há duas saídas, com a mesma conferência.
     */
    private const ACAO_DA_ETAPA = [
        'recepcao'             => 'iniciar_diagnostico',
        'em_diagnostico'       => 'enviar_orcamento',
        'aguardando_aprovacao' => 'aprovar_pedir_pecas',
        'aguardando_pecas'     => 'pecas_chegaram',
        'em_execucao'          => 'concluir_servico',
        'pronto_retirada'      => 'entregar',
    ];

    public function __construct(
        private StageGateEvaluator $gate,
        private CobrancaDasVendas $cobranca,
    ) {
    }

    /**
     * @return array{
     *   conferencia: array{feitos:int, total:int, falta:list<string>}|null,
     *   aprovacao: string|null,
     *   cobranca: array{situacao:string, aberto:float|null}|null
     * }
     */
    public function da(ServiceOrder $order, string $etapa, bool $noFluxo, ?Authorizable $usuario): array
    {
        return [
            'conferencia' => $noFluxo ? $this->conferencia($order, $etapa) : null,
            'aprovacao'   => $etapa === 'aguardando_aprovacao' ? $order->approval_state : null,
            'cobranca'    => $etapa === 'pronto_retirada' ? $this->pagamento($order, $usuario) : null,
        ];
    }

    /** Marca e modelo; sem eles, o tipo em português. */
    public static function nomeDoVeiculo(?Vehicle $veiculo): ?string
    {
        if ($veiculo === null) {
            return null;
        }
        $nome = trim($veiculo->getAttribute('brand') . ' ' . $veiculo->getAttribute('model'));

        return $nome !== '' ? $nome : (TiposVeiculo::ROTULOS[(string) $veiculo->getAttribute('vehicle_type')] ?? null);
    }

    /**
     * Só os itens que o sistema confere. O item manual vem sempre "ok" do avaliador (é lembrete da
     * gaveta), e contá-lo mostraria como feito o que ninguém conferiu.
     *
     * @return array{feitos:int, total:int, falta:list<string>}|null
     */
    private function conferencia(ServiceOrder $order, string $etapa): ?array
    {
        $acao = self::ACAO_DA_ETAPA[$etapa] ?? null;
        if ($acao === null) {
            return null;
        }

        $itens = collect($this->gate->evaluate($order, self::PROCESSO, $acao)['requirements'])->where('type', 'auto');
        if ($itens->isEmpty()) {
            return null;
        }

        return [
            'feitos' => $itens->where('ok', true)->count(),
            'total'  => $itens->count(),
            'falta'  => $itens->where('ok', false)->pluck('label')->values()->all(),
        ];
    }

    /** @return array{situacao:string, aberto:float|null}|null null quando a OS ainda não gerou venda */
    private function pagamento(ServiceOrder $order, ?Authorizable $usuario): ?array
    {
        if ($order->transaction_id === null) {
            return null;
        }
        $c = $this->cobranca->das($usuario, (int) $order->business_id, [$order->transaction_id]);

        return ['situacao' => $c['situacao'], 'aberto' => $c['aberto'] ?? null];
    }
}

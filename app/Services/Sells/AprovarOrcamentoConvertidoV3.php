<?php

declare(strict_types=1);

namespace App\Services\Sells;

use App\Domain\Fsm\Exceptions\InvalidActionForCurrentStageException;
use App\Domain\Fsm\Exceptions\UnauthorizedActionException;
use App\Domain\Fsm\Models\SaleProcessStage;
use App\Domain\Fsm\Models\SaleStageAction;
use App\Domain\Fsm\Policies\StageActionPolicy;
use App\Domain\Fsm\Services\ExecuteStageActionService;
use App\Transaction;
use App\User;

/**
 * "Transformar em venda" na Venda V3 aprova o orçamento no processo do modelo (UC-V422).
 *
 * Antes, o orçamento da gráfica virava venda final pelo `PUT /pos/{id}` (ramo `origem_tela` do
 * `SellPosController@update`) e o processo do modelo ficava em "Orçamento" até alguém apertar
 * Aprovar na gaveta (lacuna medida no passo 4 do `GraficaVirtualJornadaTest`, UC-V421).
 *
 * Agora, na mesma gravação, roda a MESMA ação que o botão de aprovar executa: a ação da etapa atual
 * cujo destino é "aprovado", a que o `GET /api/sells/{id}/fsm-actions` lista, pelo mesmo motor
 * (`ExecuteStageActionService::execute`, o que o `SaleFsmActionController::execute` chama). Guardas,
 * papéis, histórico em `sale_stage_history` e efeitos (o gancho do ProducaoServiceProvider cria 1 OS
 * por item, em job `afterCommit`) são os do botão.
 *
 * Só age quando TUDO vale; senão não muda nada:
 *   - a venda era orçamento antes desta gravação (draft + is_quotation/sub_status quotation), ou nasceu fechada agora (UC-V466);
 *   - agora é `final`;
 *   - está num processo, na etapa "orcamento";
 *   - existe ação dessa etapa para "aprovado" e a `StageActionPolicy` deixa este usuário executar.
 * Venda final editada de novo não roda (não era orçamento antes) e venda já aprovada não roda (não
 * está em "orcamento"). Sem processo (current_stage_id nulo) ou no `venda_com_producao` (etapas
 * quote_*), nada muda. cv-pcp passa por "Enviado" antes de "Aprovado": sem ação direta, nada muda.
 *
 * Roda dentro da transação do update: o motor abre a dele (savepoint) e o job das OS espera o commit
 * do update, como já espera o do botão. Recusa do motor (papel, etapa terminal, tenant) deixa a venda
 * na etapa em que estava e fica no log; outro erro desfaz a gravação inteira, como no botão.
 *
 * Tier 0 (ADR 0093): a venda é relida com o `business_id` da própria venda; o motor recusa processo
 * de outra empresa.
 */
final class AprovarOrcamentoConvertidoV3
{
    public const ETAPA_ORCAMENTO = 'orcamento';

    public const ETAPA_APROVADO = 'aprovado';

    public function __construct(
        private readonly ExecuteStageActionService $motor,
        private readonly StageActionPolicy $policy,
    ) {}

    /** Orçamento como o núcleo grava: rascunho marcado como cotação. */
    public static function eraOrcamento(Transaction $antes): bool
    {
        return $antes->status === 'draft'
            && ((int) $antes->is_quotation === 1 || $antes->sub_status === 'quotation');
    }

    /**
     * @param  Transaction  $antes  a venda lida antes do update (`$transaction_before`)
     * @param  Transaction  $depois  a venda depois do update
     * @return string|null chave da ação executada; null = nada mudou
     */
    public function aprovarSeConvertido(Transaction $antes, Transaction $depois, ?User $user): ?string
    {
        return self::eraOrcamento($antes) ? $this->aprovar($depois, $user) : null;
    }

    /**
     * Venda de balcão que já nasce fechada (UC-V466): não teve orçamento, então ninguém ia aprová-la e a produção não começava,
     * mesmo paga. Roda a mesma ação, com as mesmas condições de "Transformar em venda". Só o store da V3 chama.
     *
     * @return string|null chave da ação executada; null = nada mudou
     */
    public function aprovarSeNasceuFechada(Transaction $venda, ?User $user): ?string
    {
        return $this->aprovar($venda, $user);
    }

    private function aprovar(Transaction $depois, ?User $user): ?string
    {
        if ($depois->status !== 'final' || $depois->current_stage_id === null) {
            return null;
        }

        // Mesma leitura do SaleFsmActionController: a venda da empresa, fresca (o motor grava nela).
        $venda = Transaction::where('business_id', (int) $depois->business_id)->find($depois->id);
        if ($venda === null || $venda->current_stage_id === null) {
            return null;
        }

        $etapa = SaleProcessStage::find($venda->current_stage_id);
        if ($etapa === null || $etapa->key !== self::ETAPA_ORCAMENTO) {
            return null;
        }

        $acoes = SaleStageAction::with('targetStage')
            ->where('stage_id', $etapa->id)
            ->orderBy('id')
            ->get()
            ->filter(fn (SaleStageAction $a) => $a->targetStage?->getAttribute('key') === self::ETAPA_APROVADO);

        foreach ($acoes as $acao) {
            if (! $this->policy->canExecute($user, $venda, $acao->key)) {
                continue;
            }
            try {
                $this->motor->execute($venda, $acao->key, $user);

                return $acao->key;
            } catch (UnauthorizedActionException|InvalidActionForCurrentStageException $e) {
                // A recusa vem antes de qualquer escrita do motor: a venda fica na etapa de antes.
                \Log::warning('Venda V3 sem aprovar no processo: o motor recusou', [
                    'business_id' => (int) $venda->business_id,
                    'transaction_id' => (int) $venda->id,
                    'action_key' => $acao->key,
                    'motivo' => $e->getMessage(),
                ]);
            }
        }

        return null;
    }
}

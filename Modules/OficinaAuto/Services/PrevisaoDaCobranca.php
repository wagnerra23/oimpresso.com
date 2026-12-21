<?php

declare(strict_types=1);

namespace Modules\OficinaAuto\Services;

use App\Contact;
use App\Domain\Fsm\Models\SaleStageAction;
use Modules\OficinaAuto\Entities\ServiceOrder;
use Modules\OficinaAuto\SideEffects\ConcluirOsOficina;
use Modules\OficinaAuto\SideEffects\EntregarOsOficina;

/**
 * O que a etapa vai cobrar, para a tela dizer ANTES de confirmar. Repete a regra do
 * ServiceOrderObserver (cliente da OS ou, na falta, o dono do veículo; valor = soma dos itens) e não
 * grava nada. Sem cliente a OS não conclui (ConcluirOsOficina): `cliente` sai null e o checklist trava.
 */
final class PrevisaoDaCobranca
{
    /** @return array{cliente: ?string, valor: float}|null null = esta ação não gera cobrança nova */
    public function daAcao(ServiceOrder $os, SaleStageAction $acao): ?array
    {
        $fatura = in_array(ltrim((string) $acao->side_effect_class, '\\'), [ConcluirOsOficina::class, EntregarOsOficina::class], true);
        if (! $fatura || $os->transaction_id !== null || (string) $os->status === 'concluida') {
            return null;
        }

        $contatoId = $os->contact_id ?? $os->vehicle?->contact_id;
        $cliente = $contatoId === null ? null : Contact::query()
            ->where('business_id', $os->business_id)
            ->whereKey($contatoId)
            ->value('name');

        return ['cliente' => $cliente === null ? null : (string) $cliente, 'valor' => (float) $os->total_items];
    }
}

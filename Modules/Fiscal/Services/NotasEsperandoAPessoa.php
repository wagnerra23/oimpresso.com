<?php

declare(strict_types=1);

namespace Modules\Fiscal\Services;

use App\Contracts\Fiscal\NotasEsperando;
use App\User;
use Modules\Fiscal\Http\Controllers\NfeCockpitController;
use Modules\NfeBrasil\Models\NfeDfeRecebido;
use Modules\NfeBrasil\Models\NfeEmissao;
use Modules\NFSe\Models\NfseEmissao;

/**
 * As mesmas regras das telas: recusada é a do chip da NF-e e a `recusadaEmAberto` da NFS-e; recebida pendente é a da aba
 * "Aguardando ciência". Cada parte pede a permissão da tela dona, e a loja da pessoa vale pelo escopo `NotasDaLoja`.
 */
final class NotasEsperandoAPessoa implements NotasEsperando
{
    public function daPessoa(User $pessoa, int $empresa): array
    {
        $pode = fn (string $permissao): bool => $pessoa->can('superadmin') || $pessoa->can($permissao);
        if (! $pode('fiscal.access')) {
            return [];
        }

        $emitidas = 0;
        if ($pode('fiscal.nfe.view')) {
            $emitidas += NfeEmissao::query()->where('business_id', $empresa)->whereIn('status', NfeCockpitController::STATUS_REQUER_ACAO)->count();
        }
        if ($pode('fiscal.nfse.view')) {
            $emitidas += NfseEmissao::query()->where('nfse_emissoes.business_id', $empresa)->recusadaEmAberto()->count();
        }
        $recebidas = $pode('fiscal.dfe.manage')
            ? NfeDfeRecebido::query()->where('business_id', $empresa)
                ->whereIn('status_manifestacao', [NfeDfeRecebido::STATUS_PENDENTE, NfeDfeRecebido::STATUS_CIENCIA])->count()
            : 0;

        return array_filter(['/fiscal' => $emitidas, '/fiscal/dfe' => $recebidas]);
    }
}

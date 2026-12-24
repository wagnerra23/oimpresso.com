<?php

declare(strict_types=1);

namespace Modules\NFSe\Services;

use App\Contracts\Fiscal\CancelamentoFiscalDaVenda;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * NFS-e da venda no cancelamento da venda. Diferente da NF-e, o cancelamento da NFS-e não sai junto:
 * a prefeitura pode recusar ou demorar, e a venda ficaria cancelada com a nota valendo (imposto a
 * pagar de serviço não prestado). Então a venda espera: primeiro cancela a NFS-e, depois a venda.
 */
final class CancelamentoFiscalNfse implements CancelamentoFiscalDaVenda
{
    public function impedimentos(int $businessId, int $transactionId): array
    {
        if (! Schema::hasTable('nfse_emissoes') || ! Schema::hasColumn('nfse_emissoes', 'transaction_id')) {
            return [];
        }

        $motivos = [];
        $notas = DB::table('nfse_emissoes')
            ->where('business_id', $businessId)
            ->where('transaction_id', $transactionId)
            ->whereIn('status', ['emitida', 'processando'])
            ->whereNull('deleted_at')
            ->orderBy('id')
            ->get(['numero', 'status']);
        foreach ($notas as $nota) {
            $motivos[] = $nota->status === 'emitida'
                ? "A NFS-e {$nota->numero} da venda está emitida. Cancele a NFS-e antes e cancele a venda de novo."
                : 'A NFS-e da venda ainda está em processamento na prefeitura. Aguarde o retorno e cancele de novo.';
        }

        return $motivos;
    }

    /** Nada a registrar: com NFS-e valendo a venda não chega a cancelar. */
    public function registrarDocumentos(int $businessId, int $transactionId): int
    {
        return 0;
    }
}

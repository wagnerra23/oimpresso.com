<?php

declare(strict_types=1);

namespace Modules\NFSe\Observers;

use Illuminate\Support\Facades\Log;
use Modules\NFSe\Jobs\EnviarNfseAoTomadorJob;
use Modules\NFSe\Models\NfseEmissao;

/**
 * US-FIN-091 CU-BJ-04 — NFS-e autorizada ⇒ envia ao tomador (PDF + XML + boletos anexados).
 *
 * Só reage à TRANSIÇÃO para `emitida` (CU-BJ-10: uma vez por nota autorizada) — nota autorizada antes
 * do deploy não dispara nada. Qualquer origem: venda, fatura da Recorrência ou emissão manual.
 * O envio vai para a fila depois do commit; falha em despachar não derruba a gravação da nota.
 */
class NfseEmissaoEnvioObserver
{
    public function created(NfseEmissao $nota): void
    {
        if ($nota->isEmitida()) {
            $this->despachar($nota);
        }
    }

    public function updated(NfseEmissao $nota): void
    {
        if ($nota->wasChanged('status') && $nota->isEmitida()) {
            $this->despachar($nota);
        }
    }

    private function despachar(NfseEmissao $nota): void
    {
        if (! (bool) config('nfse.email_ao_tomador', false)) {
            return;
        }

        try {
            EnviarNfseAoTomadorJob::dispatch((int) $nota->business_id, (int) $nota->id)->afterCommit();
        } catch (\Throwable $e) {
            Log::warning('nfse.envio.despacho_falhou', [
                'business_id' => $nota->business_id, 'emissao_id' => $nota->id, 'error' => $e->getMessage(),
            ]);
        }
    }
}

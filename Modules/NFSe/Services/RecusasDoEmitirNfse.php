<?php

declare(strict_types=1);

namespace Modules\NFSe\Services;

use App\Contracts\Fiscal\RecusasDoEmitir;
use App\Transaction;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\NfeBrasil\Support\RecusaDaNota;
use Modules\NFSe\Http\Controllers\NfseController;

/**
 * As recusas do "Emitir NFS-e" da gaveta para a lista "Pronto para faturar" (UC-SH-35): prepara as notas como o botão e para
 * antes de mandar para a fila. O certificado entra aqui à parte, para a lista mostrar as duas faltas de uma vez.
 */
final class RecusasDoEmitirNfse implements RecusasDoEmitir
{
    public function daVenda(int $businessId, int $transactionId, array $botoes): array
    {
        $venda = in_array('nfse', $botoes, true) ? Transaction::where('business_id', $businessId)->where('type', 'sell')->find($transactionId) : null;
        if ($venda === null) {
            return [];
        }
        $recusas = [];
        try {
            $notas = app(NfseController::class)->notasDaVenda(new Request(), $businessId, $venda);
        } catch (\Throwable $e) {
            // Certificado que não abre, por exemplo: no botão a nota também não sai.
            return ['nfse' => [RecusaDaNota::de($e, $venda)]];
        }
        // Já ter a nota não é problema: o botão nem aparece.
        if ($notas instanceof JsonResponse && ($r = $notas->getData(true))['error'] !== 'nfse_ja_existe') {
            $recusas[] = ['error' => (string) $r['error'], 'message' => (string) $r['message'], 'acao' => $r['acao'] ?? null];
        }
        $semCertificado = app(SaidaDaNfseRecusada::class)->doCertificado($businessId);
        if ($semCertificado !== null && ! in_array('certificado_indisponivel', array_column($recusas, 'error'), true)) {
            $recusas[] = $semCertificado;
        }

        return ['nfse' => $recusas];
    }
}

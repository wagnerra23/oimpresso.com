<?php

declare(strict_types=1);

namespace Modules\Fisio\Services\Documentos;

use Illuminate\Support\Facades\Log;
use Modules\Fisio\Contracts\CertificadoDaEmpresa;
use Modules\NfeBrasil\Services\CertificadoService;
use Throwable;

/**
 * O A1 da empresa pelo dono dele, o Modules/NfeBrasil (`CertificadoService::certificadoAtivo` +
 * `carregarCertificado`) — o mesmo certificado da NF-e e da NFS-e. Nunca `DB::table` em
 * `nfe_certificados` (SCOPE do Fisio, `not_contains`).
 *
 * Qualquer falha (módulo ausente, sem certificado, vencido, arquivo fora do disco, senha que não
 * abre) vira null: o documento sai sem assinatura e diz isso. Nada do certificado vai para o log —
 * só o motivo e o business.
 */
class CertificadoDoNfeBrasil implements CertificadoDaEmpresa
{
    public function carregar(int $businessId): ?array
    {
        if (! class_exists(CertificadoService::class)) {
            return null;
        }

        try {
            $servico = app(CertificadoService::class);
            $cert = $servico->certificadoAtivo($businessId);
            if ($cert === null || $cert->isVencido()) {
                return null;
            }
            $dados = $servico->carregarCertificado($cert);

            return ['pfx' => (string) $dados['pfx_binary'], 'senha' => (string) $dados['senha']];
        } catch (Throwable $e) {
            Log::info('[fisio.documentos] certificado da empresa indisponível — documento sai sem assinatura', [
                'business_id' => $businessId, 'motivo' => $e::class,
            ]);

            return null;
        }
    }
}

<?php

declare(strict_types=1);

namespace Modules\Fisio\Contracts;

/**
 * Certificado digital A1 (ICP-Brasil) da empresa, para assinar os documentos da clínica
 * (US-FISIO-090). O Fisio não guarda certificado: o dono é o Modules/NfeBrasil, que já tem o A1 da
 * empresa para NF-e e NFS-e (`CertificadoService::certificadoAtivo`). A implementação padrão
 * (`Services\Documentos\CertificadoDoNfeBrasil`) chama o serviço do dono; sem o módulo ou sem
 * certificado ativo e válido, devolve null e o documento sai sem assinatura, dizendo isso.
 *
 * O PFX e a senha só existem em memória durante a assinatura; nunca vão para log nem para disco.
 */
interface CertificadoDaEmpresa
{
    /**
     * @return array{pfx: string, senha: string}|null null = sem certificado ativo e dentro da validade
     */
    public function carregar(int $businessId): ?array;
}

<?php

declare(strict_types=1);

namespace Modules\Fisio\Contracts;

/**
 * Certificado A1 pessoal (e-CPF, ICP-Brasil) de quem emitiu o documento (US-FISIO-090). Quando
 * existe e está na validade, o PDF sai assinado pelo fisioterapeuta; sem ele, vale o A1 da empresa
 * (`CertificadoDaEmpresa`). Implementação padrão: `Services\Documentos\CertificadosDosProfissionais`.
 */
interface CertificadoDoProfissional
{
    /**
     * @return array{pfx: string, senha: string}|null
     */
    public function carregar(int $businessId, int $userId): ?array;
}

<?php

declare(strict_types=1);

namespace Modules\LinhaCuidado\Contracts;

/**
 * Assinatura ICP-Brasil de documento clínico (US-LC-018 · ADR 0472 · Res. CFM 1.821/2007 · MP 2.200-2/2001).
 *
 * Um driver por fornecedor credenciado, escolhido em `linhacuidado.assinatura.driver`:
 *  - `a1a3`  → o profissional assina no assinador dele (token A3 ou arquivo A1) o documento exato que
 *              a tela entrega e devolve o CMS destacado (.p7s). O servidor nunca vê a chave privada;
 *  - `nuvem` → certificado em nuvem de um PSC credenciado (precisa de contrato com o fornecedor);
 *  - `teste` → só fora de produção, para os testes e o E2E.
 *
 * Toda implementação confere que a assinatura cobre o documento byte a byte; qualquer diferença
 * recusa com ValidationException (campo `assinatura`).
 */
interface AssinadorIcpBrasil
{
    /** Nome do fornecedor, gravado em `lc_assinaturas.fornecedor`. */
    public function fornecedor(): string;

    /**
     * @return array{titular: string, emissor: string, serial: string, validade: \Illuminate\Support\Carbon|null, cadeia_verificada: bool}
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    public function verificar(string $documento, string $assinatura): array;
}
<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Fontes;

/**
 * Entrega · licença pedida no RH esperando decisão (sinal do Essentials). Prazo = o começo da licença.
 * Só avisa e leva à tela: ver {@see DecisaoDePessoasFonte}.
 */
final class LicencaPendenteFonte extends DecisaoDePessoasFonte
{
    public const ACAO = 'decidir_licenca';

    public const SINAL = 'licenca_pendente';

    public function acaoTipo(): string
    {
        return self::ACAO;
    }

    protected function sinal(): string
    {
        return self::SINAL;
    }

    protected function rotulos(): array
    {
        return ['licença', 'licenças'];
    }

    protected function origem(): string
    {
        return 'RH · licenças';
    }
}

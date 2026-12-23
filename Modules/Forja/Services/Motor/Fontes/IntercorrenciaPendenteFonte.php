<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Fontes;

/**
 * Entrega · intercorrência do ponto esperando o gestor (sinal do Ponto).
 * Só avisa e leva à tela: ver {@see DecisaoDePessoasFonte}.
 */
final class IntercorrenciaPendenteFonte extends DecisaoDePessoasFonte
{
    public const ACAO = 'decidir_intercorrencia';

    public const SINAL = 'intercorrencia_pendente';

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
        return ['intercorrência do ponto', 'intercorrências do ponto'];
    }

    protected function origem(): string
    {
        return 'Ponto · aprovações';
    }
}

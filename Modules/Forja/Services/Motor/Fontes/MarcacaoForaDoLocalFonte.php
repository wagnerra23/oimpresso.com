<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Fontes;

/**
 * Entrega · marcação do celular fora do local da empresa esperando o gestor (sinal do Ponto).
 * Só avisa e leva à tela: ver {@see DecisaoDePessoasFonte}.
 */
final class MarcacaoForaDoLocalFonte extends DecisaoDePessoasFonte
{
    public const ACAO = 'decidir_marcacao_celular';

    public const SINAL = 'marcacao_fora_do_local';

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
        return ['marcação feita fora do local', 'marcações feitas fora do local'];
    }

    protected function origem(): string
    {
        return 'Ponto · aprovações do celular';
    }
}

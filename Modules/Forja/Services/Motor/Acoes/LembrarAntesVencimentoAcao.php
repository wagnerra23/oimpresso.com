<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Acoes;

use Modules\Forja\Entities\Motor\Tarefa;

/**
 * Caixa · `lembrar_antes_vencimento`: lembrete amigável ANTES do vencimento, para o cliente que
 * costuma pagar atrasado (AtrasoPrevistoFonte + PrevisaoDeAtraso).
 *
 * Os títulos da tarefa são relidos em `fin_titulos` da própria empresa na hora de preparar: só
 * entram os ainda em aberto que vencem de hoje em diante (venceu = é cobrança, não lembrete; pago
 * = some). Nenhum = nada a mandar. Mesmas travas de qualquer mensagem ao cliente (AcaoDeCobranca:
 * duas chaves, lista de ações, link só no envio, canal de cobrança).
 */
final class LembrarAntesVencimentoAcao extends AcaoDeCobranca
{
    public const ACAO = 'lembrar_antes_vencimento';

    public function acaoTipo(): string
    {
        return self::ACAO;
    }

    public function preparar(int $businessId, Tarefa $t): array
    {
        return $this->prepararLembrete($businessId, $t);
    }
}

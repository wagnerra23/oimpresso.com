<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Acoes;

use Modules\Forja\Entities\Motor\Tarefa;

/**
 * Caixa · `lembrar_titulo_grande`: lembrete educado ao cliente ANTES do vencimento do título grande
 * (TituloGrandeVencendoFonte: vence em até 3 dias e chega ao limiar de aviso da empresa).
 *
 * O texto é o do lembrete antes do vencimento ({@see AcaoDeCobranca::prepararLembrete}): os títulos da
 * tarefa relidos em `fin_titulos` da própria empresa, só os ainda em aberto que vencem de hoje em diante;
 * pago ou vencido = nada a mandar. É mensagem ao cliente final, com TODAS as travas da cobrança: as duas
 * chaves de envio, a lista `envio_cliente_acoes` (fora dela, a mensagem fica pronta e nada sai), o
 * "não cobrar" do cliente, o texto exato aprovado, o horário comercial, 1 mensagem do motor por cliente
 * a cada 48 h, o link de pagamento só no envio e o canal de cobrança da empresa.
 */
final class LembrarTituloGrandeAcao extends AcaoDeCobranca
{
    public const ACAO = 'lembrar_titulo_grande';

    public function acaoTipo(): string
    {
        return self::ACAO;
    }

    public function preparar(int $businessId, Tarefa $t): array
    {
        return $this->prepararLembrete($businessId, $t);
    }
}

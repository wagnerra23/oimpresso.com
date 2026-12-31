<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Acoes;

use Modules\Forja\Entities\Motor\Tarefa;

/**
 * Caixa · `cobrar_cliente`: lembrete de cobrança com os títulos em aberto e o link de pagamento.
 *
 * Os títulos da tarefa são relidos em `fin_titulos` da própria empresa na hora de preparar
 * (AcaoDeCobranca): título já pago some da mensagem; nenhum aberto = nada a mandar. O link de
 * pagamento entra no envio, no lugar de {@see AcaoDeCobranca::MARCA_LINK}.
 */
final class CobrarClienteAcao extends AcaoDeCobranca
{
    public const ACAO = 'cobrar_cliente';

    public function acaoTipo(): string
    {
        return self::ACAO;
    }

    public function preparar(int $businessId, Tarefa $t): array
    {
        $exp = (array) $t->explicacao;
        $ids = array_map('intval', array_keys((array) ($exp['titulos'] ?? [])));
        $titulos = $this->titulosAbertos($businessId, $ids);
        if ($titulos === []) {
            return $this->dispensada('dispensada', 'Os títulos desta cobrança já foram pagos ou baixados.');
        }

        $total = round(array_sum(array_column($titulos, 'valor_aberto')), 2);
        $linhas = array_map(
            fn (array $x): string => sprintf('- %s, %s em %s: %s', $x['nome'], $x['mensalidade'] ? 'vencida' : 'vencido', self::data($x['vencimento']), self::rs($x['valor_aberto'])),
            $titulos,
        );
        $comLink = self::linkLigado();
        $clienteId = isset($exp['cliente_id']) ? (int) $exp['cliente_id'] : null;
        $contato = $this->contato($businessId, $clienteId);
        $tom = $this->tom($businessId, $clienteId);
        $um = count($titulos) === 1;
        $lista = NomeDoTitulo::daLista($titulos);
        $abertura = match ($tom) {
            'formal'   => ($um ? 'Informamos que consta em aberto ' : 'Informamos que constam em aberto ').$lista.':',
            'amigavel' => ($um ? 'Passando para lembrar que ficou em aberto ' : 'Passando para lembrar que ficaram em aberto ').$lista.':',
            default    => ($um ? 'Consta em aberto ' : 'Constam em aberto ').$lista.':',
        };

        $mensagem = self::texto($tom, (string) ($contato['nome'] ?? ''), self::empresa($businessId), $abertura, $linhas, 'Total em aberto', $total, $comLink);

        return $this->pronto($contato, $mensagem, [
            'titulos'        => $titulos,
            'total'          => $total,
            'tom'            => $tom,
            'link_pagamento' => $comLink ? 'gerado no envio' : 'desligado',
        ], $t);
    }
}

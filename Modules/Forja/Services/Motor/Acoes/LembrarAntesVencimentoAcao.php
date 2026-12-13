<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Acoes;

use Carbon\CarbonImmutable;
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
        $exp = (array) $t->explicacao;
        $ids = array_map('intval', array_keys((array) ($exp['titulos'] ?? [])));
        $hoje = CarbonImmutable::now('America/Sao_Paulo')->toDateString();
        $titulos = $this->titulosAbertos($businessId, $ids, $hoje);
        if ($titulos === []) {
            return $this->dispensada('dispensada', 'Os títulos deste lembrete já foram pagos ou já venceram.');
        }

        $total = round(array_sum(array_column($titulos, 'valor_aberto')), 2);
        $linhas = array_map(
            fn (array $x): string => sprintf('- Título %s, vence em %s: %s', $x['numero'], self::data($x['vencimento']), self::rs($x['valor_aberto'])),
            $titulos,
        );
        $comLink = self::linkLigado();
        $clienteId = isset($exp['cliente_id']) ? (int) $exp['cliente_id'] : null;
        $contato = $this->contato($businessId, $clienteId);
        $tom = $this->tom($businessId, $clienteId);
        $um = count($titulos) === 1;
        $abertura = match ($tom) {
            'formal'   => $um ? 'Lembramos que o título abaixo vence em breve:' : 'Lembramos que os títulos abaixo vencem em breve:',
            'amigavel' => $um ? 'Só um lembrete: o título abaixo vence em breve.' : 'Só um lembrete: os títulos abaixo vencem em breve.',
            default    => $um ? 'Passando para lembrar que o título abaixo vence em breve:' : 'Passando para lembrar que os títulos abaixo vencem em breve:',
        };

        $mensagem = self::texto($tom, (string) ($contato['nome'] ?? ''), self::empresa($businessId), $abertura, $linhas, 'Total a vencer', $total, $comLink);

        return $this->pronto($contato, $mensagem, [
            'titulos'        => $titulos,
            'total'          => $total,
            'tom'            => $tom,
            'link_pagamento' => $comLink ? 'gerado no envio' : 'desligado',
        ], $t);
    }
}

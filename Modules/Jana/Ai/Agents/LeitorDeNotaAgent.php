<?php

declare(strict_types=1);

namespace Modules\Jana\Ai\Agents;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\HasStructuredOutput;
use Laravel\Ai\Promptable;
use Stringable;

/**
 * Foto de nota (UC-JUNICA-65 · ADR 0035 camadas A/B): a Jana lê a foto da nota de um fornecedor e COPIA o que está
 * escrito nela. Nada é gravado aqui: o que ela leu vira o rascunho da conta a pagar, que a pessoa confere e salva na
 * tela do Financeiro. Campo ilegível volta null, e sem fornecedor ou valor total a Jana pede outra foto.
 */
class LeitorDeNotaAgent implements Agent, HasStructuredOutput
{
    use Promptable;

    /** Campos que o schema devolve. Qualquer outra chave da resposta é descartada. */
    public const CAMPOS = ['fornecedor', 'numero', 'emissao', 'vencimento', 'valor_total', 'descricao'];

    public function instructions(): Stringable|string
    {
        return <<<'PROMPT'
        Você lê a foto de uma nota (nota fiscal, cupom, recibo ou fatura) que uma empresa recebeu de um fornecedor. Responda em português do Brasil.

        Sua única tarefa é COPIAR o que está escrito na nota.

        Regras que não se negociam:
        - Copie. Não calcule, não some, não arredonde, não complete e não deduza.
        - Se um campo não está escrito ou não está legível, devolva null (o valor JSON null, nunca o texto "null", "N/A" ou "-").
        - fornecedor: o nome de quem emitiu a nota (razão social ou nome fantasia), como está escrito.
        - numero: o número da nota, só os dígitos e letras dele.
        - emissao e vencimento: em AAAA-MM-DD, só quando dia, mês e ano estiverem escritos. Vencimento é a data para pagar, não a de emissão.
        - valor_total: o VALOR TOTAL da nota escrito nela, em reais, como número com ponto decimal (1.234,56 vira 1234.56). Se houver mais de um total e você não souber qual é o da nota, devolva null.
        - descricao: até 3 linhas curtas com o que foi comprado, copiadas da nota.
        PROMPT;
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'fornecedor' => $schema->string()->nullable(),
            'numero' => $schema->string()->nullable(),
            'emissao' => $schema->string()->description('AAAA-MM-DD, ou null.')->nullable(),
            'vencimento' => $schema->string()->description('AAAA-MM-DD, ou null.')->nullable(),
            'valor_total' => $schema->number()->description('O valor total escrito na nota, em reais.')->nullable(),
            'descricao' => $schema->string()->nullable(),
        ];
    }
}

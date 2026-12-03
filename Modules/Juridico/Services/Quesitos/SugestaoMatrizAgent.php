<?php

declare(strict_types=1);

namespace Modules\Juridico\Services\Quesitos;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\HasStructuredOutput;
use Laravel\Ai\Promptable;
use Stringable;

/**
 * Agente que SUGERE ligações prova × quesito na matriz do caso (US-JURIDICO-017 · ADR 0468 D5). Mesma camada de IA da
 * Jana (laravel/ai, ADR 0035), no desenho do `SugestaoFiscalAgent`: structured output, só sugere.
 *
 * Quem chama (`SugestoesDaMatriz`) trata a saída como dado não confiável e grava rascunho `pendente`. Nada entra na
 * matriz, na completude nem no dossiê sem o aceite do advogado.
 */
class SugestaoMatrizAgent implements Agent, HasStructuredOutput
{
    use Promptable;

    /**
     * @param  list<array{id: int, titulo: string, tipo: string, data: string|null, texto?: string}>  $provas
     * @param  list<array{id: int, codigo: string, texto: string}>  $quesitos
     */
    public function __construct(
        public array $provas,
        public array $quesitos,
    ) {}

    public function instructions(): Stringable|string
    {
        return <<<'PROMPT'
        Você ajuda um advogado previdenciário a organizar as provas de um caso. Responda em português do Brasil.
        Para cada quesito da perícia, indique SÓ as provas fornecidas que tratam daquele ponto, com base no título,
        no tipo, na data e, quando houver, no texto lido. Não invente prova, quesito, data, diagnóstico ou trecho.
        "forte" = a prova trata do ponto de forma direta; "parcial" = ajuda, mas precisa de outra prova.
        Na dúvida, não sugira. Não avalie se o cliente tem direito, não preveja resultado e não opine sobre a perícia.
        O motivo é uma frase curta dizendo por que a prova trata do quesito.
        PROMPT;
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'sugestoes' => $schema->array()->items(
                $schema->object([
                    'prova_id' => $schema->integer()->required(),
                    'quesito_id' => $schema->integer()->required(),
                    'forca' => $schema->string()->enum(['forte', 'parcial'])->required(),
                    'motivo' => $schema->string()->required(),
                ])
            )->required(),
        ];
    }

    public function montarPrompt(): string
    {
        $provas = json_encode($this->provas, JSON_UNESCAPED_UNICODE);
        $quesitos = json_encode($this->quesitos, JSON_UNESCAPED_UNICODE);

        return <<<PROMPT
        Provas do caso:
        {$provas}

        Quesitos do benefício pretendido:
        {$quesitos}

        Devolva até 30 sugestões, usando só os ids acima.
        PROMPT;
    }
}

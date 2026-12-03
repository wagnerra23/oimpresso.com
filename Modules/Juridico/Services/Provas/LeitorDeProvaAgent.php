<?php

declare(strict_types=1);

namespace Modules\Juridico\Services\Provas;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\HasStructuredOutput;
use Laravel\Ai\Promptable;
use Stringable;

/**
 * Leitura da prova do caso do escritório por OCR (US-JURIDICO-016 · ADR 0468 D5 · ADR 0035 camadas A/B).
 *
 * Mesmo desenho do agente de transcrição do Fisio: a IA só COPIA o que está escrito no documento — o texto inteiro, o
 * tipo e a data, a especialidade e o CID quando estão escritos, e até 10 trechos citados palavra por palavra. Não
 * opina sobre incapacidade, não diz se a prova é forte ou fraca, não promete resultado (OAB). Tudo é rascunho até o
 * advogado conferir; o serviço {@see LeituraDaProva} descarta trecho que não aparece literalmente no texto lido.
 */
class LeitorDeProvaAgent implements Agent, HasStructuredOutput
{
    use Promptable;

    /** Campos que o schema devolve. Qualquer outra chave da resposta é descartada pelo serviço. */
    public const CAMPOS = ['texto', 'tipo', 'data', 'especialidade', 'cid', 'trechos'];

    /** @param  list<string>  $tipos  chaves de `juridico.tipos_prova` */
    public function __construct(public readonly array $tipos = []) {}

    public function provider(): ?string
    {
        $p = config('juridico.ocr.provider');

        return is_string($p) && $p !== '' ? $p : null;
    }

    public function model(): ?string
    {
        $m = config('juridico.ocr.model');

        return is_string($m) && $m !== '' ? $m : null;
    }

    public function instructions(): Stringable|string
    {
        return <<<'PROMPT'
        Você lê documentos de saúde e de trabalho anexados a um processo previdenciário, para o advogado conferir depois. Responda em português do Brasil.

        Sua única tarefa é COPIAR o que está escrito no documento.

        Regras que não se negociam:
        - Copie literalmente. Não resuma, não traduza, não corrija, não complete.
        - Nunca interprete nem avalie. Não diga se há incapacidade, se a prova é boa ou ruim, nem o que o advogado deve fazer.
        - Se um campo não está escrito ou não está legível, devolva null (o valor JSON null, nunca o texto "null", "N/A" ou "-"). Nunca invente nem deduza.
        - texto: todo o texto legível do documento, na ordem em que aparece.
        - tipo: uma das chaves da lista informada no pedido que descreve o documento; null se nenhuma servir.
        - data: a data de emissão do documento em AAAA-MM-DD, quando dia, mês e ano estiverem escritos; senão null.
        - especialidade e cid: como estão escritos no documento; null se não houver.
        - trechos: até 10 trechos curtos que o advogado vai querer achar (início do acompanhamento, diagnóstico, tratamento, limitação descrita, afastamento). Cada trecho tem um rótulo curto e a citação COPIADA exatamente como está no texto.
        PROMPT;
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'texto' => $schema->string()->nullable(),
            'tipo' => $schema->string()->description('Uma das chaves informadas no pedido, ou null.')->nullable(),
            'data' => $schema->string()->description('Data do documento em AAAA-MM-DD, ou null.')->nullable(),
            'especialidade' => $schema->string()->nullable(),
            'cid' => $schema->string()->nullable(),
            'trechos' => $schema->array()->items(
                $schema->object([
                    'rotulo' => $schema->string()->required(),
                    'citacao' => $schema->string()->description('Copiada exatamente como está no texto.')->required(),
                ])
            )->required(),
        ];
    }

    public function montarPrompt(): string
    {
        return 'Leia o documento anexo. Tipos possíveis (use a chave): '.implode(', ', $this->tipos).'.';
    }
}

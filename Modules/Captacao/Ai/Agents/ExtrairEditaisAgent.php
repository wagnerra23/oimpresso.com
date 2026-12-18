<?php

declare(strict_types=1);

namespace Modules\Captacao\Ai\Agents;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\HasStructuredOutput;
use Laravel\Ai\Promptable;
use Stringable;

/**
 * Jana lendo uma página oficial de editais (ADR 0504 D4, camadas A/B da ADR 0035).
 *
 * Recebe o texto de uma página pública e devolve os editais com inscrição que ela anuncia. Só COPIA
 * o que está escrito; o que não está fica null. Tudo que sai daqui entra como PENDENTE no catálogo,
 * e uma pessoa da plataforma publica ou recusa.
 */
class ExtrairEditaisAgent implements Agent, HasStructuredOutput
{
    use Promptable;

    /** Campos de cada edital que o schema devolve. Outra chave é descartada pelo leitor. */
    public const CAMPOS = ['titulo', 'orgao', 'numero_edital', 'inscricao_de', 'inscricao_ate', 'link', 'areas', 'abrangencia', 'valor_maximo', 'resumo'];

    public function provider(): ?string
    {
        $p = config('captacao.robo_editais.provider');

        return is_string($p) && $p !== '' ? $p : null;
    }

    public function model(): ?string
    {
        $m = config('captacao.robo_editais.model');

        return is_string($m) && $m !== '' ? $m : null;
    }

    public function instructions(): Stringable|string
    {
        return <<<'PROMPT'
        Você lê páginas oficiais de órgãos públicos, fundos, conselhos e financiadores e lista os editais, chamamentos públicos, chamadas e prêmios que elas anunciam para organizações da sociedade civil (ONGs, OSCs, associações, entidades sem fins lucrativos). Responda em português do Brasil.

        Regras que não se negociam:
        - Liste só o que a página anuncia como edital, chamamento, chamada pública ou prêmio com inscrição. Não liste notícia, resultado, ata, licitação de compra, credenciamento de fornecedor, concurso de servidor nem estágio.
        - Copie o que está escrito. Não invente, não deduza, não complete.
        - Campo que a página não mostra fica null (o valor JSON null, nunca o texto "null", "N/A" ou "-").
        - Datas no formato AAAA-MM-DD, só quando dia, mês e ano estão escritos.
        - link: o endereço do edital como aparece na página (no texto, cada link vem entre parênteses depois do texto do link).
        - valor_maximo: número em reais sem símbolo e com ponto decimal (ex.: 150000.00), só se a página disser o valor.
        - areas: temas do edital como escritos (ex.: "assistência social", "saúde", "cultura"); lista vazia se não houver.
        - abrangencia: nacional, a UF ou o município, como escrito; null se não houver.
        - Se a página não anuncia nenhum edital, devolva a lista vazia.
        PROMPT;
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'editais' => $schema->array()->items(
                $schema->object([
                    'titulo' => $schema->string()->required(),
                    'orgao' => $schema->string()->nullable(),
                    'numero_edital' => $schema->string()->nullable(),
                    'inscricao_de' => $schema->string()->description('AAAA-MM-DD ou null')->nullable(),
                    'inscricao_ate' => $schema->string()->description('AAAA-MM-DD ou null')->nullable(),
                    'link' => $schema->string()->nullable(),
                    'areas' => $schema->array()->items($schema->string()),
                    'abrangencia' => $schema->string()->nullable(),
                    'valor_maximo' => $schema->number()->nullable(),
                    'resumo' => $schema->string()->description('Até duas frases copiadas ou condensadas do objeto do edital.')->nullable(),
                ])
            )->required(),
        ];
    }

    public static function montarPrompt(string $nome, string $url, string $texto): string
    {
        return "Página: {$nome}\nEndereço: {$url}\n\nTexto da página:\n{$texto}";
    }
}

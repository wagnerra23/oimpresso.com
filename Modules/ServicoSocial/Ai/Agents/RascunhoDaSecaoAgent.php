<?php

declare(strict_types=1);

namespace Modules\ServicoSocial\Ai\Agents;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\HasStructuredOutput;
use Laravel\Ai\Promptable;
use Stringable;

/**
 * Jana escreve o RASCUNHO de uma seção do laudo conjunto (E1-04 · ADR 0478 · ADR 0035 camadas A/B).
 *
 * Só organiza em texto o que a equipe e o paciente já registraram e que vem no pedido. Não
 * diagnostica, não conclui sobre deficiência, não sugere conduta e não assina: o schema só tem o
 * texto, e o serviço ainda limpa a linguagem ({@see \Modules\ServicoSocial\Services\LinguagemDoRascunho}).
 * Tudo que sai daqui é rascunho até o profissional da seção revisar e assinar (RDC 657/2022).
 */
class RascunhoDaSecaoAgent implements Agent, HasStructuredOutput
{
    use Promptable;

    public function provider(): ?string
    {
        $p = config('servicosocial.jana.provider');

        return is_string($p) && $p !== '' ? $p : null;
    }

    public function model(): ?string
    {
        $m = config('servicosocial.jana.model');

        return is_string($m) && $m !== '' ? $m : null;
    }

    public function instructions(): Stringable|string
    {
        return <<<'PROMPT'
        Você é a Jana e prepara o RASCUNHO de uma seção de um laudo biopsicossocial conjunto, escrito em português do Brasil, para o profissional responsável revisar, corrigir e assinar.

        Regras que não se negociam:
        - Use somente os dados que vêm no pedido. Não invente, não deduza e não complete com conhecimento geral.
        - Onde faltar informação, escreva entre colchetes o que o profissional precisa completar, por exemplo: [completar: tempo de evolução relatado].
        - Nunca afirme doença, nunca classifique gravidade e nunca conclua sobre deficiência ou direito. Quem conclui é a equipe.
        - Nunca use as palavras "diagnóstico", "diagnosticar", "diagnosticado", "cura", "curar", "certifico" ou "atesto".
        - Ao citar número de escala ou questionário, escreva "escore calculado" e o número, sem dizer se é alto, baixo, bom ou ruim.
        - Não sugira tratamento, conduta, exercício ou remédio.
        - Escreva em terceira pessoa, frases curtas, sem assinatura, sem data e sem nome de profissional.
        PROMPT;
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'texto' => $schema->string()->description('Texto do rascunho da seção, em parágrafos curtos.')->required(),
        ];
    }

    /** @param array<string, mixed> $dados o que foi registrado, já filtrado pelas autorizações do paciente */
    public static function montarPrompt(string $secao, array $dados): string
    {
        return "Seção do laudo: {$secao}.\n\nDados registrados (JSON):\n"
            .json_encode($dados, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT)
            ."\n\nEscreva o rascunho desta seção seguindo as regras.";
    }
}

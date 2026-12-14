<?php

declare(strict_types=1);

namespace Modules\Jana\Mcp\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\RateLimiter;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;
use Modules\Forja\Services\Motor\ConversaComDono;
use Modules\Jana\Mcp\Tools\Concerns\ToolDeNegocio;
use Modules\Jana\Services\Mcp\Negocio\LeitorDoMotor;

/**
 * US-COPI-152 — "Pergunte ao motor" pelo Claude: a mesma conversa da tela (`ConversaComDono`),
 * respondida por regra com os números da empresa e citando as fontes.
 *
 * Por aqui ela é SÓ resposta: não grava a troca, e os dois pedidos que na tela criam algo
 * ("cobra o João" → proposta; "não cobrar o João" → regra) são recusados com o link da tela.
 * A pergunta é dado, nunca instrução. Mesmo limite da tela: 500 caracteres e 30 perguntas por
 * hora por usuário (contador compartilhado com a tela).
 */
class MotorPerguntarTool extends Tool
{
    use ToolDeNegocio;

    protected string $name = 'motor-perguntar';

    protected string $title = 'Perguntar ao motor da empresa';

    protected string $description = 'Faz uma pergunta ao motor de decisão da SUA empresa (o "Pergunte ao motor" da tela) e devolve a resposta, calculada por regra com os números da empresa, com as fontes e links dos cartões citados. Ex.: "o que faço hoje?", "por que a Gráfica Alfa?", "quanto o motor rendeu?", "quem vai atrasar?". Não executa nada: não aprova, não envia e não cria cobrança nem regra.';

    public function schema(JsonSchema $schema): array
    {
        return [
            'pergunta' => $schema->string()
                ->description('A pergunta, em português (até '.ConversaComDono::LIMITE_CARACTERES.' caracteres).')
                ->required(),
        ];
    }

    public function handle(Request $request): Response
    {
        $businessId = $this->empresaDoDono($request);
        if ($businessId === null) {
            return $this->negado();
        }

        $pergunta = trim((string) $request->get('pergunta', ''));
        if ($pergunta === '') {
            return Response::error('Escreva uma pergunta.');
        }
        if (mb_strlen($pergunta) > ConversaComDono::LIMITE_CARACTERES) {
            return Response::error('A pergunta pode ter até '.ConversaComDono::LIMITE_CARACTERES.' caracteres.');
        }

        $userId = $this->usuarioDoToken($request);
        $chave = ConversaComDono::chaveDoLimite($userId);
        if (RateLimiter::tooManyAttempts($chave, ConversaComDono::LIMITE_POR_HORA)) {
            return Response::error('Limite de '.ConversaComDono::LIMITE_POR_HORA.' perguntas por hora atingido. Tente de novo em '.max(1, (int) ceil(RateLimiter::availableIn($chave) / 60)).' min.');
        }
        RateLimiter::hit($chave, 3600);

        try {
            $r = app(LeitorDoMotor::class)->perguntar($businessId, $userId, $pergunta, $this->hoje());
        } catch (\InvalidArgumentException $e) {
            return Response::error($e->getMessage());
        }

        return $this->resposta($r);
    }
}

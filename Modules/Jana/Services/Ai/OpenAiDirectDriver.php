<?php

namespace Modules\Jana\Services\Ai;

use App\Util\OtelHelper;
use Illuminate\Support\Facades\Log;
use Modules\Jana\Contracts\AiAdapter;
use Modules\Jana\Entities\Conversa;
use Modules\Jana\Exceptions\IaNaoRespondeu;
use Modules\Jana\Support\ContextoNegocio;
use Modules\Jana\Support\RespostaQueFalhou;
use OpenAI\Laravel\Facades\OpenAI;

/**
 * OpenAiDirectDriver — usa openai-php/laravel diretamente.
 * Fallback padrão quando LaravelAI não está disponível.
 * Ver adr/tech/0002-adapter-ia-laravelai-ou-openai.md.
 *
 * D9.a Wave 25 SATURATION — span observability zero-cost via OtelHelper::span
 * (config('otel.enabled') gateia). Tier 0 ADR 0093: business_id explícito do
 * ContextoNegocio (não auth()->user()->business_id porque driver pode rodar
 * em queue worker CT 100 sem session HTTP).
 */
class OpenAiDirectDriver implements AiAdapter
{
    /**
     * Uso da última chamada de chat. Ver AiAdapter::ultimoUsoTokens() —
     * quem persiste é o caller, não o driver.
     *
     * @var array{tokens_in: int|null, tokens_out: int|null}
     */
    protected array $ultimoUso = ['tokens_in' => null, 'tokens_out' => null];

    /** @var array{path:string,status:string,cache_hit:bool,recall_count:int,jobs_dispatched:int,error_class:?string} */
    protected array $ultimoResultadoStream = [
        'path' => 'idle',
        'status' => 'idle',
        'cache_hit' => false,
        'recall_count' => 0,
        'jobs_dispatched' => 0,
        'error_class' => null,
    ];

    /** {@inheritDoc} */
    public function ultimoUsoTokens(): array
    {
        return $this->ultimoUso;
    }

    /** {@inheritDoc} */
    public function ultimoResultadoStream(): array
    {
        return $this->ultimoResultadoStream;
    }

    public function gerarBriefing(ContextoNegocio $ctx): string
    {
        if (config('copiloto.dry_run')) {
            return $this->fixtureBriefing($ctx);
        }

        $ctxSanitizado = $this->sanitizarContexto($ctx);
        $prompt        = $this->montarPromptBriefing($ctxSanitizado);

        // D9.a Wave 25 — OTel span explícito com business_id do ContextoNegocio
        // (driver pode rodar fora de HTTP context — CT 100 queue worker).
        return OtelHelper::span('jana.openai.gerar_briefing', [
            'business_id' => $ctx->businessId,
            'model'       => (string) config('copiloto.openai.model_chat', 'gpt-6-luna'),
        ], function () use ($prompt, $ctx) {
            return $this->doGerarBriefing($prompt, $ctx);
        });
    }

    private function doGerarBriefing(string $prompt, ContextoNegocio $ctx): string
    {
        try {
            $response = OpenAI::chat()->create([
                ...self::parametrosDoModelo(
                    (string) config('copiloto.openai.model_chat', 'gpt-6-luna'),
                    (int) config('copiloto.openai.max_tokens_chat', 2000),
                ),
                'messages'    => [
                    ['role' => 'system', 'content' => $this->systemPrompt()],
                    ['role' => 'user',   'content' => $prompt],
                ],
            ]);

            $texto     = $response->choices[0]->message->content ?? '';
            $tokensIn  = $response->usage->promptTokens ?? 0;
            $tokensOut = $response->usage->completionTokens ?? 0;

            Log::channel('copiloto-ai')->info('gerarBriefing', [
                'business_id' => $ctx->businessId,
                'tokens_in'   => $tokensIn,
                'tokens_out'  => $tokensOut,
            ]);

            return $texto;
        } catch (\Throwable $e) {
            Log::channel('copiloto-ai')->error('gerarBriefing error: ' . $e->getMessage());

            return $this->fixtureBriefing($ctx);
        }
    }

    public function sugerirMetas(ContextoNegocio $ctx, string $prompt): array
    {
        if (config('copiloto.dry_run')) {
            return $this->fixtureSugestoes($ctx);
        }

        $ctxSanitizado    = $this->sanitizarContexto($ctx);
        $promptCompleto   = $this->montarPromptSugestoes($ctxSanitizado, $prompt);

        $schema = [
            'type' => 'object',
            'properties' => [
                'propostas' => [
                    'type'  => 'array',
                    'items' => [
                        'type'       => 'object',
                        'required'   => ['nome', 'metrica', 'valor_alvo', 'periodo', 'dificuldade', 'racional', 'dependencias'],
                        'properties' => [
                            'nome'         => ['type' => 'string'],
                            'metrica'      => ['type' => 'string'],
                            'valor_alvo'   => ['type' => 'number'],
                            'periodo'      => ['type' => 'string'],
                            'dificuldade'  => ['type' => 'string', 'enum' => ['facil', 'realista', 'ambicioso']],
                            'racional'     => ['type' => 'string'],
                            'dependencias' => ['type' => 'array', 'items' => ['type' => 'string']],
                        ],
                    ],
                ],
            ],
            'required' => ['propostas'],
        ];

        try {
            $response = OpenAI::chat()->create([
                ...self::parametrosDoModelo(
                    (string) config('copiloto.openai.model_suggestions', 'gpt-6-luna'),
                    (int) config('copiloto.openai.max_tokens_suggest', 4000),
                ),
                'response_format' => [
                    'type'        => 'json_schema',
                    'json_schema' => [
                        'name'   => 'propostas_metas',
                        'strict' => true,
                        'schema' => $schema,
                    ],
                ],
                'messages' => [
                    ['role' => 'system', 'content' => $this->systemPrompt()],
                    ['role' => 'user',   'content' => $promptCompleto],
                ],
            ]);

            $json      = $response->choices[0]->message->content ?? '{}';
            $tokensIn  = $response->usage->promptTokens ?? 0;
            $tokensOut = $response->usage->completionTokens ?? 0;

            Log::channel('copiloto-ai')->info('sugerirMetas', [
                'business_id' => $ctx->businessId,
                'tokens_in'   => $tokensIn,
                'tokens_out'  => $tokensOut,
            ]);

            $decoded = json_decode($json, true);

            // Validar shape mínimo
            if (! isset($decoded['propostas']) || ! is_array($decoded['propostas'])) {
                Log::channel('copiloto-ai')->warning('sugerirMetas: shape inválido, usando fixture', ['raw' => $json]);

                return $this->fixtureSugestoes($ctx);
            }

            foreach ($decoded['propostas'] as $p) {
                foreach (['nome', 'metrica', 'valor_alvo', 'periodo', 'dificuldade', 'racional', 'dependencias'] as $campo) {
                    if (! array_key_exists($campo, $p)) {
                        Log::channel('copiloto-ai')->warning("sugerirMetas: campo {$campo} ausente, usando fixture");

                        return $this->fixtureSugestoes($ctx);
                    }
                }

                if (! in_array($p['dificuldade'], ['facil', 'realista', 'ambicioso'])) {
                    return $this->fixtureSugestoes($ctx);
                }
            }

            return $decoded['propostas'];
        } catch (\Throwable $e) {
            Log::channel('copiloto-ai')->error('sugerirMetas error: ' . $e->getMessage());

            return $this->fixtureSugestoes($ctx);
        }
    }

    public function responderChat(Conversa $conv, string $mensagem): string
    {
        // Zera — saída curta (dry-run/erro) não herda usage de chamada anterior.
        $this->ultimoUso = ['tokens_in' => null, 'tokens_out' => null];

        if (config('copiloto.dry_run')) {
            return "(dry-run) Recebi: \"{$mensagem}\". Quando a IA estiver plugada, eu respondo de verdade.";
        }

        $messages = $this->montarMessagesChat($conv, $mensagem);

        try {
            $response = OpenAI::chat()->create([
                ...self::parametrosDoModelo(
                    (string) config('copiloto.openai.model_chat', 'gpt-6-luna'),
                    (int) config('copiloto.openai.max_tokens_chat', 2000),
                ),
                'messages'    => $messages,
            ]);

            $texto     = $response->choices[0]->message->content ?? '';
            $tokensIn  = $response->usage->promptTokens ?? 0;
            $tokensOut = $response->usage->completionTokens ?? 0;

            // NÃO gravar aqui: este método retorna ANTES do controller criar a
            // Mensagem assistant do turno. O caller persiste — ver
            // AiAdapter::ultimoUsoTokens().
            $this->ultimoUso = ['tokens_in' => $tokensIn, 'tokens_out' => $tokensOut];
            if (trim($texto) === '') {
                throw IaNaoRespondeu::vazia();
            }

            Log::channel('copiloto-ai')->info('responderChat', [
                'conversa_id' => $conv->id,
                'tokens_in'   => $tokensIn,
                'tokens_out'  => $tokensOut,
            ]);

            return $texto;
        } catch (\Throwable $e) {
            Log::channel('copiloto-ai')->error('responderChat error: ' . $e->getMessage());

            return RespostaQueFalhou::SEM_CONEXAO;
        }
    }

    /**
     * Streaming via OpenAI::chat()->createStreamed() — SSE-friendly.
     *
     * Yields chunks de texto à medida que o modelo gera. Caller (controller)
     * é responsável por enviar cada chunk pro client via SSE e persistir o
     * texto completo + tokens ao fim.
     *
     * Tokens vêm no último chunk (com finish_reason). API OpenAI streaming
     * não envia usage por padrão — precisa `stream_options: {include_usage: true}`.
     */
    public function responderChatStream(Conversa $conv, string $mensagem): \Generator
    {
        // Zera — ver responderChat().
        $this->ultimoUso = ['tokens_in' => null, 'tokens_out' => null];
        $this->ultimoResultadoStream = [
            'path' => 'llm',
            'status' => 'running',
            'cache_hit' => false,
            'recall_count' => 0,
            'jobs_dispatched' => 0,
            'error_class' => null,
        ];

        if (config('copiloto.dry_run')) {
            $this->ultimoResultadoStream['path'] = 'dry_run';
            $this->ultimoResultadoStream['status'] = 'ok';
            // Simula stream em dry-run pra UX dev (sem custo).
            $fake = "(dry-run) Recebi: \"{$mensagem}\". Quando a IA estiver plugada, eu respondo de verdade.";
            foreach (str_split($fake, 8) as $chunk) {
                usleep(50_000); // 50ms entre chunks pra simular network
                yield $chunk;
            }
            return;
        }

        $messages = $this->montarMessagesChat($conv, $mensagem);
        $tokensIn = 0;
        $tokensOut = 0;
        $textoCompleto = '';

        try {
            $stream = OpenAI::chat()->createStreamed([
                ...self::parametrosDoModelo(
                    (string) config('copiloto.openai.model_chat', 'gpt-6-luna'),
                    (int) config('copiloto.openai.max_tokens_chat', 2000),
                ),
                'messages'      => $messages,
                'stream_options' => ['include_usage' => true],
            ]);

            foreach ($stream as $response) {
                // Cada $response é uma CreateResponse (delta) ou final usage object.
                $delta = $response->choices[0]->delta->content ?? null;
                if (! empty($delta)) {
                    $textoCompleto .= $delta;
                    yield $delta;
                }

                // Último chunk traz usage (gpt-4o-mini com include_usage)
                if (isset($response->usage)) {
                    $tokensIn = $response->usage->promptTokens ?? 0;
                    $tokensOut = $response->usage->completionTokens ?? 0;
                }
            }

            // NÃO gravar aqui. Este trecho roda durante o `next()` do foreach do
            // caller — ANTES do controller criar a Mensagem assistant do turno.
            // O caller persiste — ver AiAdapter::ultimoUsoTokens().
            $this->ultimoUso = ['tokens_in' => $tokensIn, 'tokens_out' => $tokensOut];
            if (trim($textoCompleto) === '') {
                throw IaNaoRespondeu::vazia();
            }

            Log::channel('copiloto-ai')->info('responderChatStream', [
                'conversa_id' => $conv->id,
                'tokens_in'   => $tokensIn,
                'tokens_out'  => $tokensOut,
                'chars_out'   => mb_strlen($textoCompleto),
            ]);
            $this->ultimoResultadoStream['status'] = 'ok';
        } catch (\Throwable $e) {
            $this->ultimoResultadoStream['status'] = $textoCompleto !== '' ? 'partial_error' : 'error';
            $this->ultimoResultadoStream['error_class'] = $e::class;
            Log::channel('copiloto-ai')->error('responderChatStream error: ' . $e->getMessage());
            yield \Modules\Jana\Services\IaFora\MonitorDaIa::ehFalhaDoProvedor($e)
                ? "\n\n" . \Modules\Jana\Services\IaFora\MonitorDaIa::MENSAGEM_NA_CONVERSA
                : "\n\n" . RespostaQueFalhou::erroNosso($e->getMessage());
        }
    }

    /**
     * Monta o array messages [system, ...histórico, user] — extraído de
     * responderChat() pra reuso entre versões blocking e streaming.
     */
    protected function montarMessagesChat(Conversa $conv, string $mensagem): array
    {
        $historico = $conv->mensagens()
            ->whereIn('role', ['user', 'assistant'])
            ->orderByDesc('created_at')
            ->limit(20)
            ->get()
            ->reverse()
            ->values();

        $messages = [['role' => 'system', 'content' => $this->systemPrompt()]];

        foreach ($historico as $msg) {
            $messages[] = ['role' => $msg->role, 'content' => $msg->content];
        }

        // Garante que a mensagem atual está no fim (pode já estar no histórico)
        $lastMessage = end($messages);
        if ($lastMessage['role'] !== 'user' || $lastMessage['content'] !== $mensagem) {
            $messages[] = ['role' => 'user', 'content' => $mensagem];
        }

        return $messages;
    }

    // ─── Sanitização ─────────────────────────────────────────────────────────

    /** Mascara CPF (000.000.000-00) e CNPJ (00.000.000/0000-00) em strings. # pii-allowlist (placeholder de formato, não PII real) */
    public function mascararDocumentos(string $texto): string
    {
        // CPF: 000.000.000-00 ou 00000000000  # pii-allowlist (placeholder de formato)
        $texto = preg_replace('/\b\d{3}\.?\d{3}\.?\d{3}-?\d{2}\b/', 'XXX.XXX.XXX-NN', $texto);
        // CNPJ: 00.000.000/0000-00 ou 00000000000000  # pii-allowlist (placeholder de formato)
        $texto = preg_replace('/\b\d{2}\.?\d{3}\.?\d{3}\/?0001-?\d{2}\b/', 'XX.XXX.XXX/0001-NN', $texto);

        return $texto;
    }

    /**
     * Retorna cópia do contexto com documentos mascarados.
     * Sanitiza businessName e observacoes.
     */
    protected function sanitizarContexto(ContextoNegocio $ctx): ContextoNegocio
    {
        return new ContextoNegocio(
            businessId:     $ctx->businessId,
            businessName:   $this->mascararDocumentos($ctx->businessName),
            faturamento90d: $ctx->faturamento90d,
            clientesAtivos: $ctx->clientesAtivos,
            modulosAtivos:  $ctx->modulosAtivos,
            metasAtivas:    $ctx->metasAtivas,
            observacoes:    $ctx->observacoes !== null ? $this->mascararDocumentos($ctx->observacoes) : null,
        );
    }

    // ─── Prompts ─────────────────────────────────────────────────────────────

    protected function systemPrompt(): string
    {
        return <<<PROMPT
        Você é o Copiloto do oimpresso, um assistente de IA para gestores de pequenas e médias empresas brasileiras.
        Responda sempre em português brasileiro.
        Seja direto, prático e orientado a resultados.
        Nunca sugira ações ilegais ou antiéticas.
        Nunca invente dados — baseie-se apenas no contexto fornecido.
        Quando não tiver informação suficiente, peça esclarecimentos.
        PROMPT;
    }

    protected function montarPromptBriefing(ContextoNegocio $ctx): string
    {
        $fat = collect($ctx->faturamento90d)
            ->map(fn($m) => "  {$m['mes']}: R$ " . number_format($m['valor'], 2, ',', '.'))
            ->implode("\n");

        $metas = collect($ctx->metasAtivas)
            ->map(fn($m) => "  - {$m['nome']}: alvo R$ " . number_format($m['valor_alvo'], 2, ',', '.') . ' / realizado R$ ' . number_format($m['realizado'], 2, ',', '.'))
            ->implode("\n");

        return <<<PROMPT
        Faça um briefing rápido e amigável para o gestor da empresa "{$ctx->businessName}".

        Dados disponíveis:
        - Clientes ativos: {$ctx->clientesAtivos}
        - Faturamento últimos 90 dias (por mês):
        {$fat}
        - Módulos ativos: {$ctx->modulosAtivos}
        - Metas ativas:
        {$metas}

        Seja conciso (3-5 frases). Destaque tendência e uma oportunidade óbvia. Termine convidando o gestor a pedir sugestões de metas.
        PROMPT;
    }

    protected function montarPromptSugestoes(ContextoNegocio $ctx, string $promptUsuario): string
    {
        $fat = collect($ctx->faturamento90d)
            ->map(fn($m) => "  {$m['mes']}: R$ " . number_format($m['valor'], 2, ',', '.'))
            ->implode("\n");

        return <<<PROMPT
        Contexto da empresa "{$ctx->businessName}":
        - Clientes ativos: {$ctx->clientesAtivos}
        - Faturamento últimos 90 dias:
        {$fat}
        - Módulos ativos: {$ctx->modulosAtivos}

        Pedido do gestor: {$promptUsuario}

        Gere de 3 a 5 propostas de metas em 3 cenários de dificuldade (fácil, realista, ambicioso).
        Pelo menos uma proposta deve ser do tipo "realista".
        Baseie os valores numéricos no histórico fornecido — não invente dados.
        PROMPT;
    }

    // ─── Fixtures ────────────────────────────────────────────────────────────

    protected function fixtureBriefing(ContextoNegocio $ctx): string
    {
        $nomeBiz  = $ctx->businessName;
        $clientes = $ctx->clientesAtivos;

        return "Olá! Sou seu Copiloto. Estou olhando {$nomeBiz} — vejo {$clientes} clientes ativos "
            . 'e ' . count($ctx->faturamento90d) . ' meses de faturamento nos últimos 90 dias. '
            . 'Quer que eu sugira metas pro próximo período? É só pedir.';
    }

    protected function fixtureSugestoes(ContextoNegocio $ctx): array
    {
        return [
            [
                'nome'        => 'Faturamento — conservador',
                'metrica'     => 'faturamento',
                'valor_alvo'  => 120000,
                'periodo'     => 'mensal',
                'dificuldade' => 'facil',
                'racional'    => 'Manter base atual com +10% sobre média 90d.',
                'dependencias' => [],
            ],
            [
                'nome'        => 'Faturamento — realista',
                'metrica'     => 'faturamento',
                'valor_alvo'  => 180000,
                'periodo'     => 'mensal',
                'dificuldade' => 'realista',
                'racional'    => '+50% requer campanha em clientes B + upsell de módulos.',
                'dependencias' => ['Grow', 'PontoWr2 em 2 clientes'],
            ],
            [
                'nome'        => 'Faturamento — ambicioso',
                'metrica'     => 'faturamento',
                'valor_alvo'  => 300000,
                'periodo'     => 'mensal',
                'dificuldade' => 'ambicioso',
                'racional'    => 'Alavancagem total: ativar 49 businesses + captar 10 novos.',
                'dependencias' => ['Grow', 'Campanha reativação', 'Comercial dedicado'],
            ],
        ];
    }

    /**
     * Parâmetros de modelo da chamada. `temperature` e `max_tokens` só vão para a família
     * gpt-4: o gpt-6-luna (padrão desde 14/12, PR #12399) recusa `temperature` com HTTP 400
     * `unsupported_value` (medido em prod 2026-12-15) e exige `max_completion_tokens` no
     * lugar de `max_tokens`. Sem isto o driver cairia em silêncio no fixture/fallback.
     *
     * @return array<string, mixed>
     */
    public static function parametrosDoModelo(string $model, int $maxTokens): array
    {
        if (str_starts_with($model, 'gpt-4')) {
            return [
                'model'       => $model,
                'max_tokens'  => $maxTokens,
                'temperature' => (float) config('copiloto.openai.temperature', 0.7),
            ];
        }

        return [
            'model'                 => $model,
            'max_completion_tokens' => $maxTokens,
        ];
    }
}

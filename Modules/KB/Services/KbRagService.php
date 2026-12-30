<?php

declare(strict_types=1);

namespace Modules\KB\Services;

use App\Util\OtelHelper;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Modules\Jana\Ai\Agents\KbAnswerAgent;
use Modules\Jana\Entities\Mcp\McpMemoryDocument;
use Modules\Jana\Services\Kb\KbAnswerService;
use App\Support\Privacy\PiiRedactor;
use Modules\KB\Entities\KbNode;
use Modules\KB\Services\Dtos\MetaSuggestion;
use Modules\KB\Services\Dtos\RagResult;
use Modules\KB\Services\Dtos\SummaryResult;

/**
 * KbRagService — service principal de IA do KB Unificado (ONDA 4).
 *
 * 3 capacidades canônicas (SCHEMA-DB-V1 §11):
 *   1. ask($query, $businessId, $userId?, $opts) → RagResult
 *      Pergunta livre sobre o KB. RAG flow: retrieve → prompt LLM → parse → cite.
 *
 *   2. summarize($nodeSlug, $businessId) → SummaryResult
 *      Resumo TL;DR de 1 node específico (ADR longo, session log denso, runbook).
 *
 *   3. suggestMeta($bodyBlocks, $businessId) → MetaSuggestion
 *      Auto-tag (title/excerpt/tags) a partir do rascunho do composer.
 *
 * Pattern (ADR 0035 + ADR 0048):
 *   - REUSA laravel/ai SDK via KbAnswerAgent (Modules/Jana/Ai/Agents/) — NÃO criar provider novo.
 *   - Retrieval: uma busca só, a da Jana ({@see KbAnswerService::retrieve}, a mesma do `kb-answer`),
 *     sobre `mcp_memory_documents`. A ordem devolvida por ela é a ordem das fontes.
 *   - Artigo escrito na própria empresa (sem documento de origem) NÃO está nesse índice: a
 *     pergunta à IA não o encontra.
 *   - Citações: numeração [1][2][3] no prompt; resposta DEVE referenciar índices.
 *
 * Multi-tenant Tier 0 (ADR 0093):
 *   - $businessId é parâmetro EXPLÍCITO em todos os métodos públicos
 *   - Nunca usa session() em código de service (ADR 0093 §4)
 *   - Reaplicado na busca da Jana e na troca documento → nó (queries Eloquent)
 *
 * Custo monitorado (audit em mcp_audit_log):
 *   - Cada chamada loga tokens_in + tokens_out + cost_estimated_brl + corpus_hash
 *   - Cache Redis TTL 1h pra ask() — key = hash(query + businessId + corpus_hash)
 *   - Cache TTL 6h pra summarize() — key = nodeSlug + businessId + updated_at
 *
 * @see memory/requisitos/KB/SCHEMA-DB-V1.md §11
 * @see memory/requisitos/KB/BRIEFING.md
 * @see memory/decisions/proposals/0149-kb-unificado-grafo-conhecimento-modulo-ia-central.md
 * @see memory/decisions/0035-stack-ai-canonica-wagner-2026-04-26.md
 * @see memory/decisions/0048-framework-agentes-laravel-ai-vizra-rejeitada.md
 */
class KbRagService
{
    /**
     * Top-N final passado pro prompt do LLM.
     */
    public const PROMPT_TOP_N = 6;

    /**
     * Documentos pedidos à busca, antes de trocar por nó legível e cortar no top-N.
     */
    public const RETRIEVE_TOP_K = 20;

    /**
     * TTL do cache Redis pra respostas ask().
     */
    public const CACHE_ASK_TTL_S = 3600;          // 1h

    /**
     * TTL do cache Redis pra summarize().
     */
    public const CACHE_SUMMARIZE_TTL_S = 21600;   // 6h

    /**
     * USD → BRL aproximado pra custo estimado.
     * Configurável via config('kb.usd_to_brl', 5.0).
     */
    public const USD_TO_BRL_FALLBACK = 5.0;

    /**
     * Preços por 1M tokens (gpt-4o-mini, ADR 0035 Brain A).
     * Atualizar quando mudar modelo default.
     */
    public const PRICE_INPUT_PER_M_USD  = 0.15;
    public const PRICE_OUTPUT_PER_M_USD = 0.60;

    /**
     * Razões de degradação: a resposta sai (HTTP 200), mas alguma etapa falhou.
     * Sem o sinal, "o KB não tem isso" e "a busca não funcionou" são a mesma resposta.
     */
    public const DEGRADED_RETRIEVAL_FAILED   = 'retrieval_failed';    // a busca lançou erro
    public const DEGRADED_RETRIEVAL_FALLBACK = 'retrieval_fallback';  // índice semântico caiu; veio do FULLTEXT
    public const DEGRADED_CORPUS_HASH_FAILED = 'corpus_hash_failed';  // hash de versão caiu no fallback

    /**
     * Este é o caso mais enganoso dos que existem aqui: o retrieval ACHOU as fontes,
     * o LLM caiu, e a resposta devolvida é a mesma de "não encontrei isso no KB".
     * O leitor conclui que o conteúdo não existe — quando ele existe e foi achado.
     */
    public const DEGRADED_LLM_FAILED = 'llm_failed';

    public function __construct(
        // Service não recebe businessId no constructor — métodos públicos
        // recebem explicitamente pra evitar dependência de container scope.
    ) {}

    // ==================================================================
    // 1. ASK — RAG sobre o corpus completo
    // ==================================================================

    /**
     * Pergunta livre sobre o KB. RAG flow completo.
     *
     * Flow:
     *   1) Sanitize query (PII redact — usuário pode digitar CPF acidentalmente)
     *   2) Calcula corpus version hash
     *   3) Tenta cache Redis (key = hash(query + biz + corpus_hash))
     *   4) Busca da Jana → documentos → nós legíveis da empresa
     *   5) Corta no top-N, na ordem da busca
     *   6) Monta prompt "FONTES" numerado [1][2][3]…
     *   7) Call KbAnswerAgent (laravel/ai SDK)
     *   8) Parse resposta + extract citações
     *   9) Grava cache
     *   10) Retorna RagResult
     *
     * UC-KB-02 [T0]: as fontes passam pela mesma trava da leitura
     * ({@see KbNode::scopeAcessivelPara}). `$user` nulo = leitor sem privilégio
     * (só documento sem `admin_only`/`scope_required`), nunca "vê tudo".
     *
     * @param  array{idempotency_key?:string,top_n?:int,bypass_cache?:bool}  $opts
     */
    public function ask(string $query, int $businessId, ?int $userId = null, array $opts = [], ?\App\User $user = null): RagResult
    {
        $this->assertBusinessId($businessId);

        // Wave 12 — OTel span (ADR 0155 D9.a). Zero-cost se config('otel.enabled')=false.
        // PII: hash(query) curto pra correlate sem expor texto. business_id Tier 0.
        return OtelHelper::span('kb.rag.ask', [
            'module'      => 'KB',
            'business_id' => $businessId,
            'user_id'     => (int) ($userId ?? 0),
            'query_hash'  => substr(sha1(trim($query)), 0, 12),
            'top_n'       => (int) ($opts['top_n'] ?? self::PROMPT_TOP_N),
        ], function () use ($query, $businessId, $userId, $opts, $user) {
            return $this->doAsk($query, $businessId, $userId, $opts, $user);
        });
    }

    /**
     * Wave 12 — implementação real de ask() (extraída pra envolver em OtelHelper::span).
     *
     * @param  array{idempotency_key?:string,top_n?:int,bypass_cache?:bool}  $opts
     */
    protected function doAsk(string $query, int $businessId, ?int $userId, array $opts, ?\App\User $user = null): RagResult
    {
        $startedAt = microtime(true);

        $query = trim($query);
        if ($query === '') {
            return RagResult::notFound(0);
        }

        // 1) PII redact — antes de qualquer log/cache/LLM
        $querySanitized = $this->redactPii($query);

        // 2) Corpus version hash
        $degradacoes = [];
        $corpusHash  = $this->corpusVersionHash($businessId, $degradacoes);

        // 3) Cache check
        // A chave inclui o perfil de acesso: sem isso a resposta montada com documento
        // restrito para um admin seria servida do cache a um usuário comum.
        $cacheKey = $this->askCacheKey($querySanitized, $businessId, $corpusHash, $opts)
            . ':acc:' . $this->perfilNaEmpresa($user, $businessId);
        $bypassCache = (bool) ($opts['bypass_cache'] ?? false);

        if (! $bypassCache && ($cached = Cache::get($cacheKey))) {
            if ($cached instanceof RagResult) {
                $latency = $this->latencyMs($startedAt);
                return new RagResult(
                    answer: $cached->answer,
                    sources: $cached->sources,
                    latencyMs: $latency,
                    tokensIn: 0,
                    tokensOut: 0,
                    costEstimatedBrl: 0.0,
                    confidence: $cached->confidence,
                    corpusVersionHash: $corpusHash,
                    cacheHit: true,
                    // Resultado degradado nunca é gravado no cache (ver passo 9),
                    // então um hit é sempre íntegro.
                    degradations: [],
                );
            }
        }

        // 4) Retrieve top-K — e só o que este usuário pode ler (UC-KB-02).
        $topK = $this->buscarFontes($querySanitized, $businessId, $user, $degradacoes);
        if ($topK->isEmpty()) {
            // Aqui moram DUAS situações que antes colapsavam no mesmo retorno:
            //   (a) o retrieval falhou  → $degradacoes != []
            //   (b) a busca não achou nada → $degradacoes == []
            // A resposta segue 200 (disponibilidade é escolha deliberada), mas quem
            // consome agora consegue separar "a base não tem" de "a busca não funcionou".
            return RagResult::notFound(
                $this->latencyMs($startedAt),
                $corpusHash,
                $degradacoes,
            );
        }

        // 5) Top-N, na ordem da busca
        $topN = $topK->take((int) ($opts['top_n'] ?? self::PROMPT_TOP_N));

        // 6+7+8) Prompt + LLM + parse
        // O trecho vem do corpo do documento: redige dado pessoal antes do provedor externo.
        $fontesText = $this->redactPii($this->renderFontesBlock($topN));
        $agent = new KbAnswerAgent(
            pergunta: $querySanitized,
            fontes: $fontesText,
            maxCitacoes: min($topN->count(), 5),
        );

        try {
            $response = $agent->prompt($agent->montarPrompt());
            $rawText  = (string) $response;

            $tokensIn  = (int) ($response->usage->promptTokens ?? 0);
            $tokensOut = (int) ($response->usage->completionTokens ?? 0);
        } catch (\Throwable $e) {
            Log::channel('copiloto-ai')->error('KbRagService::ask LLM falhou', [
                'business_id'    => $businessId,
                'user_id'        => $userId,
                'sources_found'  => $topN->count(), // o retrieval funcionou — quem caiu foi o LLM
                'error'          => $e->getMessage(),
            ]);

            // Mantém a resposta 200 e o texto atual (trocar a mensagem é decisão de
            // produto), mas registra que houve falha: sem isto, "o LLM caiu depois de
            // achar 6 fontes" e "o KB não tem o assunto" são a mesma resposta.
            return RagResult::notFound(
                $this->latencyMs($startedAt),
                $corpusHash,
                array_merge($degradacoes, [self::DEGRADED_LLM_FAILED]),
            );
        }

        $parsed = $this->parseAgentResponse($rawText);

        // Sources finais: mesma ordem (e numeração) do prompt
        $sources = $topN->map(function (array $hit) {
            return [
                'kb_node_id' => $hit['kb_node_id'],
                'slug'       => $hit['slug'],
                'type'       => $hit['type'],
                'title'      => $hit['title'],
                'snippet'    => $hit['snippet'],
            ];
        })->values()->all();

        $cost = $this->estimateCostBrl($tokensIn, $tokensOut);

        $result = new RagResult(
            answer: $parsed['answer'],
            sources: $sources,
            latencyMs: $this->latencyMs($startedAt),
            tokensIn: $tokensIn,
            tokensOut: $tokensOut,
            costEstimatedBrl: $cost,
            confidence: $parsed['confidence'],
            corpusVersionHash: $corpusHash,
            cacheHit: false,
            // Pode haver degradação mesmo com resposta boa — ex: corpus_hash_failed,
            // que força cache miss em toda chamada e encarece sem sintoma visível.
            degradations: $degradacoes,
        );

        // 9) Cache write — degradado NUNCA entra no cache. A condição de sources já
        // barrava o caso vazio; o degraded() é explícito pra que uma mudança futura
        // naquela condição não passe a persistir resultado de pipeline quebrado por 1h.
        if (! $bypassCache && ! empty($sources) && ! $result->degraded()) {
            Cache::put($cacheKey, $result, self::CACHE_ASK_TTL_S);
        }

        Log::channel('copiloto-ai')->info('KbRagService::ask', [
            'business_id'        => $businessId,
            'user_id'            => $userId,
            'sources_count'      => count($sources),
            'tokens_in'          => $tokensIn,
            'tokens_out'         => $tokensOut,
            'cost_brl'           => $cost,
            'latency_ms'         => $result->latencyMs,
            'corpus_hash'        => substr($corpusHash, 0, 12),
            'confidence'         => $result->confidence,
            'degraded'           => $result->degraded(),
            'degradation'        => $result->degradations,
        ]);

        return $result;
    }

    // ==================================================================
    // 2. SUMMARIZE — resumo TL;DR de 1 node
    // ==================================================================

    /**
     * Resumo TL;DR de 1 node específico.
     *
     * Para bridges canon (ADR/session/charter/...), lê body do mcp_memory_documents.
     * Para artigos editáveis, serializa body_blocks.
     *
     * UC-KB-02 [T0]: nó que o usuário não pode ler é "não encontrado" (404), igual
     * à leitura. `$user` nulo = leitor sem privilégio.
     */
    public function summarize(string $nodeSlug, int $businessId, ?\App\User $user = null): SummaryResult
    {
        $this->assertBusinessId($businessId);
        $startedAt = microtime(true);

        $node = KbNode::query()
            ->withoutGlobalScopes() // SUPERADMIN: scope manual abaixo
            ->where('business_id', $businessId)
            ->where('slug', $nodeSlug)
            ->whereNull('deleted_at')
            ->acessivelPara($user)
            ->with('sourceDoc')
            ->first();

        if (! $node) {
            throw new \InvalidArgumentException(
                "KbNode com slug '{$nodeSlug}' não encontrado em business {$businessId}."
            );
        }

        // Cache key inclui updated_at do node + (se bridge) updated_at do mcp_memory_documents
        $cacheKey = $this->summarizeCacheKey($nodeSlug, $businessId, $node);
        if ($cached = Cache::get($cacheKey)) {
            if ($cached instanceof SummaryResult) {
                return new SummaryResult(
                    tldr: $cached->tldr,
                    bulletPoints: $cached->bulletPoints,
                    audienceHint: $cached->audienceHint,
                    sourceNodeId: $cached->sourceNodeId,
                    sourceSlug: $cached->sourceSlug,
                    sourceType: $cached->sourceType,
                    latencyMs: $this->latencyMs($startedAt),
                    tokensIn: 0,
                    tokensOut: 0,
                    costEstimatedBrl: 0.0,
                    cacheHit: true,
                );
            }
        }

        $body = $node->renderContent();
        $body = $this->redactPii($body);
        $body = mb_substr($body, 0, 12000); // ~3k tokens — cap pra controlar custo

        // Prompt single-shot. Reusa pattern do KbAnswerAgent simplificado.
        $prompt = $this->buildSummarizePrompt($node, $body);

        try {
            // Usa KbAnswerAgent com instruções override — single-shot
            $agent = new KbAnswerAgent(
                pergunta: "Resuma este documento em TL;DR + 3-5 bullets.",
                fontes: $prompt,
                maxCitacoes: 0,
            );

            $response = $agent->prompt($agent->montarPrompt());
            $rawText  = (string) $response;

            $tokensIn  = (int) ($response->usage->promptTokens ?? 0);
            $tokensOut = (int) ($response->usage->completionTokens ?? 0);
        } catch (\Throwable $e) {
            Log::channel('copiloto-ai')->error('KbRagService::summarize LLM falhou', [
                'node_slug'   => $nodeSlug,
                'business_id' => $businessId,
                'error'       => $e->getMessage(),
            ]);
            // Degradação: retorna excerpt do próprio node + sem bullets.
            // Quando o node TEM excerpt, este fallback é um texto plausível e nada
            // no payload dizia que a IA não rodou — por isso o sinal explícito.
            // Não é cacheado (o Cache::put só roda no caminho de sucesso, abaixo).
            return new SummaryResult(
                tldr: (string) ($node->excerpt ?? 'Resumo indisponível no momento.'),
                bulletPoints: [],
                audienceHint: null,
                sourceNodeId: (int) $node->id,
                sourceSlug: $node->slug,
                sourceType: $node->type,
                latencyMs: $this->latencyMs($startedAt),
                tokensIn: 0,
                tokensOut: 0,
                costEstimatedBrl: 0.0,
                degradations: [self::DEGRADED_LLM_FAILED],
            );
        }

        $parsed = $this->parseSummarizeResponse($rawText);
        $cost = $this->estimateCostBrl($tokensIn, $tokensOut);

        $result = new SummaryResult(
            tldr: $parsed['tldr'],
            bulletPoints: $parsed['bullets'],
            audienceHint: $parsed['audience'],
            sourceNodeId: (int) $node->id,
            sourceSlug: $node->slug,
            sourceType: $node->type,
            latencyMs: $this->latencyMs($startedAt),
            tokensIn: $tokensIn,
            tokensOut: $tokensOut,
            costEstimatedBrl: $cost,
        );

        Cache::put($cacheKey, $result, self::CACHE_SUMMARIZE_TTL_S);

        Log::channel('copiloto-ai')->info('KbRagService::summarize', [
            'node_slug'   => $nodeSlug,
            'business_id' => $businessId,
            'tokens_in'   => $tokensIn,
            'tokens_out'  => $tokensOut,
            'cost_brl'    => $cost,
            'latency_ms'  => $result->latencyMs,
        ]);

        return $result;
    }

    // ==================================================================
    // 3. SUGGEST META — auto-tag a partir de body_blocks rascunho
    // ==================================================================

    /**
     * @param  array<int,array<string,mixed>>  $bodyBlocks
     */
    public function suggestMeta(array $bodyBlocks, int $businessId): MetaSuggestion
    {
        $this->assertBusinessId($businessId);
        $startedAt = microtime(true);

        // Artigo próprio: o corpo são os blocos.
        $bodyText = $this->serializeBlocksInline($bodyBlocks);
        $bodyText = $this->redactPii($bodyText);
        $bodyText = mb_substr($bodyText, 0, 8000);

        if (trim($bodyText) === '') {
            return new MetaSuggestion(
                title: '',
                excerpt: '',
                tags: [],
                categorySlug: null,
                nivel: null,
                latencyMs: $this->latencyMs($startedAt),
                tokensIn: 0,
                tokensOut: 0,
                costEstimatedBrl: 0.0,
            );
        }

        $prompt = $this->buildSuggestMetaPrompt($bodyText);

        try {
            $agent = new KbAnswerAgent(
                pergunta: 'Sugira meta (title, excerpt, tags, category, nivel) deste rascunho.',
                fontes: $prompt,
                maxCitacoes: 0,
            );

            $response = $agent->prompt($agent->montarPrompt());
            $rawText  = (string) $response;

            $tokensIn  = (int) ($response->usage->promptTokens ?? 0);
            $tokensOut = (int) ($response->usage->completionTokens ?? 0);
        } catch (\Throwable $e) {
            Log::channel('copiloto-ai')->error('KbRagService::suggestMeta LLM falhou', [
                'business_id' => $businessId,
                'error'       => $e->getMessage(),
            ]);

            // Sem o sinal, este retorno é idêntico ao do rascunho vazio logo acima —
            // "a IA caiu" vira "a IA não tinha o que sugerir".
            return new MetaSuggestion(
                title: '',
                excerpt: mb_substr($bodyText, 0, 280),
                tags: [],
                categorySlug: null,
                nivel: null,
                latencyMs: $this->latencyMs($startedAt),
                tokensIn: 0,
                tokensOut: 0,
                costEstimatedBrl: 0.0,
                degradations: [self::DEGRADED_LLM_FAILED],
            );
        }

        $parsed = $this->parseSuggestMetaResponse($rawText, $bodyText);
        $cost = $this->estimateCostBrl($tokensIn, $tokensOut);

        Log::channel('copiloto-ai')->info('KbRagService::suggestMeta', [
            'business_id' => $businessId,
            'tokens_in'   => $tokensIn,
            'tokens_out'  => $tokensOut,
            'cost_brl'    => $cost,
            'latency_ms'  => $this->latencyMs($startedAt),
        ]);

        return new MetaSuggestion(
            title: $parsed['title'],
            excerpt: $parsed['excerpt'],
            tags: $parsed['tags'],
            categorySlug: $parsed['category_slug'],
            nivel: $parsed['nivel'],
            latencyMs: $this->latencyMs($startedAt),
            tokensIn: $tokensIn,
            tokensOut: $tokensOut,
            costEstimatedBrl: $cost,
        );
    }

    // ==================================================================
    // Internals — retrieval, prompt, parse, cache, custo
    // ==================================================================

    /**
     * Versão do corpus da empresa — entra na chave de cache do ask().
     *
     * sha1 dos maiores `updated_at` de kb_nodes e de mcp_memory_documents (2 agregadas SQL).
     *
     * @param  array<int,string>  $degradacoes  saída: ganha DEGRADED_CORPUS_HASH_FAILED se cair no fallback
     */
    public function corpusVersionHash(int $businessId, array &$degradacoes = []): string
    {
        $this->assertBusinessId($businessId);

        return OtelHelper::span('kb.corpus.version_hash', [
            'module'      => 'KB',
            'business_id' => $businessId,
        ], function () use ($businessId, &$degradacoes) {
            try {
                $maxKbNodes = KbNode::query()
                    ->withoutGlobalScopes() // SUPERADMIN: service sem sessão — business_id explícito abaixo
                    ->where('business_id', $businessId)
                    ->max('updated_at');

                $maxMcpDocs = McpMemoryDocument::query()
                    ->where(function (Builder $q) use ($businessId) {
                        $q->where('business_id', $businessId)
                          ->orWhereNull('business_id'); // docs globais também entram na busca
                    })
                    ->max('updated_at');

                return sha1(sprintf('biz:%d|kb:%s|mcp:%s', $businessId, $maxKbNodes ?? '0', $maxMcpDocs ?? '0'));
            } catch (\Throwable $e) {
                Log::channel('copiloto-ai')->warning('KbRagService::corpusVersionHash falhou', [
                    'business_id' => $businessId,
                    'error'       => $e->getMessage(),
                ]);
                // Hash sintético: o cache dá miss sempre, sem quebrar o ask(). Por isso sinaliza.
                $degradacoes[] = self::DEGRADED_CORPUS_HASH_FAILED;

                return sha1('biz:' . $businessId . '|fallback:' . microtime(true));
            }
        });
    }

    /**
     * Busca da Jana → fontes que o usuário pode ler, na ordem da busca.
     *
     * A busca devolve documentos; a fonte do KB é o NÓ da empresa que aponta para o documento.
     * Documento sem nó nesta empresa fica fora, e o nó passa pela mesma trava da leitura
     * ({@see KbNode::scopeAcessivelPara}, UC-KB-02).
     *
     * @param  array<int,string>  $degradacoes  saída: ganha DEGRADED_RETRIEVAL_* se a busca falhar
     * @return Collection<int,array{kb_node_id:int,slug:string,type:string,title:string,snippet:string}>
     */
    protected function buscarFontes(string $query, int $businessId, ?\App\User $user, array &$degradacoes = []): Collection
    {
        $busca = app(KbAnswerService::class);

        try {
            $status = null;
            $docs = $busca->retrieve(
                user: $user,
                pergunta: $query,
                topK: self::RETRIEVE_TOP_K,
                status: $status,
                businessId: $businessId,
            );
        } catch (\Throwable $e) {
            Log::channel('copiloto-ai')->warning('KbRagService: busca falhou (degradação)', [
                'business_id' => $businessId,
                'error'       => $e->getMessage(),
            ]);
            $degradacoes[] = self::DEGRADED_RETRIEVAL_FAILED;

            return collect();
        }

        if (KbAnswerService::degradado($status)) {
            $degradacoes[] = self::DEGRADED_RETRIEVAL_FALLBACK;
        }

        $nos = KbNode::query()
            ->withoutGlobalScopes() // SUPERADMIN: service sem sessão — business_id explícito abaixo
            ->where('business_id', $businessId)
            ->whereNull('deleted_at')
            ->whereIn('source_doc_id', $docs->pluck('id'))
            ->acessivelPara($user)
            ->get(['id', 'source_doc_id', 'slug', 'type', 'title'])
            ->keyBy('source_doc_id');

        $fontes = [];
        foreach ($docs as $doc) {
            $no = $nos->get($doc->id);
            if ($no === null) {
                continue;
            }

            $fontes[] = [
                'kb_node_id' => (int) $no->id,
                'slug'       => (string) $no->slug,
                'type'       => (string) $no->type,
                'title'      => (string) $no->title,
                'snippet'    => $busca->extrairJanela((string) $doc->content_md, $query, KbAnswerService::EXCERPT_CHARS),
            ];
        }

        return collect($fontes);
    }

    /**
     * Renderiza bloco "FONTES" do prompt com numeração [1][2][3].
     *
     * @param  Collection<int,array{kb_node_id:int,slug:string,type:string,title:string,snippet:string}>  $topN
     */
    protected function renderFontesBlock(Collection $topN): string
    {
        $linhas = [];
        $i = 1;
        foreach ($topN as $hit) {
            $title = $hit['title'];
            $type  = $hit['type'];
            $slug  = $hit['slug'];
            $snippet = trim($hit['snippet']);
            if ($snippet === '') {
                $snippet = '(sem snippet)';
            }

            $linhas[] = "[{$i}] {$type} · {$title} (slug: {$slug})\n    {$snippet}";
            $i++;
        }

        return implode("\n\n", $linhas);
    }

    /**
     * Parse output canônico do KbAnswerAgent:
     *   Resposta: <texto>
     *   Citações:
     *   - [slug](path) — quote
     *   Confiança: alta|média|baixa
     *
     * Fail-open: se shape inválido, retorna texto cru como answer + confiança baixa.
     *
     * @return array{answer:string, confidence:string}
     */
    protected function parseAgentResponse(string $raw): array
    {
        $raw = trim($raw);

        // Confidence
        $confidence = 'media';
        if (preg_match('/Confian[çc]a:\s*(alta|m[eé]dia|baixa)/iu', $raw, $m)) {
            $c = mb_strtolower($m[1]);
            $confidence = match (true) {
                str_starts_with($c, 'alta')  => 'alta',
                str_starts_with($c, 'baix')  => 'baixa',
                default                       => 'media',
            };
        }

        // Answer (tudo até "Citações:" ou "Confiança:" exclusivo)
        $answer = $raw;
        if (preg_match('/Resposta:\s*(.+?)(?:\n\s*Cita[çc][õo]es:|\n\s*Confian[çc]a:|$)/su', $raw, $m)) {
            $answer = trim($m[1]);
        }

        return [
            'answer'     => $answer !== '' ? $answer : $raw,
            'confidence' => $confidence,
        ];
    }

    protected function buildSummarizePrompt(KbNode $node, string $body): string
    {
        return "DOCUMENTO PRA RESUMIR:\n\nTipo: {$node->type}\nTítulo: {$node->title}\nSlug: {$node->slug}\n\n---\n\n{$body}\n\n---\n\nResponda APENAS no formato:\n\nResposta: TL;DR em 1-2 frases · BULLETS: ponto 1 | ponto 2 | ponto 3 (3-5 bullets separados por ' | ') · AUDIENCE: Wagner governança | Larissa operacional | qualquer\nConfiança: alta|media|baixa";
    }

    /**
     * @return array{tldr:string, bullets:array<int,string>, audience:?string}
     */
    protected function parseSummarizeResponse(string $raw): array
    {
        $raw = trim($raw);

        $tldr = '';
        $bullets = [];
        $audience = null;

        // Resposta: TL;DR ... BULLETS: ... AUDIENCE: ...
        if (preg_match('/Resposta:\s*(.*?)(?:\n\s*Confian[çc]a:|$)/su', $raw, $m)) {
            $payload = trim($m[1]);

            // TL;DR vai do início até "BULLETS:" (ou todo o texto se não houver)
            if (preg_match('/^(.*?)(?:·\s*BULLETS:|BULLETS:)/su', $payload, $tm)) {
                $tldr = trim(rtrim($tm[1], '·'));
            } else {
                $tldr = $payload;
            }

            // BULLETS: a | b | c
            if (preg_match('/BULLETS:\s*(.*?)(?:·\s*AUDIENCE:|AUDIENCE:|$)/su', $payload, $bm)) {
                $bulletsRaw = trim(rtrim($bm[1], '·'));
                $bullets = array_values(array_filter(array_map('trim', explode('|', $bulletsRaw))));
            }

            // AUDIENCE: Wagner governança
            if (preg_match('/AUDIENCE:\s*(.+?)$/sui', $payload, $am)) {
                $audience = trim($am[1]) ?: null;
                if ($audience === 'qualquer' || $audience === '') {
                    $audience = null;
                }
            }
        }

        return [
            'tldr'     => $tldr ?: mb_substr($raw, 0, 280),
            'bullets'  => array_slice($bullets, 0, 6),
            'audience' => $audience,
        ];
    }

    protected function buildSuggestMetaPrompt(string $bodyText): string
    {
        return "RASCUNHO DE ARTIGO PRA AUTO-TAGGING:\n\n---\n{$bodyText}\n---\n\nResponda APENAS no formato:\n\nResposta: TITLE: <título ≤120 chars> · EXCERPT: <excerpt ≤280 chars> · TAGS: tag1, tag2, tag3 (3-8 tags) · CATEGORY: <slug ou 'incerto'> · NIVEL: iniciante|intermediario|avancado|n/a\nConfiança: alta|media|baixa";
    }

    /**
     * @return array{title:string, excerpt:string, tags:array<int,string>, category_slug:?string, nivel:?string}
     */
    protected function parseSuggestMetaResponse(string $raw, string $fallbackBody): array
    {
        $title = '';
        $excerpt = '';
        $tags = [];
        $category = null;
        $nivel = null;

        if (preg_match('/Resposta:\s*(.*?)(?:\n\s*Confian[çc]a:|$)/su', $raw, $m)) {
            $payload = trim($m[1]);

            if (preg_match('/TITLE:\s*(.*?)(?:·\s*EXCERPT:|EXCERPT:)/su', $payload, $tm)) {
                $title = trim(rtrim($tm[1], '·'));
            }
            if (preg_match('/EXCERPT:\s*(.*?)(?:·\s*TAGS:|TAGS:)/su', $payload, $em)) {
                $excerpt = trim(rtrim($em[1], '·'));
            }
            if (preg_match('/TAGS:\s*(.*?)(?:·\s*CATEGORY:|CATEGORY:)/su', $payload, $gm)) {
                $tagsRaw = trim(rtrim($gm[1], '·'));
                $tags = array_values(array_filter(array_map(
                    fn ($t) => mb_strtolower(trim($t)),
                    preg_split('/[,;]/', $tagsRaw) ?: []
                )));
            }
            if (preg_match('/CATEGORY:\s*(.*?)(?:·\s*NIVEL:|NIVEL:)/su', $payload, $cm)) {
                $cv = trim(rtrim($cm[1], '·'));
                $category = ($cv !== '' && mb_strtolower($cv) !== 'incerto') ? Str::slug($cv) : null;
            }
            if (preg_match('/NIVEL:\s*(.+?)$/sui', $payload, $nm)) {
                $nv = mb_strtolower(trim($nm[1]));
                if (in_array($nv, ['iniciante', 'intermediario', 'avancado'], true)) {
                    $nivel = $nv;
                }
            }
        }

        return [
            'title'         => mb_substr($title ?: '', 0, 120),
            'excerpt'       => mb_substr($excerpt ?: mb_substr($fallbackBody, 0, 280), 0, 300),
            'tags'          => array_slice(array_values(array_unique($tags)), 0, 8),
            'category_slug' => $category,
            'nivel'         => $nivel,
        ];
    }

    /**
     * Blocos do artigo em texto plano.
     *
     * @param  array<int,array<string,mixed>>  $blocks
     */
    protected function serializeBlocksInline(array $blocks): string
    {
        $out = [];
        foreach ($blocks as $b) {
            if (! is_array($b)) {
                continue;
            }
            $kind = $b['kind'] ?? 'para';

            switch ($kind) {
                case 'h2':
                case 'h3':
                case 'para':
                case 'callout':
                case 'code':
                    $out[] = (string) ($b['t'] ?? $b['text'] ?? ''); // a tela grava `t`; rascunho antigo grava `text`
                    break;
                case 'list':
                    $items = $b['items'] ?? [];
                    if (is_array($items)) {
                        $out[] = implode(' · ', array_map('strval', $items));
                    }
                    break;
                case 'table':
                    foreach ((array) ($b['rows'] ?? []) as $linha) {
                        $out[] = implode(' | ', array_map('strval', (array) $linha));
                    }
                    break;
                case 'image':
                    $alt = (string) ($b['alt'] ?? '');
                    if ($alt !== '') {
                        $out[] = "[imagem: {$alt}]";
                    }
                    break;
                default:
                    $out[] = (string) ($b['text'] ?? '');
            }
        }

        return trim(implode("\n", array_filter($out)));
    }

    protected function askCacheKey(string $query, int $businessId, string $corpusHash, array $opts): string
    {
        $idem = $opts['idempotency_key'] ?? null;
        if ($idem !== null) {
            return 'kb:ai:ask:idem:' . sha1((string) $idem) . ":biz:{$businessId}";
        }

        return 'kb:ai:ask:' . sha1($query . '|' . $corpusHash) . ":biz:{$businessId}";
    }

    /** O perfil mais o nível de acesso, que pode mudar com a função ligada e as mesmas permissões. */
    protected function perfilNaEmpresa(?\App\User $user, int $businessId): string
    {
        return $this->perfilDeAcesso($user) . (app(AcessoDaKb::class)->soEquipe($user, $businessId) ? ':equipe' : '');
    }

    /**
     * Impressão digital do que o usuário pode ler (para a chave de cache).
     * Dois usuários com o mesmo conjunto de permissões compartilham cache.
     */
    protected function perfilDeAcesso(?\App\User $user): string
    {
        if ($user === null) {
            return 'anon';
        }

        // Mesmo critério de `McpMemoryDocument::scopeAcessiveisPara`: se um divergir do outro,
        // quem vê menos recebe do cache a resposta de quem vê tudo.
        if ($user->hasRole('superadmin')) {
            return 'super';
        }

        $perms = $user->getAllPermissions()->pluck('name')->sort()->values()->all();

        return substr(sha1(implode('|', $perms)), 0, 16);
    }

    protected function summarizeCacheKey(string $slug, int $businessId, KbNode $node): string
    {
        $sourceUpdated = $node->sourceDoc?->updated_at?->timestamp ?? 0;
        $nodeUpdated   = $node->updated_at?->timestamp ?? 0;
        $key = "kb:ai:sum:biz:{$businessId}:{$slug}:" . $nodeUpdated . ':' . $sourceUpdated;

        return $key;
    }

    protected function estimateCostBrl(int $tokensIn, int $tokensOut): float
    {
        $usdToBrl = (float) config('kb.usd_to_brl', self::USD_TO_BRL_FALLBACK);

        $costInUsd  = ($tokensIn  / 1_000_000) * self::PRICE_INPUT_PER_M_USD;
        $costOutUsd = ($tokensOut / 1_000_000) * self::PRICE_OUTPUT_PER_M_USD;

        return round(($costInUsd + $costOutUsd) * $usdToBrl, 6);
    }

    protected function latencyMs(float $startedAt): int
    {
        return (int) round((microtime(true) - $startedAt) * 1000);
    }

    protected function assertBusinessId(int $businessId): void
    {
        if ($businessId <= 0) {
            throw new \InvalidArgumentException(
                'KbRagService exige business_id positivo explícito (Tier 0 — ADR 0093).'
            );
        }
    }

    /**
     * Sanitização PII canônica (LGPD — app/Support/Privacy/PiiRedactor).
     *
     * Cobre CPF, CNPJ, email, CEP, phone BR. Tudo que vai pra LLM externo + cache + log
     * passa aqui (defense in depth — Wagner regra ADR 0094 + COPI-43).
     */
    protected function redactPii(string $text): string
    {
        try {
            /** @var PiiRedactor $redactor */
            $redactor = app(PiiRedactor::class);
            return $redactor->redact($text);
        } catch (\Throwable $e) {
            // Fallback regex inline mínimo se PiiRedactor indisponível
            $text = preg_replace('/\b\d{3}\.?\d{3}\.?\d{3}-?\d{2}\b/', '[CPF_REDACTED]', $text) ?? $text;
            $text = preg_replace('/\b\d{2}\.?\d{3}\.?\d{3}\/?0001-?\d{2}\b/', '[CNPJ_REDACTED]', $text) ?? $text;
            return $text;
        }
    }
}

<?php

declare(strict_types=1);

use Modules\Jana\Services\Kb\KbAnswerService;
use Modules\KB\Services\Dtos\MetaSuggestion;
use Modules\KB\Services\Dtos\RagResult;
use Modules\KB\Services\Dtos\SummaryResult;
use Modules\KB\Services\KbRagService;

/**
 * Degradação VISÍVEL no pipeline de IA do KB (levantamento 2026-07-28).
 *
 * @covers-us US-KB-003
 *   Cobre o contrato "o consumidor consegue distinguir base-sem-conteúdo de
 *   busca-que-não-funcionou". NÃO cobre qualidade de resposta (dono:
 *   KbRagasEvalTest / ADR 0318) nem isolamento multi-tenant (dono:
 *   KbRagServiceMultiTenantTest).
 *
 * O DEFEITO que estes testes travam:
 *   a busca do KB devolvia coleção vazia tanto quando estava fora do ar
 *   quanto quando legitimamente não achava nada. As duas caíam em `RagResult::notFound()` e saíam com HTTP 200
 *   idêntico — do lado de fora, "a base não tem isso" e "a busca não funcionou"
 *   eram a mesma resposta, e o leitor concluía que o conteúdo não existe.
 *
 * A escolha por DISPONIBILIDADE é deliberada e preservada: nada aqui exige 500.
 * O que se exige é que a degradação apareça no payload.
 *
 * Tier 0: tenant fictício 98 (ADR 0358) — NUNCA biz=4.
 *
 * @see Modules/Jana/Services/Kb/KbAnswerService.php
 * @see Modules/KB/Services/KbRagService.php
 * @see memory/requisitos/KB/SCHEMA-DB-V1.md §11
 */

// ─── O coração do achado: mesma resposta, sinais diferentes ──────────────────

it('separa busca-vazia-legitima de retrieval-degradado (o defeito original)', function () {
    $vazioLegitimo = RagResult::notFound(120, 'hash-corpus');
    $degradado     = RagResult::notFound(120, 'hash-corpus', [
        KbRagService::DEGRADED_RETRIEVAL_FAILED,
    ]);

    // Os dois continuam indistinguíveis no que o usuário lê — de propósito:
    // a mensagem e as fontes são decisão de produto, não deste contrato.
    expect($degradado->answer)->toBe($vazioLegitimo->answer);
    expect($degradado->sources)->toBe($vazioLegitimo->sources)->toBe([]);

    // Mas quem consome a API agora consegue separar os dois casos.
    expect($vazioLegitimo->degraded())->toBeFalse();
    expect($degradado->degraded())->toBeTrue();

    expect($vazioLegitimo->toArray()['meta']['degraded'])->toBeFalse();
    expect($degradado->toArray()['meta']['degraded'])->toBeTrue();
    expect($degradado->toArray()['meta']['degradation'])
        ->toContain(KbRagService::DEGRADED_RETRIEVAL_FAILED);
});

it('marca o caso mais enganoso: LLM caiu DEPOIS de achar fontes', function () {
    // Retrieval funcionou (achou fontes), o LLM é que morreu. A resposta devolvida
    // é a mesma de "não encontrei" — sem o sinal, o leitor conclui que o KB não
    // tem o assunto, quando tem e foi encontrado.
    $llmCaiu = RagResult::notFound(300, 'hash', [KbRagService::DEGRADED_LLM_FAILED]);

    expect($llmCaiu->degraded())->toBeTrue();
    expect($llmCaiu->toArray()['meta']['degradation'])
        ->toContain(KbRagService::DEGRADED_LLM_FAILED);
});

// ─── Bite-test na busca do service (não só no DTO) ───────────────────────────

/** Troca a busca da Jana por um dublê e devolve [fontes, degradações] do KbRagService. */
function kbDegradacaoComBusca(Closure $retrieve): array
{
    app()->instance(KbAnswerService::class, new class($retrieve) extends KbAnswerService
    {
        public function __construct(private Closure $fn) {}

        public function retrieve(
            ?\App\User $user,
            string $pergunta,
            string $categoria = 'all',
            string $module = '',
            int $topK = 10,
            ?string &$status = null,
            ?int $businessId = null,
        ): \Illuminate\Support\Collection {
            [$docs, $status] = ($this->fn)();

            return $docs;
        }
    });

    $degradacoes = [];
    $ref = new ReflectionMethod(KbRagService::class, 'buscarFontes');
    $ref->setAccessible(true);
    $args = ['pergunta', 98, null, &$degradacoes];
    $fontes = $ref->invokeArgs(new KbRagService(), $args);

    return [$fontes, $degradacoes];
}

it('busca que lanca erro devolve vazio E marca degradacao', function () {
    [$fontes, $degradacoes] = kbDegradacaoComBusca(fn () => throw new RuntimeException('banco fora'));

    expect($fontes->isEmpty())->toBeTrue()
        ->and($degradacoes)->toBe([KbRagService::DEGRADED_RETRIEVAL_FAILED]);
});

it('indice semantico caido marca fallback, e busca integra nao marca nada', function () {
    kbBootstrapSchema();

    [, $caiu] = kbDegradacaoComBusca(fn () => [collect(), KbAnswerService::RETRIEVAL_FULLTEXT_DEGRADADO]);
    expect($caiu)->toBe([KbRagService::DEGRADED_RETRIEVAL_FALLBACK]);

    foreach ([KbAnswerService::RETRIEVAL_HYBRID, KbAnswerService::RETRIEVAL_FULLTEXT] as $integra) {
        [, $nada] = kbDegradacaoComBusca(fn () => [collect(), $integra]);
        expect($nada)->toBe([]);
    }

    kbTeardownSchema();
});

// ─── summarize e suggestMeta: mesmo padrão, mesmos DTOs ──────────────────────

it('SummaryResult distingue TL;DR real de fallback por LLM caido', function () {
    $real = new SummaryResult(
        tldr: 'Resumo de verdade.',
        bulletPoints: ['a', 'b'],
        audienceHint: null,
        sourceNodeId: 1,
        sourceSlug: 'algum-slug',
        sourceType: 'adr',
        latencyMs: 10,
        tokensIn: 100,
        tokensOut: 50,
        costEstimatedBrl: 0.0,
    );

    // Fallback: quando o node TEM excerpt, este texto é plausível e nada indicava
    // que a IA não rodou.
    $fallback = new SummaryResult(
        tldr: 'Excerpt do proprio node, que parece um resumo.',
        bulletPoints: [],
        audienceHint: null,
        sourceNodeId: 1,
        sourceSlug: 'algum-slug',
        sourceType: 'adr',
        latencyMs: 10,
        tokensIn: 0,
        tokensOut: 0,
        costEstimatedBrl: 0.0,
        degradations: [KbRagService::DEGRADED_LLM_FAILED],
    );

    expect($real->degraded())->toBeFalse();
    expect($fallback->degraded())->toBeTrue();
    expect($fallback->toArray()['meta']['degraded'])->toBeTrue();
});

it('MetaSuggestion distingue rascunho pobre de IA caida', function () {
    // Rascunho sem conteúdo: sugestão vazia, mas o pipeline funcionou.
    $rascunhoPobre = new MetaSuggestion('', '', [], null, null, 5, 0, 0, 0.0);

    // IA caiu: sugestão igualmente vazia — antes, indistinguível do caso acima.
    $iaCaiu = new MetaSuggestion('', 'trecho cru', [], null, null, 5, 0, 0, 0.0, [
        KbRagService::DEGRADED_LLM_FAILED,
    ]);

    expect($rascunhoPobre->degraded())->toBeFalse();
    expect($iaCaiu->degraded())->toBeTrue();
    expect($iaCaiu->toArray()['meta']['degradation'])
        ->toContain(KbRagService::DEGRADED_LLM_FAILED);
});

// ─── Back-compat: o contrato antigo do payload não muda ──────────────────────

it('toArray dos 3 DTOs preserva todas as chaves anteriores (aditivo)', function () {
    $rag = RagResult::notFound(1, 'h')->toArray();
    expect(array_keys($rag))->toBe(['answer', 'sources', 'meta']);
    foreach (['latency_ms', 'tokens_in', 'tokens_out', 'cost_estimated_brl',
              'confidence', 'corpus_version_hash', 'cache_hit'] as $chave) {
        expect($rag['meta'])->toHaveKey($chave);
    }

    $sum = (new SummaryResult('t', [], null, 1, 's', 'adr', 1, 0, 0, 0.0))->toArray();
    expect(array_keys($sum))->toBe(['tldr', 'bullet_points', 'audience_hint', 'source', 'meta']);
    foreach (['latency_ms', 'tokens_in', 'tokens_out', 'cost_estimated_brl', 'cache_hit'] as $chave) {
        expect($sum['meta'])->toHaveKey($chave);
    }

    $meta = (new MetaSuggestion('t', 'e', [], null, null, 1, 0, 0, 0.0))->toArray();
    expect(array_keys($meta))->toBe(['title', 'excerpt', 'tags', 'category_slug', 'nivel', 'meta']);
    foreach (['latency_ms', 'tokens_in', 'tokens_out', 'cost_estimated_brl'] as $chave) {
        expect($meta['meta'])->toHaveKey($chave);
    }
});

it('degradations default vazio mantem construtores existentes validos', function () {
    // Todos os call-sites anteriores omitiam o parâmetro novo — não podem quebrar.
    $r = new RagResult('a', [], 1, 0, 0, 0.0);

    expect($r->degradations)->toBe([]);
    expect($r->degraded())->toBeFalse();
});

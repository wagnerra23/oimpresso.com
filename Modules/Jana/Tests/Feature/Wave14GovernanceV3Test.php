<?php

declare(strict_types=1);

use Modules\Jana\Http\Requests\StoreMetaRequest;
use Modules\Jana\Http\Requests\UpdateMetaRequest;

uses(Tests\TestCase::class);

/**
 * Wave 14 — Governance v3 (Jana 66 → 72+).
 *
 * Cobre as adições da Wave 14 sem dependência de Schema/DB:
 *  D8.c FormRequests:
 *   001. StoreMetaRequest aceita payload válido (rules + whitelist)
 *   002. StoreMetaRequest rejeita slug com caracteres inválidos (anti-injection)
 *   003. StoreMetaRequest rejeita unidade fora da whitelist (fail-secure)
 *   004. StoreMetaRequest exige todos os campos required
 *   005. UpdateMetaRequest aceita partial update (sometimes)
 *   006. UpdateMetaRequest valida enum quando campo presente
 *
 *  D9.a OtelHelper:
 *   007. AlertaService importa OtelHelper (instrumentado)
 *   008. GovernancaService importa OtelHelper (instrumentado)
 *
 *  D6.a Inertia::defer:
 *   009. (removido 2026-08-06 — PainelController deletado; ver nota no corpo)
 *   010. IndexController: `metas` eager (hotfix 2026-05-25) e defer só no payload seguro
 *
 *  D8.a throttle:
 *   011. routes.php Jana group declara throttle:120,1
 *   012. rotas de mensagem declaram throttle:60,1 (custo LLM) — lido do registry de rotas
 *
 * Multi-tenant Tier 0 (ADR 0093) — FormRequests não tocam DB; validação pura.
 * OTel zero-cost quando disabled (default test env) — não dispara sampler.
 */

// ---------- D8.c FormRequest tests ----------

it('001. StoreMetaRequest aceita payload válido', function () {
    $request = StoreMetaRequest::create('/ia/metas', 'POST', [
        'slug' => 'receita-mensal',
        'nome' => 'Receita Mensal',
        'unidade' => 'R$',
        'tipo_agregacao' => 'soma',
    ]);

    $validator = validator($request->all(), (new StoreMetaRequest())->rules());

    expect($validator->passes())->toBeTrue();
});

it('002. StoreMetaRequest rejeita slug com caracteres inválidos', function () {
    $validator = validator([
        'slug' => 'receita; DROP TABLE',
        'nome' => 'Teste',
        'unidade' => 'R$',
        'tipo_agregacao' => 'soma',
    ], (new StoreMetaRequest())->rules());

    expect($validator->fails())->toBeTrue();
    expect($validator->errors()->has('slug'))->toBeTrue();
});

it('003. StoreMetaRequest rejeita unidade fora da whitelist', function () {
    $validator = validator([
        'slug' => 'meta-x',
        'nome' => 'Teste',
        'unidade' => 'BTC',
        'tipo_agregacao' => 'soma',
    ], (new StoreMetaRequest())->rules());

    expect($validator->fails())->toBeTrue();
    expect($validator->errors()->has('unidade'))->toBeTrue();
});

it('004. StoreMetaRequest exige todos os campos required', function () {
    $validator = validator([], (new StoreMetaRequest())->rules());

    expect($validator->fails())->toBeTrue();
    expect($validator->errors()->has('slug'))->toBeTrue();
    expect($validator->errors()->has('nome'))->toBeTrue();
    expect($validator->errors()->has('unidade'))->toBeTrue();
    expect($validator->errors()->has('tipo_agregacao'))->toBeTrue();
});

it('005. UpdateMetaRequest aceita partial update (sometimes)', function () {
    $validator = validator(['nome' => 'Novo Nome'], (new UpdateMetaRequest())->rules());

    expect($validator->passes())->toBeTrue();
});

it('006. UpdateMetaRequest valida enum quando campo presente', function () {
    $validator = validator(['tipo_agregacao' => 'inventado'], (new UpdateMetaRequest())->rules());

    expect($validator->fails())->toBeTrue();
    expect($validator->errors()->has('tipo_agregacao'))->toBeTrue();
});

// ---------- D9.a OtelHelper instrumentation tests ----------

it('007. AlertaService importa OtelHelper (instrumentado D9.a)', function () {
    $source = file_get_contents(base_path('Modules/Jana/Services/AlertaService.php'));

    expect($source)->toContain('use App\Util\OtelHelper;');
    expect($source)->toContain('OtelHelper::spanBiz(');
    expect($source)->toContain("'jana.alerta.avaliar'");
});

it('008. GovernancaService importa OtelHelper (instrumentado D9.a)', function () {
    $source = file_get_contents(base_path('Modules/Jana/Services/GovernancaService.php'));

    expect($source)->toContain('use App\Util\OtelHelper;');
    expect($source)->toContain('OtelHelper::span(');
    expect($source)->toContain("'jana.governanca.painel'");
});

// ---------- D6.a Inertia::defer tests ----------

// 009. REMOVIDO 2026-08-06 [W] — o PainelController foi apagado na onda 1 da
// fusão das telas da Jana, e este caso lia o arquivo por `file_get_contents`,
// logo passaria a estourar. Registro do que ele afirmava, porque é instrutivo:
// ele exigia `'painel' => Inertia::defer(` num controller que trazia, desde
// 2026-05-25, o comentário "HOTFIX: removido Inertia::defer" e o código
// `'painel' => $this->buildMockPayload()`. O caso afirmava o OPOSTO do código e
// mesmo assim nunca ficou vermelho — este arquivo não está na lista da lane
// `jana-pest.yml`, que executa arquivo-a-arquivo em vez de testsuite.

// 010. REMOVIDO 2026-12-31: defendia `metas` sem defer no Painel, que saiu. Na tela única `metas` vem depois
// (Inertia::defer) e a peça que as mostra espera o dado (`PainelAoLado`, `if (!metas) return <Carregando />`).

// ---------- D8.a throttle tests ----------

it('011. routes.php Jana group declara throttle:120,1', function () {
    $source = file_get_contents(base_path('Modules/Jana/Http/routes.php'));

    expect($source)->toContain("'throttle:120,1'");
});

it('012. rotas de mensagem (chamam LLM) declaram throttle:60,1', function () {
    // Throttle agressivo nas rotas que chamam LLM (custo + latência).
    // Oráculo = registry vivo de rotas, não grep do routes.php: o grep quebrou em
    // 2026-09-23 só porque a rota ganhou `can:jana.chat` no MESMO ->middleware([...]),
    // com o throttle intacto — mudança de formato, não de comportamento.
    foreach (['jana.conversas.mensagens.store', 'jana.conversas.mensagens.stream'] as $nome) {
        $rota = \Illuminate\Support\Facades\Route::getRoutes()->getByName($nome);
        expect($rota)->not->toBeNull("rota {$nome} sumiu");
        expect($rota->gatherMiddleware())->toContain('throttle:60,1');
    }
});

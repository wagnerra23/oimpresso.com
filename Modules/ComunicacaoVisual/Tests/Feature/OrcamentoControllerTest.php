<?php

declare(strict_types=1);

use App\Business;
use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\ComunicacaoVisual\Entities\Orcamento;
use Modules\ComunicacaoVisual\Entities\OrcamentoItem;
use Tests\Support\WithSeededTenant;

uses(Tests\TestCase::class, DatabaseTransactions::class, WithSeededTenant::class);

beforeEach(function () {
    // CI SQLite :memory: sem migrate — controller persiste em comvis_orcamentos
    // + comvis_orcamento_itens; tests precisam schema MySQL UPos completo.
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('comvis_orcamentos')) {
        $this->markTestSkipped('Requer MySQL com as tabelas comvis_* migradas.');
    }
    try {
        $this->biz = $this->seededTenant();
        $this->outra = $this->seededSupportClientTenant();
    } catch (\Throwable $e) {
        $this->markTestSkipped('Schema UltimatePOS ausente: '.$e->getMessage());
    }
});

/**
 * Testes de integração do OrcamentoController — endpoints API JSON.
 *
 * US-COMVIS-001: cálculo m² authoritative + persistência.
 *
 * Endpoints cobertos:
 *   POST /comunicacao-visual/api/calcular       → preview sem persistência
 *   POST /comunicacao-visual/api/orcamentos     → persiste + 201
 *   GET  /comunicacao-visual/api/orcamentos/{id} → retorna com itens
 *
 * Tenant 98 contra 99, as duas fictícias (ADR 0358). O usuário é criado com exatamente as
 * permissões de orçamento: o seed do CI não dá papel nenhum ao usuário da empresa, e um 403
 * aqui é falha, não ambiente — até 2026-11-11 ele virava teste pulado.
 *
 * Contrato de tela que este arquivo defende (trio · ADR 0264 G-2):
 *   UC-CV-02 — medida inválida vira 422 em PT-BR                       (CU-CV-02 item 5)
 *   UC-CV-05 — orçamento de outro business responde 404, não 403       (CU-CV-04 item 3) [T0]
 *   UC-CV-11 — salvar grava os valores do servidor, atomicamente       (CU-CV-05)
 *
 * ⚠️ Pula em SQLite (beforeEach): roda na lane MySQL `verticais-pest.yml`.
 *
 * @covers-us US-COMVIS-001
 * @covers-us US-COMVIS-088
 *
 * @see Modules\ComunicacaoVisual\Http\Controllers\OrcamentoController
 * @see memory/requisitos/ComunicacaoVisual/SDD-tela-orcamento-m2-v1.0.md §6 CU-CV-02/CU-CV-04/CU-CV-05
 * @see resources/js/Pages/ComunicacaoVisual/Index.casos.md
 * @see memory/decisions/0358-doutrina-de-teste-tenant-98-supersede-0101.md
 * @see memory/decisions/0093-multi-tenant-isolation-tier-0.md
 */

// ------------------------------------------------------------------
// Helper: usuário da empresa com as permissões de orçamento, logado nela
// ------------------------------------------------------------------

function bootstrapComvisUser($test, ?Business $business = null): User
{
    $business ??= $test->biz;
    $user = $test->usuarioComPermissoes(['comvis.orcamento.view', 'comvis.orcamento.create'], $business);

    session([
        'user.business_id'         => $business->id,
        'user.id'                  => $user->id,
        'business.id'              => $business->id,
        'business.name'            => $business->name,
        'business.currency_symbol' => 'R$',
    ]);

    return $user;
}

function payloadCalculo(): array
{
    return [
        'data_emissao'    => '2026-05-10',
        'data_validade'   => '2026-05-25',
        'contato_id'      => null,
        'vendedor_id'     => null,
        'desconto'        => 0.00,
        'extras'          => 50.00,
        'custo_instalacao' => 200.00,
        'custo_entrega'   => 80.00,
        'observacoes'     => 'banner externo teste',
        'itens'           => [
            [
                'descricao'        => 'Banner 3x1.5 lona front',
                'largura_m'        => 3.000,
                'altura_m'         => 1.500,
                'quantidade'       => 1,
                'preco_unitario_m2' => 60.00,
            ],
        ],
    ];
}

/** Orçamento gravado direto na empresa dada. `numero` cabe nos 20 caracteres da coluna. */
function orcamentoDeTeste(int $businessId, float $total = 100.00): Orcamento
{
    // SUPERADMIN: fixture criada para uma empresa escolhida pelo teste, sem depender da sessão.
    return Orcamento::withoutGlobalScopes()->create([
        'business_id'      => $businessId,
        'numero'           => 'ORC-T-' . uniqid(),
        'data_emissao'     => '2026-05-10',
        'status'           => 'rascunho',
        'subtotal'         => $total,
        'desconto'         => 0.00,
        'extras'           => 0.00,
        'custo_instalacao' => 0.00,
        'custo_entrega'    => 0.00,
        'total'            => $total,
    ]);
}

// ------------------------------------------------------------------
// POST /calcular — preview authoritative sem persistência
// ------------------------------------------------------------------

it('POST /calcular retorna 200 com JSON shape calculado', function () {
    $user = bootstrapComvisUser($this);

    $response = $this->actingAs($user)
        ->postJson('/comunicacao-visual/api/calcular', payloadCalculo());

    $response->assertStatus(200);
    $response->assertJsonStructure([
        'data_emissao',
        'subtotal',
        'desconto',
        'extras',
        'custo_instalacao',
        'custo_entrega',
        'total',
        'itens' => [
            '*' => [
                'descricao',
                'area_m2',
                'preco_unitario_m2',
                'subtotal',
            ],
        ],
    ]);

    // Valores calculados corretos. O JSON tem um tipo numérico só: sem JSON_PRESERVE_ZERO_FRACTION,
    // 270.0 sai como 270 e volta int. O contrato é o VALOR, então compara em float.
    $json = $response->json();
    expect((float) $json['itens'][0]['area_m2'])->toBe(4.5);    // 3 × 1.5 × 1
    expect((float) $json['itens'][0]['subtotal'])->toBe(270.0); // 4.5 × 60
    expect((float) $json['subtotal'])->toBe(270.0);
    // total = 270 - 0 + 50 + 200 + 80 = 600
    expect((float) $json['total'])->toBe(600.0);

    // NÃO deve ter persitido nada no banco
    expect(Orcamento::withoutGlobalScopes()->where('observacoes', 'banner externo teste')->count())->toBe(0);
});

// ------------------------------------------------------------------
// POST /orcamentos — persiste + retorna 201
// ------------------------------------------------------------------

it('UC-CV-11 · POST /orcamentos persiste no DB e retorna 201 com Orcamento + itens', function () {
    $user = bootstrapComvisUser($this);

    $payload              = payloadCalculo();
    $payload['observacoes'] = 'teste-store-' . uniqid();

    $response = $this->actingAs($user)
        ->postJson('/comunicacao-visual/api/orcamentos', $payload);

    $response->assertStatus(201);
    $json = $response->json();

    // Estrutura da resposta
    expect($json)->toHaveKey('id');
    expect($json)->toHaveKey('numero');
    expect($json)->toHaveKey('status');
    expect($json)->toHaveKey('itens');
    expect($json['status'])->toBe('rascunho');
    expect($json['numero'])->toMatch('/^ORC-\d{4}-\d{5}$/');

    // Persitiu no DB, na empresa do usuário
    $orcDb = Orcamento::withoutGlobalScopes()->find($json['id']);
    expect($orcDb)->not->toBeNull();
    expect((int) $orcDb->business_id)->toBe($this->biz->id);
    expect($orcDb->total)->toEqual(600.00);

    // Item persitiu também
    $itensDb = OrcamentoItem::withoutGlobalScopes()->where('orcamento_id', $json['id'])->get();
    expect($itensDb)->toHaveCount(1);
    expect((float) $itensDb->first()->area_m2)->toEqual(4.500);
});

// ------------------------------------------------------------------
// GET /orcamentos/{id} — retorna orçamento com itens
// ------------------------------------------------------------------

it('GET /orcamentos/{id} retorna Orcamento com itens', function () {
    $user = bootstrapComvisUser($this);
    $orc  = orcamentoDeTeste($this->biz->id, 270.00);

    // SUPERADMIN: fixture criada para uma empresa escolhida pelo teste, sem depender da sessão.
    OrcamentoItem::withoutGlobalScopes()->create([
        'orcamento_id'     => $orc->id,
        'business_id'      => $this->biz->id,
        'descricao'        => 'Banner 3x1.5',
        'largura_m'        => 3.000,
        'altura_m'         => 1.500,
        'quantidade'       => 1,
        'area_m2'          => 4.500,
        'preco_unitario_m2' => 60.00,
        'subtotal'         => 270.00,
        'ordem'            => 1,
    ]);

    $response = $this->actingAs($user)
        ->getJson("/comunicacao-visual/api/orcamentos/{$orc->id}");

    $response->assertStatus(200);
    $json = $response->json();
    expect($json['id'])->toBe($orc->id);
    expect($json['itens'])->toHaveCount(1);
    expect($json['itens'][0]['descricao'])->toBe('Banner 3x1.5');
});

// ------------------------------------------------------------------
// Multi-tenant Tier 0: a outra empresa NÃO vê o orçamento
// ADR 0093 — IRREVOGÁVEL
// ------------------------------------------------------------------

it('UC-CV-05 · Multi-tenant Tier 0: GET /orcamentos/{id} retorna 404 para session biz diferente', function () {
    $orc = orcamentoDeTeste($this->biz->id);

    // Controle positivo: a própria empresa enxerga o orçamento — o 404 abaixo não é rota quebrada.
    $dono = bootstrapComvisUser($this);
    $this->actingAs($dono)->getJson("/comunicacao-visual/api/orcamentos/{$orc->id}")->assertStatus(200);

    // Usuário da outra empresa, com as mesmas permissões, na sessão dela.
    $alheio = bootstrapComvisUser($this, $this->outra);

    // findOrFail com o escopo da empresa 99 deve dar 404 (não 403, que confirmaria a existência)
    $this->actingAs($alheio)
        ->getJson("/comunicacao-visual/api/orcamentos/{$orc->id}")
        ->assertStatus(404);
});

// ------------------------------------------------------------------
// UC-CV-01 / UC-CV-02 pela rota — o que a tela de fato chama (CU-CV-02)
// ------------------------------------------------------------------

it('UC-CV-01 · POST /calcular descarta área, subtotal e total enviados pelo cliente e devolve os do servidor', function () {
    $user = bootstrapComvisUser($this);

    $payload = payloadCalculo();
    // Valores "da tela" adulterados: o servidor não pode aceitar nenhum deles.
    $payload['subtotal'] = 1.00;
    $payload['total'] = 1.00;
    $payload['itens'][0]['area_m2'] = 999.0;
    $payload['itens'][0]['subtotal'] = 1.00;

    $json = $this->actingAs($user)
        ->postJson('/comunicacao-visual/api/calcular', $payload)
        ->assertStatus(200)
        ->json();

    // 3 × 1,5 × 1 = 4,5 m² · × 60 = 270 · 270 + 50 + 200 + 80 = 600
    expect((float) $json['itens'][0]['area_m2'])->toBe(4.5);
    expect((float) $json['itens'][0]['subtotal'])->toBe(270.0);
    expect((float) $json['subtotal'])->toBe(270.0);
    expect((float) $json['total'])->toBe(600.0);
});

it('UC-CV-02 · POST /calcular com medida inválida responde 422 com a mensagem em PT-BR, nunca 200 com total', function () {
    $user = bootstrapComvisUser($this);

    $casos = [
        'largura zero'     => [fn (array $p) => array_replace_recursive($p, ['itens' => [['largura_m' => 0]]]), 'itens.0.largura_m', 'A largura do item deve ser maior que zero.'],
        'altura negativa'  => [fn (array $p) => array_replace_recursive($p, ['itens' => [['altura_m' => -1]]]), 'itens.0.altura_m', 'A altura do item deve ser maior que zero.'],
        'quantidade zero'  => [fn (array $p) => array_replace_recursive($p, ['itens' => [['quantidade' => 0]]]), 'itens.0.quantidade', 'A quantidade do item deve ser pelo menos 1.'],
        'sem nenhum item'  => [fn (array $p) => array_merge($p, ['itens' => []]), 'itens', 'O orçamento deve ter pelo menos 1 item.'],
    ];

    foreach ($casos as $nome => [$muta, $campo, $mensagem]) {
        $resposta = $this->actingAs($user)->postJson('/comunicacao-visual/api/calcular', $muta(payloadCalculo()));

        $resposta->assertStatus(422);
        $resposta->assertJsonValidationErrors([$campo => $mensagem]);
        expect($resposta->json('total'))->toBeNull("{$nome}: 422 não pode trazer total");
    }

    // Controle: o mesmo payload sem mutação é 200 — o 422 vem da medida, não de outra camada.
    $this->actingAs($user)->postJson('/comunicacao-visual/api/calcular', payloadCalculo())->assertStatus(200);
});

// ------------------------------------------------------------------
// US-COMVIS-088 — o material do item tem de ser do cadastro da própria empresa (Tier 0 · ADR 0093)
// ------------------------------------------------------------------

/** Material gravado direto na empresa dada: é o teste que escolhe o dono. */
function materialDeTeste(int $businessId, string $nome): int
{
    return (int) DB::table('comvis_materiais')->insertGetId([
        'business_id' => $businessId, 'nome' => $nome, 'categoria' => 'lona', 'unidade' => 'm2',
        'preco_venda_m2' => 55.00, 'ativo' => 1, 'created_at' => now(), 'updated_at' => now(),
    ]);
}

/** O pedido de sempre, com o material no item e o preço digitado pelo vendedor. */
function payloadComMaterial(int $materialId): array
{
    $payload = payloadCalculo();
    $payload['itens'][0]['material_id'] = $materialId;

    return $payload;
}

it('US-COMVIS-088 · [T0] calcular, gravar e salvar por cima recusam material de outra empresa, mesmo com o preço digitado, e nada muda', function () {
    $user = bootstrapComvisUser($this);
    $nosso = materialDeTeste($this->biz->id, 'Lona nossa');
    $dela = materialDeTeste($this->outra->id, 'Lona dela');
    $rota = '/comunicacao-visual/api';

    // Controle positivo: com o material da própria empresa o mesmo pedido entra. O 422 abaixo não é pedido quebrado.
    $this->actingAs($user)->postJson("{$rota}/calcular", payloadComMaterial($nosso))->assertStatus(200);
    $id = $this->actingAs($user)->postJson("{$rota}/orcamentos", payloadComMaterial($nosso))->assertStatus(201)->json('id');
    $item = fn () => OrcamentoItem::withoutGlobalScopes()->where('orcamento_id', $id)->sole()->getAttributes();
    $quantos = fn () => Orcamento::withoutGlobalScopes()->whereIn('business_id', [$this->biz->id, $this->outra->id])->count();
    $gravado = $item();
    $antes = $quantos();
    expect((int) $gravado['material_id'])->toBe($nosso)->and((int) $gravado['business_id'])->toBe($this->biz->id);

    $recusa = ['itens.0.material_id' => 'O material informado não existe nesta empresa.'];
    $this->actingAs($user)->postJson("{$rota}/calcular", payloadComMaterial($dela))->assertStatus(422)->assertJsonValidationErrors($recusa);
    $this->actingAs($user)->postJson("{$rota}/orcamentos", payloadComMaterial($dela))->assertStatus(422)->assertJsonValidationErrors($recusa);
    $this->actingAs($user)->putJson("{$rota}/orcamentos/{$id}", payloadComMaterial($dela))->assertStatus(422)->assertJsonValidationErrors($recusa);

    expect($quantos())->toBe($antes)
        ->and(OrcamentoItem::withoutGlobalScopes()->where('material_id', $dela)->count())->toBe(0)
        ->and($item())->toBe($gravado); // o item que já estava gravado fica igual, campo por campo
});

it('US-COMVIS-088 · orçamento cujo material saiu do cadastro depois continua salvando', function () {
    $user = bootstrapComvisUser($this);
    $nosso = materialDeTeste($this->biz->id, 'Lona que saiu de linha');
    $rota = '/comunicacao-visual/api/orcamentos';
    $id = $this->actingAs($user)->postJson($rota, payloadComMaterial($nosso))->assertStatus(201)->json('id');
    DB::table('comvis_materiais')->where('id', $nosso)->update(['ativo' => 0, 'deleted_at' => now()]);

    $this->actingAs($user)->putJson("{$rota}/{$id}", payloadComMaterial($nosso))->assertStatus(200);

    $item = OrcamentoItem::withoutGlobalScopes()->where('orcamento_id', $id)->sole();
    expect((int) $item->material_id)->toBe($nosso)->and((int) $item->business_id)->toBe($this->biz->id);
});

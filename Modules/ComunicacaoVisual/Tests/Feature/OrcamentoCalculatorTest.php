<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\ComunicacaoVisual\Services\OrcamentoCalculator;
use Tests\Support\WithSeededTenant;

uses(Tests\TestCase::class, DatabaseTransactions::class, WithSeededTenant::class);

/**
 * Testes do OrcamentoCalculator — cálculo authoritative server-side.
 *
 * US-COMVIS-001: fórmulas canônicas m² (SDD CU-CV-02 itens 1-3):
 *   area_m2  = largura_m × altura_m × quantidade  (3 casas PHP_ROUND_HALF_UP)
 *   subtotal_item = area_m2 × preco_unitario_m2   (2 casas PHP_ROUND_HALF_UP)
 *   total    = subtotal - desconto + extras + acabamentos + custo_instalacao + custo_entrega
 *
 * REGRA MESTRE de valor: cada esperado é conta à mão; o cenário 1 fecha o total por DOIS
 * caminhos (fórmula recomposta à mão + soma dos campos que o Service devolve), CU-CV-02 item 4.
 *
 * Tenant 98 contra 99 (ADR 0358). Nunca biz=4. Os casos sem banco rodam em qualquer lane; os que
 * leem o catálogo pulam em SQLite e rodam na lane MySQL `verticais-pest.yml` (leia assertions,
 * não "0 failed" — LC-13).
 *
 * Contrato de tela que este arquivo defende (trio · ADR 0264 G-2):
 *   UC-CV-01 — o total oficial é o do servidor, não o da tela   (CU-CV-02 itens 1-4)
 *   UC-CV-02 — medida inválida vira 422 em PT-BR                 (CU-CV-02 item 5 — aqui o Service
 *              recusa; o 422 da rota é provado no OrcamentoControllerTest)
 *   UC-CV-03 — o preço/m² tem origem única e explícita           (CU-CV-03 itens 1-3, 5-6)
 *   UC-CV-04 — material de outro business não precifica nada     (CU-CV-03 item 4) [T0]
 *
 * @covers-us US-COMVIS-001
 *
 * @see Modules\ComunicacaoVisual\Services\OrcamentoCalculator
 * @see memory/requisitos/ComunicacaoVisual/SDD-tela-orcamento-m2-v1.0.md §6 CU-CV-02/CU-CV-03
 * @see resources/js/Pages/ComunicacaoVisual/Index.casos.md
 * @see memory/decisions/0358-doutrina-de-teste-tenant-98-supersede-0101.md
 */

// ------------------------------------------------------------------
// Helpers
// ------------------------------------------------------------------

function payloadBase(array $overrides = [], array $itemOverrides = []): array
{
    $item = array_merge([
        'descricao'        => 'Banner 3x1.5 lona front',
        'largura_m'        => 3.000,
        'altura_m'         => 1.500,
        'quantidade'       => 1,
        'preco_unitario_m2' => 60.00,
    ], $itemOverrides);

    return array_merge([
        'data_emissao'    => '2026-05-10',
        'data_validade'   => '2026-05-25',
        'contato_id'      => null,
        'vendedor_id'     => 7,
        'desconto'        => 0.00,
        'extras'          => 50.00,
        'custo_instalacao' => 200.00,
        'custo_entrega'   => 80.00,
        'observacoes'     => 'banner externo',
        'itens'           => [$item],
    ], $overrides);
}

/**
 * Catálogo: tenant 98 (e 99 como adversário), sessão na 98. Pula fora do MySQL.
 *
 * @return array{0:int,1:int} [empresa do teste, empresa adversária]
 */
function calcCatalogoTenants($t): array
{
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('comvis_materiais')) {
        $t->markTestSkipped('Requer MySQL com comvis_materiais migrada (lane verticais-pest).');
    }
    try {
        $biz = (int) $t->seededTenant()->id;
        $outra = (int) $t->seededSupportClientTenant()->id;
    } catch (\Throwable $e) {
        $t->markTestSkipped('Tenant de teste ausente: ' . $e->getMessage());
    }
    session(['user.business_id' => $biz, 'business.id' => $biz]);

    return [$biz, $outra];
}

function calcMaterial(int $biz, float $precoVenda, string $nome = 'ACM 3mm Teste'): int
{
    $agora = Carbon::now();

    return (int) DB::table('comvis_materiais')->insertGetId([
        'business_id'    => $biz,
        'nome'           => $nome . ' ' . uniqid(),
        'categoria'      => 'acm',
        'unidade'        => 'm2',
        'preco_custo_m2' => 40.00,
        'preco_venda_m2' => $precoVenda,
        'ativo'          => 1,
        'created_at'     => $agora,
        'updated_at'     => $agora,
    ]);
}

// ------------------------------------------------------------------
// UC-CV-01 — o total oficial é o do servidor (CU-CV-02)
// ------------------------------------------------------------------

it('UC-CV-01 · Cenário 1 — banner 3x1.5 R$ [redacted Tier 0]/m²: area=4.5, subtotal=270, total=600, fechado por dois caminhos', function () {
    $resultado = (new OrcamentoCalculator())->calcular(payloadBase());

    $item = $resultado['itens'][0];
    expect($item['area_m2'])->toBe(4.500);
    expect($item['preco_unitario_m2'])->toBe(60.00);
    expect($item['subtotal'])->toBe(270.00);

    expect($resultado['subtotal'])->toBe(270.00);
    expect($resultado['desconto'])->toBe(0.00);
    expect($resultado['extras'])->toBe(50.00);
    expect($resultado['custo_instalacao'])->toBe(200.00);
    expect($resultado['custo_entrega'])->toBe(80.00);

    // Caminho 1 (à mão): 3 × 1,5 × 1 = 4,5 m² · 4,5 × 60 = 270 · 270 − 0 + 50 + 200 + 80 = 600
    expect($resultado['total'])->toBe(600.00);

    // Caminho 2 (as linhas que o próprio Service devolve, recompostas pela fórmula do CU-CV-02 item 3)
    $recomposto = round(
        array_sum(array_column($resultado['itens'], 'subtotal'))
        - $resultado['desconto'] + $resultado['extras'] + $resultado['acabamentos']
        + $resultado['custo_instalacao'] + $resultado['custo_entrega'],
        2,
        PHP_ROUND_HALF_UP
    );
    expect($recomposto)->toBe($resultado['total']);
});

it('UC-CV-01 · Cenário 2 — vinil 2x0.8 qtd=10 R$ [redacted Tier 0]/m²: area=16.000, subtotal=720', function () {
    $payload = payloadBase(
        ['desconto' => 0, 'extras' => 0, 'custo_instalacao' => 0, 'custo_entrega' => 0],
        ['descricao' => 'Vinil adesivo', 'largura_m' => 2.000, 'altura_m' => 0.800, 'quantidade' => 10, 'preco_unitario_m2' => 45.00]
    );

    $resultado = (new OrcamentoCalculator())->calcular($payload);

    expect($resultado['itens'][0]['area_m2'])->toBe(16.000);
    expect($resultado['itens'][0]['subtotal'])->toBe(720.00);
    expect($resultado['subtotal'])->toBe(720.00);
    expect($resultado['total'])->toBe(720.00);
});

it('UC-CV-01 · Cenário 4 — desconto absoluto: total = subtotal - desconto + demais', function () {
    $payload = payloadBase(['desconto' => 30.00, 'extras' => 0, 'custo_instalacao' => 0, 'custo_entrega' => 0]);

    $resultado = (new OrcamentoCalculator())->calcular($payload);

    // subtotal = 4.5 × 60 = 270; total = 270 - 30 = 240
    expect($resultado['desconto'])->toBe(30.00);
    expect($resultado['total'])->toBe(240.00);
});

it('UC-CV-01 · Cenário 5 — múltiplos itens: soma de subtotais calculada corretamente', function () {
    $payload = [
        'data_emissao'    => '2026-05-10',
        'desconto'        => 0,
        'extras'          => 0,
        'custo_instalacao' => 0,
        'custo_entrega'   => 0,
        'itens'           => [
            ['descricao' => 'Banner 1', 'largura_m' => 3.0, 'altura_m' => 1.5, 'quantidade' => 1, 'preco_unitario_m2' => 60.00],
            ['descricao' => 'Banner 2', 'largura_m' => 2.0, 'altura_m' => 1.0, 'quantidade' => 2, 'preco_unitario_m2' => 50.00],
            ['descricao' => 'Banner 3', 'largura_m' => 1.0, 'altura_m' => 0.5, 'quantidade' => 5, 'preco_unitario_m2' => 100.00],
        ],
    ];

    $resultado = (new OrcamentoCalculator())->calcular($payload);

    expect($resultado['itens'][0]['subtotal'])->toBe(270.00);  // 4.5 × 60
    expect($resultado['itens'][1]['area_m2'])->toBe(4.000);    // 2 × 1 × 2
    expect($resultado['itens'][1]['subtotal'])->toBe(200.00);  // 4 × 50
    expect($resultado['itens'][2]['area_m2'])->toBe(2.500);    // 1 × 0.5 × 5
    expect($resultado['itens'][2]['subtotal'])->toBe(250.00);  // 2.5 × 100

    // 270 + 200 + 250 = 720
    expect($resultado['subtotal'])->toBe(720.00);
    expect($resultado['total'])->toBe(720.00);
});

it('UC-CV-01 · arredonda HALF_UP: área em 3 casas e subtotal em 2 (0,3335 m² × R$ [redacted Tier 0]/m²)', function () {
    // 0,5 × 0,667 = 0,3335 → área 0,334 (HALF_UP, 3 casas) · 0,334 × 10,05 = 3,3567 → 3,36
    $payload = payloadBase(
        ['desconto' => 0, 'extras' => 0, 'custo_instalacao' => 0, 'custo_entrega' => 0],
        ['largura_m' => 0.5, 'altura_m' => 0.667, 'quantidade' => 1, 'preco_unitario_m2' => 10.05]
    );

    $resultado = (new OrcamentoCalculator())->calcular($payload);

    expect($resultado['itens'][0]['area_m2'])->toBe(0.334);
    expect($resultado['itens'][0]['subtotal'])->toBe(3.36);
    expect($resultado['total'])->toBe(3.36);
});

// ------------------------------------------------------------------
// UC-CV-02 — medida inválida é recusada, nunca total silencioso (CU-CV-02 item 5)
// ------------------------------------------------------------------

it('UC-CV-02 · Cenário 6 — throw quando largura_m <= 0', function () {
    expect(fn () => (new OrcamentoCalculator())->calcular(payloadBase([], ['largura_m' => 0])))
        ->toThrow(\InvalidArgumentException::class, 'largura_m deve ser maior que zero');
});

it('UC-CV-02 · Cenário 6b — throw quando altura_m <= 0', function () {
    expect(fn () => (new OrcamentoCalculator())->calcular(payloadBase([], ['altura_m' => -1])))
        ->toThrow(\InvalidArgumentException::class, 'altura_m deve ser maior que zero');
});

it('UC-CV-02 · Cenário 6c — throw quando quantidade < 1', function () {
    expect(fn () => (new OrcamentoCalculator())->calcular(payloadBase([], ['quantidade' => 0])))
        ->toThrow(\InvalidArgumentException::class, 'quantidade deve ser pelo menos 1');
});

// ------------------------------------------------------------------
// UC-CV-03 — origem única e explícita do preço/m² (CU-CV-03)
// ------------------------------------------------------------------

it('UC-CV-03 · Cenário 7 — throw quando sem material_id e sem preco_unitario_m2', function () {
    $payload = payloadBase([], ['material_id' => null, 'preco_unitario_m2' => null]);

    expect(fn () => (new OrcamentoCalculator())->calcular($payload))
        ->toThrow(\InvalidArgumentException::class, 'preco_unitario_m2 é obrigatório quando material_id não é informado');
});

it('UC-CV-03 · preço digitado <= 0 é erro, nunca "de graça"', function () {
    expect(fn () => (new OrcamentoCalculator())->calcular(payloadBase([], ['preco_unitario_m2' => 0])))
        ->toThrow(\InvalidArgumentException::class, 'preco_unitario_m2 deve ser positivo');
    expect(fn () => (new OrcamentoCalculator())->calcular(payloadBase([], ['preco_unitario_m2' => -5])))
        ->toThrow(\InvalidArgumentException::class, 'preco_unitario_m2 deve ser positivo');
});

it('UC-CV-03 · Cenário 3 — sem preço digitado, o preço vem do catálogo da própria empresa', function () {
    [$biz] = calcCatalogoTenants($this);
    $materialId = calcMaterial($biz, 80.00);

    $payload = payloadBase(
        ['desconto' => 0, 'extras' => 0, 'custo_instalacao' => 0, 'custo_entrega' => 0],
        ['material_id' => $materialId, 'descricao' => 'ACM 1.2x2.4', 'largura_m' => 1.200, 'altura_m' => 2.400,
         'quantidade' => 1, 'preco_unitario_m2' => null]
    );

    $resultado = (new OrcamentoCalculator())->calcular($payload, $biz);

    // preço do catálogo R$ [redacted Tier 0]/m² · área 1,2 × 2,4 = 2,88 · subtotal 2,88 × 80 = 230,40
    expect($resultado['itens'][0]['preco_unitario_m2'])->toBe(80.00);
    expect($resultado['itens'][0]['area_m2'])->toBe(2.880);
    expect($resultado['itens'][0]['subtotal'])->toBe(230.40);
    expect($resultado['total'])->toBe(230.40);
});

it('UC-CV-03 · o preço digitado vence o do catálogo', function () {
    [$biz] = calcCatalogoTenants($this);
    $materialId = calcMaterial($biz, 80.00);

    $payload = payloadBase(
        ['desconto' => 0, 'extras' => 0, 'custo_instalacao' => 0, 'custo_entrega' => 0],
        ['material_id' => $materialId, 'largura_m' => 1.000, 'altura_m' => 2.000, 'quantidade' => 1, 'preco_unitario_m2' => 55.00]
    );

    $resultado = (new OrcamentoCalculator())->calcular($payload, $biz);

    // 2 m² × 55 = 110 (o catálogo daria 2 × 80 = 160)
    expect($resultado['itens'][0]['preco_unitario_m2'])->toBe(55.00);
    expect($resultado['itens'][0]['subtotal'])->toBe(110.00);
});

it('UC-CV-03 · material com preço de venda zerado é erro que nomeia o material, nunca calcula zero', function () {
    [$biz] = calcCatalogoTenants($this);
    $materialId = calcMaterial($biz, 0.00, 'Lona sem preço');

    $payload = payloadBase([], ['material_id' => $materialId, 'preco_unitario_m2' => null]);

    expect(fn () => (new OrcamentoCalculator())->calcular($payload, $biz))
        ->toThrow(\InvalidArgumentException::class, "material 'Lona sem preço");
});

// ------------------------------------------------------------------
// UC-CV-04 — material de outro business não precifica nada (CU-CV-03 item 4) [T0]
// ------------------------------------------------------------------

it('UC-CV-04 · material de outra empresa não precifica: mesma mensagem de material inexistente', function () {
    [$biz, $outra] = calcCatalogoTenants($this);
    $alheio = calcMaterial($outra, 80.00, 'ACM da 99');

    $alheioPayload = payloadBase([], ['material_id' => $alheio, 'preco_unitario_m2' => null]);
    expect(fn () => (new OrcamentoCalculator())->calcular($alheioPayload, $biz))
        ->toThrow(\InvalidArgumentException::class, 'não encontrado ou não pertence a este business');

    // Controle: id que não existe dá a mesma resposta — a mensagem não revela existência.
    $inexistente = payloadBase([], ['material_id' => 999999999, 'preco_unitario_m2' => null]);
    expect(fn () => (new OrcamentoCalculator())->calcular($inexistente, $biz))
        ->toThrow(\InvalidArgumentException::class, 'não encontrado ou não pertence a este business');
});

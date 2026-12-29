<?php

declare(strict_types=1);

use App\Services\FeatureFlagService;
use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Modules\ComunicacaoVisual\Services\Jana\PrazoDoOrcamentoAoLado;
use Modules\Jana\Ai\Tools\Rascunho\PreencherAoLadoTool;
use Tests\Support\WithSeededTenant;

/**
 * A quantidade e as medidas de uma peça de um orçamento já gravado, preenchidas pela Jana (UC-JUNICA-34/35/36).
 *
 * A Jana só propõe as entradas da peça (quantidade, largura, altura). Preço e total saem do `OrcamentoCalculator`
 * e o Salvar de sempre grava o total que a tela mostrou; se o servidor calcular outro, nada é gravado (409). A
 * mudança nas peças não tem Desfazer, e a Jana avisa isso antes (`sem_volta`).
 *
 * Conta feita à mão (regra mestre de valor), material sem mínimo nem perda: 1 banner 2 m × 1 m = 2 m² × 60 = 120;
 * com 3 peças de 1,5 m × 1 m = 4,5 m² × 60 = 270. O teste confere que o servidor grava exatamente isso.
 *
 * Arranjo: empresa 98 contra 99 (ADR 0358). Pacote liberado por mock do ModuleUtil; chaves da Jana ligadas por
 * stub só enquanto a tool roda. Nada envia mensagem a cliente.
 * ⚠️ SKIP em SQLite: leia assertions, não "0 failed" (LC-13).
 */
uses(Tests\TestCase::class, DatabaseTransactions::class, WithSeededTenant::class);

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('comvis_materiais') || ! Schema::hasTable('jana_rascunhos')) {
        $this->markTestSkipped('Requer MySQL com o schema da Comunicação Visual e da Jana.');
    }
    try {
        $this->biz = $this->seededTenant();
        $this->outra = $this->seededSupportClientTenant();
    } catch (\Throwable $e) {
        $this->markTestSkipped('Schema UltimatePOS ausente: '.$e->getMessage());
    }
    $this->partialMock(ModuleUtil::class)
        ->shouldReceive('hasThePermissionInSubscription')
        ->andReturnUsing(fn ($biz, $permissao = null, ...$resto) => true);
    Mail::fake();
    Notification::fake();

    $agora = Carbon::now();
    $this->operador = $this->usuarioComPermissoes(['comvis.orcamento.view', 'comvis.orcamento.create'], $this->biz);
    $mat = (int) DB::table('comvis_materiais')->insertGetId([
        'business_id' => $this->biz->id, 'nome' => 'Lona PECA-'.uniqid(), 'categoria' => 'lona', 'unidade' => 'm2',
        'preco_custo_m2' => 20.00, 'preco_venda_m2' => 60.00, 'ativo' => 1, 'created_at' => $agora, 'updated_at' => $agora,
    ]);
    $this->payload = ['data_emissao' => Carbon::today()->toDateString(), 'data_prazo' => Carbon::today()->addDays(5)->toDateString(), 'itens' => [[
        'material_id' => $mat, 'descricao' => 'Banner', 'largura_m' => 2, 'altura_m' => 1, 'quantidade' => 1, 'preco_unitario_m2' => 60,
    ]]];
    $this->orc = (int) cvqComo($this, $this->operador)->postJson('/comunicacao-visual/api/orcamentos', $this->payload)
        ->assertStatus(201)->json('id');
    $this->numero = (string) DB::table('comvis_orcamentos')->where('id', $this->orc)->value('numero');
});

function cvqComo($t, \App\User $user)
{
    return $t->actingAs($user)->withSession([
        'user.business_id' => $t->biz->id, 'business.id' => $t->biz->id, 'user.id' => $user->id,
        'business.name' => $t->biz->name, 'business.currency_symbol' => 'R$',
    ]);
}

/** @param  array<string, string>  $pedido */
function cvqPreencher(int $biz, \App\User $user, string $ref, array $pedido): array
{
    app()->instance(FeatureFlagService::class, new class extends FeatureFlagService
    {
        public function __construct() {}

        public function isOn(string $flag, array $attrs = []): bool
        {
            return true;
        }
    });
    try {
        return (new PreencherAoLadoTool($biz, $user->id))->preencher(PrazoDoOrcamentoAoLado::TIPO, $ref, $pedido, 'cliente quer mais');
    } finally {
        app()->forgetInstance(FeatureFlagService::class);
    }
}

function cvqTela($t, int $orc): ?array
{
    $resposta = cvqComo($t, $t->operador)->get('/comunicacao-visual?orcamento='.$orc);
    $resposta->assertOk();

    return $resposta->viewData('page')['props']['rascunhoPrazo'] ?? null;
}

/** @return array{total: string, peca: array{largura: string, altura: string, quantidade: int}} */
function cvqValores(int $orc): array
{
    $total = DB::table('comvis_orcamentos')->where('id', $orc)->value('total');
    $i = DB::table('comvis_orcamento_itens')->where('orcamento_id', $orc)->orderBy('ordem')->orderBy('id')->first(['largura_m', 'altura_m', 'quantidade']);

    return ['total' => number_format((float) $total, 2, '.', ''), 'peca' => [
        'largura' => number_format((float) $i->largura_m, 3, '.', ''), 'altura' => number_format((float) $i->altura_m, 3, '.', ''), 'quantidade' => (int) $i->quantidade,
    ]];
}

/** O payload do Salvar com a peça 1 mudada. */
function cvqPayload($t, array $peca): array
{
    $p = $t->payload;
    $p['itens'][0] = $peca + $p['itens'][0];

    return $p;
}

it('UC-JUNICA-34/36 [T0] · a Jana preenche a quantidade e a largura da peça, nada é gravado, e o Salvar grava o total calculado pelo módulo', function () {
    $antes = ['total' => '120.00', 'peca' => ['largura' => '2.000', 'altura' => '1.000', 'quantidade' => 1]];
    expect(cvqValores($this->orc))->toBe($antes);

    $r = cvqPreencher($this->biz->id, $this->operador, $this->numero, ['item_1_quantidade' => '3', 'item_1_largura' => '1,5 m']);

    expect($r['ok'])->toBeTrue()
        ->and($r['mudancas'])->toBe(['Peça 1 (Banner), quantidade: 1 → 3', 'Peça 1 (Banner), largura: 2 m → 1,5 m'])
        ->and($r['sem_volta'])->toHaveCount(1)
        ->and(cvqValores($this->orc))->toBe($antes);

    expect(cvqTela($this, $this->orc))->toMatchArray([
        'id' => $r['rascunho'], 'de' => null, 'desconto' => null, 'vencido' => false,
        'itens' => [['posicao' => 1, 'campo' => 'quantidade', 'de' => 1.0, 'para' => 3.0], ['posicao' => 1, 'campo' => 'largura_m', 'de' => 2.0, 'para' => 1.5]],
    ]);

    // Salvar com o total de antes: o servidor calcula outro e nada é gravado.
    $peca = ['quantidade' => 3, 'largura_m' => 1.5];
    $recusou = cvqComo($this, $this->operador)->putJson("/comunicacao-visual/api/orcamentos/{$this->orc}", [
        'rascunho' => $r['rascunho'], 'total_mostrado' => 120,
    ] + cvqPayload($this, $peca))->assertStatus(409);
    expect($recusou->json('agora'))->toEqual(270)
        ->and(cvqValores($this->orc))->toBe($antes)
        ->and(DB::table('jana_rascunhos')->where('id', $r['rascunho'])->value('estado'))->toBe('aberto');

    // O Salvar com o total que a tela mostrou: 1,5 × 1 × 3 = 4,5 m² × 60 = 270.
    $salvou = cvqComo($this, $this->operador)->putJson("/comunicacao-visual/api/orcamentos/{$this->orc}", [
        'rascunho' => $r['rascunho'], 'total_mostrado' => 270,
    ] + cvqPayload($this, $peca))->assertOk();

    expect(cvqValores($this->orc))->toBe(['total' => '270.00', 'peca' => ['largura' => '1.500', 'altura' => '1.000', 'quantidade' => 3]])
        ->and($salvou->json('desfazer'))->toBeNull()
        ->and(DB::table('jana_rascunhos')->where('id', $r['rascunho'])->value('estado'))->toBe('salvo')
        ->and(cvqTela($this, $this->orc))->toBeNull();
    Mail::assertNothingSent();
    Notification::assertNothingSent();
});

it('UC-JUNICA-35 [T0] · peça que não existe, quantidade quebrada, medida zero, peça com desconto, de outra empresa ou sem permissão: nada é guardado', function () {
    $tipo = PrazoDoOrcamentoAoLado::TIPO;
    $contar = fn () => DB::table('jana_rascunhos')->where('business_id', $this->biz->id)->where('registro_id', $this->orc)->where('tipo', $tipo)->count();

    $inexistente = cvqPreencher($this->biz->id, $this->operador, $this->numero, ['item_2_quantidade' => '3']);
    $quebrada = cvqPreencher($this->biz->id, $this->operador, $this->numero, ['item_1_quantidade' => '2,5']);
    $zero = cvqPreencher($this->biz->id, $this->operador, $this->numero, ['item_1_altura' => '0']);
    $comDesconto = cvqPreencher($this->biz->id, $this->operador, $this->numero, ['item_1_quantidade' => '2', 'desconto' => '10']);
    $soVer = $this->usuarioComPermissoes(['comvis.orcamento.view'], $this->biz);
    $semPermissao = cvqPreencher($this->biz->id, $soVer, $this->numero, ['item_1_quantidade' => '3']);
    $daOutra = $this->usuarioComPermissoes(['comvis.orcamento.view', 'comvis.orcamento.create'], $this->outra);
    $outraEmpresa = cvqPreencher($this->outra->id, $daOutra, $this->numero, ['item_1_quantidade' => '3']);

    expect($inexistente['ok'])->toBeFalse()
        ->and($inexistente['erro'])->toBe('Este orçamento não tem a peça 2: ele tem 1. A Jana muda só peça que já existe.')
        ->and($quebrada['ok'])->toBeFalse()
        ->and($quebrada['erro'])->toContain('número inteiro')
        ->and($zero['ok'])->toBeFalse()
        ->and($zero['erro'])->toContain('em metros')
        ->and($comDesconto['ok'])->toBeFalse()
        ->and($comDesconto['erro'])->toContain('Peça e desconto juntos não')
        ->and($semPermissao['ok'])->toBeFalse()
        ->and(($outraEmpresa['registros'][0]['id'] ?? null))->not->toBe($this->orc)
        ->and($contar())->toBe(0)
        ->and(cvqValores($this->orc)['total'])->toBe('120.00');
});

it('UC-JUNICA-34 [T0] · a peça gravada mudou depois que a Jana preencheu: o rascunho fica vencido', function () {
    $r = cvqPreencher($this->biz->id, $this->operador, $this->numero, ['item_1_quantidade' => '3']);
    expect($r['ok'])->toBeTrue()
        ->and(cvqTela($this, $this->orc)['vencido'])->toBeFalse();

    // Depois, salvam outra quantidade pela calculadora, sem rascunho.
    cvqComo($this, $this->operador)->putJson("/comunicacao-visual/api/orcamentos/{$this->orc}", cvqPayload($this, ['quantidade' => 2]))->assertOk();

    expect(cvqTela($this, $this->orc)['vencido'])->toBeTrue()
        ->and(cvqValores($this->orc)['peca']['quantidade'])->toBe(2);
});

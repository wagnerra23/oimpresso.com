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
 * O desconto de um orçamento já gravado, preenchido pela Jana (UC-JUNICA-34/35/36, RUNBOOK-tela-unica §8).
 *
 * A Jana só propõe o número do desconto, em reais. O total sai do `OrcamentoCalculator` e o Salvar de sempre
 * (`PUT /comunicacao-visual/api/orcamentos/{id}`) grava o total que a tela mostrou; se o servidor calcular outro,
 * nada é gravado (409). O desconto salvo não tem Desfazer, e a Jana avisa isso antes (`sem_volta`).
 *
 * Conta feita à mão (regra mestre de valor): 1 banner de 2 m × 1 m a R$ 60/m² = R$ 120,00; com R$ 10,00 de
 * desconto, R$ 110,00. O teste confere que o servidor grava exatamente isso.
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
        'business_id' => $this->biz->id, 'nome' => 'Lona DESC-'.uniqid(), 'categoria' => 'lona', 'unidade' => 'm2',
        'preco_custo_m2' => 20.00, 'preco_venda_m2' => 60.00, 'ativo' => 1, 'created_at' => $agora, 'updated_at' => $agora,
    ]);
    $this->payload = ['data_emissao' => Carbon::today()->toDateString(), 'data_prazo' => Carbon::today()->addDays(5)->toDateString(), 'itens' => [[
        'material_id' => $mat, 'descricao' => 'Banner', 'largura_m' => 2, 'altura_m' => 1, 'quantidade' => 1, 'preco_unitario_m2' => 60,
    ]]];
    $this->orc = (int) cvdComo($this, $this->operador)->postJson('/comunicacao-visual/api/orcamentos', $this->payload)
        ->assertStatus(201)->json('id');
    $this->numero = (string) DB::table('comvis_orcamentos')->where('id', $this->orc)->value('numero');
});

function cvdComo($t, \App\User $user)
{
    return $t->actingAs($user)->withSession([
        'user.business_id' => $t->biz->id, 'business.id' => $t->biz->id, 'user.id' => $user->id,
        'business.name' => $t->biz->name, 'business.currency_symbol' => 'R$',
    ]);
}

/** @param  array<string, string>  $pedido */
function cvdPreencher(int $biz, \App\User $user, string $ref, array $pedido): array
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
        return (new PreencherAoLadoTool($biz, $user->id))->preencher(PrazoDoOrcamentoAoLado::TIPO, $ref, $pedido, 'cliente fecha hoje');
    } finally {
        app()->forgetInstance(FeatureFlagService::class);
    }
}

function cvdTela($t, int $orc): ?array
{
    $resposta = cvdComo($t, $t->operador)->get('/comunicacao-visual?orcamento='.$orc);
    $resposta->assertOk();

    return $resposta->viewData('page')['props']['rascunhoPrazo'] ?? null;
}

/** @return array{desconto: string, total: string} */
function cvdValores(int $orc): array
{
    $o = DB::table('comvis_orcamentos')->where('id', $orc)->first(['desconto', 'total']);

    return ['desconto' => number_format((float) $o->desconto, 2, '.', ''), 'total' => number_format((float) $o->total, 2, '.', '')];
}

it('UC-JUNICA-34/36 [T0] · a Jana preenche o desconto, nada é gravado, e o Salvar grava o total calculado pelo módulo', function () {
    expect(cvdValores($this->orc))->toBe(['desconto' => '0.00', 'total' => '120.00']);

    // Como a pessoa fala: com R$ e vírgula.
    $r = cvdPreencher($this->biz->id, $this->operador, $this->numero, ['desconto' => 'R$ 10,00']);

    expect($r['ok'])->toBeTrue()
        ->and($r['mudancas'])->toBe(['Desconto: R$ 0,00 → R$ 10,00'])
        ->and($r['sem_volta'])->toHaveCount(1)
        ->and(cvdValores($this->orc))->toBe(['desconto' => '0.00', 'total' => '120.00']);

    expect(cvdTela($this, $this->orc))->toMatchArray([
        'id' => $r['rascunho'], 'de' => null, 'para' => null, 'desconto' => ['de' => 0.0, 'para' => 10.0], 'vencido' => false,
    ]);

    // O Salvar de sempre com o desconto da tela e o total que ela mostrou: 120 − 10 = 110.
    $salvou = cvdComo($this, $this->operador)->putJson("/comunicacao-visual/api/orcamentos/{$this->orc}", [
        'desconto' => 10, 'rascunho' => $r['rascunho'], 'total_mostrado' => 110,
    ] + $this->payload)->assertOk();

    expect(cvdValores($this->orc))->toBe(['desconto' => '10.00', 'total' => '110.00'])
        ->and($salvou->json('desfazer'))->toBeNull()
        ->and(DB::table('jana_rascunhos')->where('id', $r['rascunho'])->value('estado'))->toBe('salvo')
        ->and(cvdTela($this, $this->orc))->toBeNull();
    Mail::assertNothingSent();
    Notification::assertNothingSent();
});

it('UC-JUNICA-36 [T0] · o Salvar com o total de antes do desconto não grava nada e diz o antes → depois', function () {
    $r = cvdPreencher($this->biz->id, $this->operador, $this->numero, ['desconto' => '10']);

    $recusou = cvdComo($this, $this->operador)->putJson("/comunicacao-visual/api/orcamentos/{$this->orc}", [
        'desconto' => 10, 'rascunho' => $r['rascunho'], 'total_mostrado' => 120,
    ] + $this->payload)->assertStatus(409);

    expect($recusou->json('era'))->toEqual(120)
        ->and($recusou->json('agora'))->toEqual(110)
        ->and(cvdValores($this->orc))->toBe(['desconto' => '0.00', 'total' => '120.00'])
        ->and(DB::table('jana_rascunhos')->where('id', $r['rascunho'])->value('estado'))->toBe('aberto');
});

it('UC-JUNICA-35 [T0] · desconto em porcentagem, acima do orçamento, de outra empresa ou sem permissão: nada é guardado', function () {
    $tipo = PrazoDoOrcamentoAoLado::TIPO;
    $contar = fn () => DB::table('jana_rascunhos')->where('business_id', $this->biz->id)->where('registro_id', $this->orc)->where('tipo', $tipo)->count();

    $pct = cvdPreencher($this->biz->id, $this->operador, $this->numero, ['desconto' => '10%']);
    $demais = cvdPreencher($this->biz->id, $this->operador, $this->numero, ['desconto' => '120,01']);
    $soVer = $this->usuarioComPermissoes(['comvis.orcamento.view'], $this->biz);
    $semPermissao = cvdPreencher($this->biz->id, $soVer, $this->numero, ['desconto' => '10']);
    $daOutra = $this->usuarioComPermissoes(['comvis.orcamento.view', 'comvis.orcamento.create'], $this->outra);
    $outraEmpresa = cvdPreencher($this->outra->id, $daOutra, $this->numero, ['desconto' => '10']);

    expect($pct['ok'])->toBeFalse()
        ->and($pct['erro'])->toContain('em reais')
        ->and($demais['ok'])->toBeFalse()
        ->and($demais['erro'])->toBe('O desconto não pode passar do valor do orçamento sem desconto, R$ 120,00.')
        ->and($semPermissao['ok'])->toBeFalse()
        ->and(($outraEmpresa['registros'][0]['id'] ?? null))->not->toBe($this->orc)
        ->and($contar())->toBe(0);
    // No limite exato, o total fica em zero e a Jana aceita.
    expect(cvdPreencher($this->biz->id, $this->operador, $this->numero, ['desconto' => '120'])['ok'])->toBeTrue();
});

it('UC-JUNICA-34 [T0] · prazo e desconto no mesmo pedido; desconto gravado mudou depois marca o rascunho vencido', function () {
    $novo = Carbon::today()->addDays(9);
    $r = cvdPreencher($this->biz->id, $this->operador, $this->numero, ['prazo' => $novo->toDateString(), 'desconto' => '1.250,00']);
    expect($r['ok'])->toBeFalse();

    $r = cvdPreencher($this->biz->id, $this->operador, $this->numero, ['prazo' => $novo->toDateString(), 'desconto' => '15,5']);
    expect($r['ok'])->toBeTrue()
        ->and($r['mudancas'])->toHaveCount(2)
        ->and($r['mudancas'][1])->toBe('Desconto: R$ 0,00 → R$ 15,50')
        ->and(cvdTela($this, $this->orc))->toMatchArray(['para' => $novo->toDateString(), 'desconto' => ['de' => 0.0, 'para' => 15.5], 'vencido' => false]);

    // Depois, salvam outro desconto pela calculadora, sem rascunho.
    cvdComo($this, $this->operador)->putJson("/comunicacao-visual/api/orcamentos/{$this->orc}", ['desconto' => 5] + $this->payload)->assertOk();

    expect(cvdTela($this, $this->orc)['vencido'])->toBeTrue()
        ->and(cvdValores($this->orc))->toBe(['desconto' => '5.00', 'total' => '115.00']);
});

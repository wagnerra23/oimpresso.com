<?php

declare(strict_types=1);

use App\Services\Suprimentos\RegrasDeSuprimentos;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\EstoqueFixture;
use Tests\Support\SuprimentosFixture as S;

/**
 * Tela da plataforma que liga as regras de compra, estoque e fabricação por empresa, sem tirar de ninguém o que usa hoje.
 *
 * Contrato: memory/requisitos/Estoque/SPEC.md §US-ESTOQUE-015, casos UC-SUPRI-57 a UC-SUPRI-59, e §US-ESTOQUE-095, caso UC-SUPRI-262.
 *
 * @covers-us US-ESTOQUE-015
 * @covers-us US-ESTOQUE-095
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS/business ausente: rode na lane MySQL (estoque-pest).');
    }
    $this->withoutVite();
    $this->regras = app(RegrasDeSuprimentos::class);
    $this->plataforma = S::entrar($this, []);
    config(['constants.administrator_usernames' => $this->plataforma->username]);
    $this->mudar = fn (string $regra, bool $ligar, ?int $valor = null, int $empresa = S::BIZ) => $this->postJson("/suprimentos/regras/{$empresa}", ['regra' => $regra, 'ligar' => $ligar] + ($valor === null ? [] : ['valor' => $valor]));
    $this->regra = fn (string $chave): array => collect(collect($this->get('/suprimentos/regras?busca='.S::BIZ)->assertOk()->viewData('page')['props']['empresas'])->firstWhere('id', S::BIZ)['regras'])->firstWhere('chave', $chave);
});

it('UC-SUPRI-57 · só quem cuida da plataforma abre e muda; o dono da empresa não', function () {
    config(['constants.administrator_usernames' => 'outra-pessoa']);
    $this->get('/suprimentos/regras')->assertForbidden();
    ($this->mudar)('trilha_de_compras', true)->assertForbidden();
    expect($this->regras->ligada(S::BIZ, 'trilha_de_compras'))->toBeFalse();
});

it('UC-SUPRI-57 · liga e desliga só na empresa escolhida, e guarda quem mudou e o que era antes', function () {
    ($this->mudar)('trilha_de_compras', true)->assertOk()->assertJsonPath('empresa.id', S::BIZ);
    expect($this->regras->ligada(S::BIZ, 'trilha_de_compras'))->toBeTrue()->and($this->regras->ligada(S::VIZINHA, 'trilha_de_compras'))->toBeFalse();
    ($this->mudar)('trilha_de_compras', true)->assertOk(); // repetir não muda nem registra
    ($this->mudar)('trilha_de_compras', false)->assertOk();
    expect($this->regras->ligada(S::BIZ, 'trilha_de_compras'))->toBeFalse();
    $registro = DB::table('activity_log')->where('log_name', 'regras_de_suprimentos')->where('business_id', S::BIZ)->where('causer_id', $this->plataforma->id)->orderBy('id')->pluck('properties')->map(fn ($p) => json_decode($p, true))->all();
    expect($registro)->toBe([['regra' => 'trilha_de_compras', 'antes' => null, 'depois' => true], ['regra' => 'trilha_de_compras', 'antes' => true, 'depois' => null]]);
    ($this->mudar)('inventada', true)->assertUnprocessable();
    ($this->mudar)('trilha_de_compras', true, null, 99999999)->assertNotFound();
});

it('UC-SUPRI-58 · esconder o custo não liga enquanto alguém que lança transferência ou ajuste ficaria sem ele', function () {
    $local = S::local();
    $quem = \App\User::factory()->create(['business_id' => S::BIZ, 'user_type' => 'user', 'allow_login' => 1, 'status' => 'active', 'first_name' => 'Pessoa', 'last_name' => 'Do Depósito']);
    expect(($this->regra)('custo_so_para_quem_ve')['motivo'])->toBeNull();
    DB::table('transactions')->insert(['business_id' => S::BIZ, 'location_id' => $local, 'type' => 'stock_adjustment', 'status' => 'final', 'transaction_date' => now(), 'total_before_tax' => 0, 'final_total' => 0,
        'created_by' => $quem->id, 'essentials_duration' => 0, 'created_at' => now(), 'updated_at' => now()]);

    expect(($this->regra)('custo_so_para_quem_ve')['motivo'])->toContain('Pessoa Do Depósito');
    expect(($this->mudar)('custo_so_para_quem_ve', true)->assertUnprocessable()->json('message'))->toContain('Pessoa Do Depósito');
    $this->artisan('suprimentos:regras', ['empresa' => S::BIZ, '--ligar' => 'custo_so_para_quem_ve'])->assertFailed();
    expect($this->regras->ligada(S::BIZ, 'custo_so_para_quem_ve'))->toBeFalse();

    // Quem ganhou a permissão não perde nada; quem lançou há muito tempo também não segura.
    \Spatie\Permission\Models\Permission::findOrCreate('view_purchase_price', 'web');
    $quem->givePermissionTo('view_purchase_price');
    ($this->mudar)('custo_so_para_quem_ve', true)->assertOk();
    expect($this->regras->ligada(S::BIZ, 'custo_so_para_quem_ve'))->toBeTrue();
});

it('UC-SUPRI-59 · a regra que guarda um número pede o número, e a data tem de existir', function () {
    ($this->mudar)('periodo_fechado_ate', true)->assertUnprocessable();
    ($this->mudar)('periodo_fechado_ate', true, 20261331)->assertUnprocessable();
    ($this->mudar)('periodo_fechado_ate', true, 20261130)->assertOk();
    ($this->mudar)('receber_ate_o_pedido', true)->assertOk();
    expect($this->regras->valor(S::BIZ, 'periodo_fechado_ate'))->toBe(20261130)->and($this->regras->valor(S::BIZ, 'receber_ate_o_pedido'))->toBeTrue();
    DB::table('business')->where('id', S::BIZ)->update(['purchase_in_diff_currency' => 0]);
    expect(($this->regra)('cambio_na_compra')['aviso'])->toContain('não compra em outra moeda');
    DB::table('business')->where('id', S::BIZ)->update(['purchase_in_diff_currency' => 1]);
    expect(($this->regra)('cambio_na_compra')['aviso'])->toBeNull();
});

it('UC-SUPRI-60 · segurar a mercadoria até conferir só liga com a conferência ligada, que depois não sai antes dela', function () {
    expect(($this->regra)('bloquear_ate_conferir')['motivo'])->toContain('Ligue antes a conferência');
    ($this->mudar)('bloquear_ate_conferir', true, 20261201)->assertUnprocessable();
    ($this->mudar)('conferencia_no_recebimento', true)->assertOk();
    expect(($this->regra)('bloquear_ate_conferir')['motivo'])->toBeNull();
    ($this->mudar)('bloquear_ate_conferir', true, 20261201)->assertOk();
    ($this->mudar)('conferencia_no_recebimento', false)->assertUnprocessable();
    ($this->mudar)('bloquear_ate_conferir', false)->assertOk();
    ($this->mudar)('conferencia_no_recebimento', false)->assertOk();
    expect($this->regras->ligada(S::BIZ, 'bloquear_ate_conferir'))->toBeFalse()->and($this->regras->ligada(S::BIZ, 'conferencia_no_recebimento'))->toBeFalse();
});

it('UC-SUPRI-262 · liga só as telas em todas as ativas, simula antes e repetir não muda nada', function () {
    $telas = RegrasDeSuprimentos::SO_TELAS;
    expect(array_diff($telas, array_keys(RegrasDeSuprimentos::REGRAS)))->toBe([]);
    DB::table('business')->whereIn('id', [S::BIZ, S::VIZINHA])->update(['is_active' => 1]);
    DB::table('business')->whereNotIn('id', [S::BIZ, S::VIZINHA])->update(['is_active' => 0]);
    $parada = (int) DB::table('business')->where('is_active', 0)->min('id');
    $this->regras->definir(S::VIZINHA, 'receber_ate_o_pedido', 5); // o que a empresa já tinha continua
    $this->regras->definir(S::VIZINHA, 'venda_perdida', true);
    $ligadas = fn (int $e): int => count(array_filter($telas, fn (string $r) => $this->regras->ligada($e, $r)));

    $this->artisan('suprimentos:regras', ['--todas' => true, '--ligar' => 'telas', '--simular' => true])->expectsOutputToContain('nada foi gravado. Mudaria em 2')->assertSuccessful();
    expect($ligadas(S::BIZ))->toBe(0)->and($ligadas(S::VIZINHA))->toBe(1);

    $this->artisan('suprimentos:regras', ['--todas' => true, '--ligar' => 'telas'])->expectsOutputToContain('Mudou em 2 empresa(s)')->assertSuccessful();
    expect($ligadas(S::BIZ))->toBe(count($telas))->and($ligadas(S::VIZINHA))->toBe(count($telas))
        ->and($this->regras->valor(S::VIZINHA, 'receber_ate_o_pedido'))->toBe(5)
        ->and(array_diff(array_keys($this->regras->todas(S::BIZ)), $telas))->toBe([])
        ->and($parada === 0 ? 0 : $ligadas($parada))->toBe(0);
    $registros = fn (): int => DB::table('activity_log')->where('log_name', 'regras_de_suprimentos')->where('business_id', S::BIZ)->count();
    $antes = $registros();
    $this->artisan('suprimentos:regras', ['--todas' => true, '--ligar' => 'telas'])->expectsOutputToContain('Mudou em 0 empresa(s)')->assertSuccessful();
    expect($registros())->toBe($antes);
});

it('UC-SUPRI-262 · em todas de uma vez, recusa a regra que muda venda, compra ou custo', function (array $pedido) {
    $this->artisan('suprimentos:regras', $pedido)->assertFailed();
    expect($this->regras->todas(S::BIZ))->toBe([]);
})->with([
    'recusa a venda acima do pedido' => [['--todas' => true, '--ligar' => 'pedido_a_entregar']],
    'uma boa e uma que muda o custo' => [['--todas' => true, '--ligar' => 'venda_perdida,custo_medio_movel']],
    'desligar em todas' => [['--todas' => true, '--desligar' => 'venda_perdida']],
    'sem dizer qual' => [['--todas' => true]],
    'empresa e todas juntas' => [['empresa' => 98, '--todas' => true, '--ligar' => 'telas']],
]);

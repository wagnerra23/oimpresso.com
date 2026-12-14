<?php

declare(strict_types=1);
// Contrato App\Contracts\Producao\CadastroDeMaquina: a Comunicação Visual pede a máquina à Produção
// em vez de gravar `pcp_postos` direto (catraca de acoplamento por tabela, ComunicacaoVisual>Producao).

use App\Contracts\Producao\CadastroDeMaquina;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\ComunicacaoVisual\Database\Seeders\GraficaExtremeFicticiaSeeder;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Tenant 98 contra o 99 (ADR 0358). NUNCA biz=4.
 * ⚠️ SKIP em SQLite / sem `pcp_postos`: leia assertions, não "0 failed" (LC-13).
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('pcp_postos')) {
        $this->markTestSkipped('SQLite-incompatível ou pcp_postos ausente nesta lane.');
    }
    $this->b98 = (int) $this->seededTenant()->id;
    $this->b99 = (int) $this->seededSupportClientTenant()->id;
    $this->codigo = 'MAQ-' . uniqid();
});

it('a Produção liga o contrato de cadastro de máquina', function () {
    expect(app()->bound(CadastroDeMaquina::class))->toBeTrue();
});

it('cria o posto de máquina na empresa pedida, com nome e custo da hora', function () {
    $id = app(CadastroDeMaquina::class)->garantirMaquina($this->b98, $this->codigo, 'Plotter de teste', '40.00');

    $posto = DB::table('pcp_postos')->where('id', $id)->first();
    expect($id)->toBeInt()->toBeGreaterThan(0)
        ->and((int) $posto->business_id)->toBe($this->b98)
        ->and($posto->nome)->toBe('Plotter de teste')
        ->and($posto->tipo_custo)->toBe('maquina')
        ->and(number_format((float) $posto->custo_hora, 2, '.', ''))->toBe('40.00');
});

it('rodar de novo devolve o mesmo posto e não sobrescreve o que a empresa editou', function () {
    $cadastro = app(CadastroDeMaquina::class);
    $id = $cadastro->garantirMaquina($this->b98, $this->codigo, 'Plotter de teste', '40.00');
    DB::table('pcp_postos')->where('id', $id)->update(['nome' => 'Nome editado', 'custo_hora' => '55.00']);

    $deNovo = $cadastro->garantirMaquina($this->b98, $this->codigo, 'Plotter de teste', '40.00');

    $posto = DB::table('pcp_postos')->where('id', $id)->first();
    expect($deNovo)->toBe($id)
        ->and(DB::table('pcp_postos')->where('business_id', $this->b98)->where('codigo', $this->codigo)->count())->toBe(1)
        ->and($posto->nome)->toBe('Nome editado')
        ->and(number_format((float) $posto->custo_hora, 2, '.', ''))->toBe('55.00');
});

it('o mesmo código em outra empresa é outro posto (isolamento por empresa)', function () {
    $cadastro = app(CadastroDeMaquina::class);
    $id98 = $cadastro->garantirMaquina($this->b98, $this->codigo, 'Plotter 98', '40.00');
    $id99 = $cadastro->garantirMaquina($this->b99, $this->codigo, 'Plotter 99', '30.00');

    expect($id99)->not->toBe($id98)
        ->and((int) DB::table('pcp_postos')->where('id', $id99)->value('business_id'))->toBe($this->b99)
        ->and(DB::table('pcp_postos')->where('id', $id98)->value('nome'))->toBe('Plotter 98');
});

it('empresa inválida não cria nada', function () {
    $antes = DB::table('pcp_postos')->where('codigo', $this->codigo)->count();

    expect(app(CadastroDeMaquina::class)->garantirMaquina(0, $this->codigo, 'X', '1.00'))->toBeNull()
        ->and(DB::table('pcp_postos')->where('codigo', $this->codigo)->count())->toBe($antes);
});

it('a gráfica fictícia da CV cadastra as 4 máquinas pelo contrato, com o custo da hora do catálogo', function () {
    if (! Schema::hasTable('comvis_materiais') || ! Schema::hasTable('cv_acabamentos') || ! Schema::hasTable('cv_instalacoes_catalogo')) {
        $this->markTestSkipped('Tabelas da Comunicação Visual ausentes nesta lane.');
    }
    $ids = (new GraficaExtremeFicticiaSeeder())->run($this->b98);

    expect($ids['maquinas'])->toHaveCount(4);
    foreach (GraficaExtremeFicticiaSeeder::MAQUINAS as $chave => [$codigo, $nome, $hora]) {
        $posto = DB::table('pcp_postos')->where('id', $ids['maquinas'][$chave])->first();
        expect((int) $posto->business_id)->toBe($this->b98)
            ->and($posto->codigo)->toBe($codigo)
            ->and($posto->nome)->toBe(GraficaExtremeFicticiaSeeder::PREFIXO . $nome)
            ->and($posto->tipo_custo)->toBe('maquina')
            ->and(number_format((float) $posto->custo_hora, 2, '.', ''))->toBe(number_format((float) $hora, 2, '.', ''));
    }

    // Idempotente: rodar de novo não duplica as máquinas.
    $deNovo = (new GraficaExtremeFicticiaSeeder())->run($this->b98);
    expect($deNovo['maquinas'])->toBe($ids['maquinas']);
});

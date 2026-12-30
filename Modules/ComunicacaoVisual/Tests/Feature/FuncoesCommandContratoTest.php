<?php
// @covers-us US-COMVIS-024

declare(strict_types=1);

use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\ComunicacaoVisual\Services\RecursosDaGrafica;
use Tests\Support\WithSeededTenant;

/**
 * Ligar e desligar as funções da gráfica por empresa, pelo comando (UC-CVMUD-16, `Ordem.casos.md`).
 * Tenant 98 contra 99 (ADR 0358). Nunca biz=1 nem biz=4: o teste nunca usa "todas" para gravar.
 */
uses(Tests\TestCase::class, DatabaseTransactions::class, WithSeededTenant::class);

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('comvis_recursos')) {
        $this->markTestSkipped('Requer MySQL com a migration das funções da gráfica.');
    }
    try {
        $this->biz = $this->seededTenant();
        $this->outra = $this->seededSupportClientTenant();
    } catch (\Throwable $e) {
        $this->markTestSkipped('Schema UltimatePOS ausente: '.$e->getMessage());
    }
    $this->comPacote = [$this->biz->id, $this->outra->id];
    $this->partialMock(ModuleUtil::class)->shouldReceive('hasThePermissionInSubscription')->andReturnUsing(fn ($biz) => in_array((int) $biz, $this->comPacote, true));
    $this->ligadas = fn (int $biz) => array_keys(array_filter(app(RecursosDaGrafica::class)->daEmpresa($biz)));
});

it('UC-CVMUD-16 liga e desliga só na empresa pedida, e sem opção só lê', function () {
    expect(Artisan::call('comunicacao-visual:funcoes', ['empresas' => (string) $this->biz->id, '--ligar' => 'cancelar_os, terceiros']))->toBe(0)
        ->and(($this->ligadas)($this->biz->id))->toBe(['cancelar_os', 'terceiros'])
        ->and(($this->ligadas)($this->outra->id))->toBe([]);

    expect(Artisan::call('comunicacao-visual:funcoes', ['empresas' => 'todas', '--json' => true]))->toBe(0);
    $j = json_decode(trim(Artisan::output()), true);
    expect(collect($j['empresas'])->firstWhere('empresa', $this->biz->id)['agora'])->toBe(['cancelar_os', 'terceiros'])
        ->and(array_column($j['empresas'], 'empresa'))->toEqualCanonicalizing($this->comPacote)
        ->and(array_keys($j['empresas'][0]))->toBe(['empresa', 'materiais', 'orcamentos', 'os_abertas', 'antes', 'agora']);

    expect(Artisan::call('comunicacao-visual:funcoes', ['empresas' => (string) $this->biz->id, '--desligar' => 'terceiros']))->toBe(0)
        ->and(($this->ligadas)($this->biz->id))->toBe(['cancelar_os']);
});

it('UC-CVMUD-16 recusa sem gravar: função que fala com o cliente, desconhecida, ou empresa sem o pacote', function (string $ligar, bool $comPacote) {
    if (! $comPacote) {
        $this->comPacote = [$this->biz->id];
    }
    $empresas = $comPacote ? (string) $this->biz->id : "{$this->biz->id},{$this->outra->id}";
    expect(Artisan::call('comunicacao-visual:funcoes', ['empresas' => $empresas, '--ligar' => $ligar]))->toBe(1)
        ->and(($this->ligadas)($this->biz->id))->toBe([])->and(($this->ligadas)($this->outra->id))->toBe([]);
})->with([['aviso_pronto,terceiros', true], ['inventada', true], ['terceiros', false]]);

// @covers-us US-COMVIS-087
it('UC-CVMUD-20 a publicação liga as três funções em quem tem o pacote e nunca escolheu, e respeita quem desligou', function () {
    $tres = ['entregas', 'faturar_partes', 'proposta_com_opcoes'];
    $ligadas = fn (int $biz) => array_values(array_intersect($tres, ($this->ligadas)($biz)));
    DB::table('comvis_recursos')->whereIn('business_id', [$this->biz->id, $this->outra->id])->whereIn('recurso', $tres)->delete();
    app(RecursosDaGrafica::class)->definir($this->biz->id, 'entregas', false, null); // escolheu ficar sem
    $migration = require base_path('Modules/ComunicacaoVisual/Database/Migrations/2026_12_29_140100_ligar_opcoes_e_entrega_em_partes.php');

    $this->comPacote = [$this->biz->id];
    $migration->up();
    $migration->up(); // rodar de novo não muda nada
    expect($ligadas($this->biz->id))->toBe(['faturar_partes', 'proposta_com_opcoes'])->and($ligadas($this->outra->id))->toBe([]); // sem o pacote

    app(RecursosDaGrafica::class)->definir($this->biz->id, 'proposta_com_opcoes', false, null); // a empresa desliga na tela
    $migration->up();
    expect($ligadas($this->biz->id))->toBe(['faturar_partes']);
    $migration->down();
    expect($ligadas($this->biz->id))->toBe([])->and(DB::table('comvis_recursos')->where('business_id', $this->biz->id)->where('recurso', 'entregas')->value('ligado'))->toEqual(0);
});

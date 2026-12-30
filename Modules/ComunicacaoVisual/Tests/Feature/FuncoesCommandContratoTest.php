<?php
// @covers-us US-COMVIS-024
// @covers-us US-COMVIS-088

declare(strict_types=1);

use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\ComunicacaoVisual\Services\RecursosDaGrafica;
use Tests\Support\WithSeededTenant;

/**
 * Ligar e desligar as funções da gráfica por empresa, pelo comando (UC-CVMUD-16, `Ordem.casos.md`), e as que ficam
 * ligadas em quem tem o pacote e nunca escolheu (UC-CVMUD-20..23).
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

// @covers-us US-COMVIS-088
it('UC-CVMUD-21 a publicação liga as funções só de tela em quem tem o pacote e nunca escolheu, e respeita quem escolheu', function () {
    DB::table('comvis_recursos')->whereIn('business_id', [$this->biz->id, $this->outra->id])->delete();
    $funcoes = app(RecursosDaGrafica::class);
    $funcoes->definir($this->biz->id, 'terceiros', false, null); // escolheu ficar sem
    $funcoes->definir($this->biz->id, 'comecar_avanca', true, null); // escolheu uma das que agem sozinhas
    $migration = require base_path('Modules/ComunicacaoVisual/Database/Migrations/2026_12_30_100000_ligar_as_funcoes_so_de_tela.php');

    $this->comPacote = [$this->biz->id];
    $migration->up();
    $migration->up(); // rodar de novo não muda nada
    $ligadas = ($this->ligadas)($this->biz->id);
    expect($ligadas)->toHaveCount(43) // 42 só de tela, sem "terceiros", mais a que a empresa ligou
        ->and(array_values(array_diff($ligadas, RecursosDaGrafica::SO_TELAS)))->toBe(['comecar_avanca'])
        ->and($ligadas)->not->toContain('terceiros')
        ->and(($this->ligadas)($this->outra->id))->toBe([]); // sem o pacote

    $quem = $this->usuarioComPermissoes(['comvis.material.manage'], $this->biz);
    $funcoes->definir($this->biz->id, 'visitas', false, $quem->id); // desliga na tela
    $funcoes->definir($this->biz->id, 'garantia', false, $quem->id); // desliga e liga de novo: passou a ser escolha dela
    $funcoes->definir($this->biz->id, 'garantia', true, $quem->id);
    $funcoes->ajustar($this->biz->id, 'aprovacao_dupla', ['limite' => 1000.0]); // ajustou: também é dela
    $migration->up();
    expect(($this->ligadas)($this->biz->id))->toHaveCount(42)->not->toContain('visitas');

    $migration->down(); // tira só o que a publicação ligou e ninguém mexeu
    expect(($this->ligadas)($this->biz->id))->toEqualCanonicalizing(['comecar_avanca', 'garantia', 'aprovacao_dupla'])
        ->and(DB::table('comvis_recursos')->where('business_id', $this->biz->id)->whereIn('recurso', ['terceiros', 'visitas'])->where('ligado', false)->count())->toBe(2);
});

// @covers-us US-COMVIS-088
it('UC-CVMUD-22 a empresa que recebe o pacote depois abre o módulo com as só de tela ligadas, e as telas abrem com todas juntas', function () {
    DB::table('comvis_recursos')->whereIn('business_id', [$this->biz->id, $this->outra->id])->delete();
    config(['inertia.ssr.enabled' => false]);
    $funcoes = app(RecursosDaGrafica::class);
    $abrir = fn (\App\User $quem, $empresa, string $tela = '') => $this->actingAs($quem)
        ->withSession(['user.business_id' => $empresa->id, 'business.id' => $empresa->id, 'user.id' => $quem->id])->get("/comunicacao-visual{$tela}");

    // Quem não é da empresa não liga nada nela: o administrador do sistema passa no pacote de qualquer uma.
    $this->actingAs($this->usuarioComPermissoes(['superadmin'], $this->biz));
    expect($funcoes->ligarAsDeTelaAoAbrir($this->biz->id))->toBe(0);
    $this->actingAs($this->usuarioComPermissoes(['comvis.orcamento.view'], $this->outra));
    expect($funcoes->ligarAsDeTelaAoAbrir($this->biz->id))->toBe(0);
    // Empresa sem o pacote não chega a abrir.
    $this->comPacote = [$this->biz->id];
    $abrir($this->usuarioComPermissoes(['comvis.orcamento.view'], $this->outra), $this->outra)->assertForbidden();
    expect(($this->ligadas)($this->biz->id))->toBe([])->and(($this->ligadas)($this->outra->id))->toBe([]);

    // Quem trabalha na empresa abre o orçamento: entram as só de tela, nenhuma das que agem sozinhas, e a vizinha fica como estava.
    $abrir($this->usuarioComPermissoes(['comvis.orcamento.view'], $this->biz), $this->biz)->assertOk();
    expect(($this->ligadas)($this->biz->id))->toEqualCanonicalizing(RecursosDaGrafica::SO_TELAS)
        ->and(($this->ligadas)($this->outra->id))->toBe([]);

    // Com todas ligadas juntas, cada tela do módulo abre. "Dia da equipe" segue fora: Equipe de rua é escolha da gráfica.
    $tudo = $this->usuarioComPermissoes(['comvis.orcamento.view', 'comvis.orcamento.create', 'comvis.os.view', 'comvis.os.update_status', 'comvis.material.manage', 'comvis.apontamento.create', 'comvis.campo'], $this->biz);
    $telas = ['', '/materiais', '/ordens', '/painel', '/agenda', '/visitas', '/manutencao', '/atencao', '/frota', '/rede', '/pontos', '/robo', '/terceirizados'];
    expect(array_map(fn (string $tela) => $abrir($tudo, $this->biz, $tela)->getStatusCode(), array_combine($telas, $telas)))->toBe(array_fill_keys($telas, 200));
    $abrir($tudo, $this->biz, '/dia')->assertNotFound();

    // Desligou em Materiais: abrir de novo, pelo orçamento ou por Materiais, não religa.
    $this->actingAs($tudo)->withSession(['user.business_id' => $this->biz->id, 'business.id' => $this->biz->id, 'user.id' => $tudo->id])
        ->putJson('/comunicacao-visual/api/recursos/terceirizados', ['ligado' => false])->assertOk();
    $abrir($tudo, $this->biz)->assertOk();
    $abrir($tudo, $this->biz, '/materiais')->assertOk();
    $abrir($tudo, $this->biz, '/terceirizados')->assertNotFound();
    expect(($this->ligadas)($this->biz->id))->toHaveCount(count(RecursosDaGrafica::SO_TELAS) - 1)->not->toContain('terceirizados')
        ->and($funcoes->ligarAsDeTela($this->biz->id))->toBe(0);

    // A tela Materiais também liga, na empresa que ainda não tinha escolhido nada.
    $this->comPacote = [$this->biz->id, $this->outra->id];
    $abrir($this->usuarioComPermissoes(['comvis.material.manage'], $this->outra), $this->outra, '/materiais')->assertOk();
    expect(($this->ligadas)($this->outra->id))->toEqualCanonicalizing(RecursosDaGrafica::SO_TELAS);
});

// @covers-us US-COMVIS-088
it('UC-CVMUD-23 cada função está numa lista só: só de tela, ou escolha da gráfica com o que ela muda sozinha', function () {
    [$telas, $escolha] = [RecursosDaGrafica::SO_TELAS, RecursosDaGrafica::ESCOLHA_DA_GRAFICA];
    expect([...$telas, ...array_keys($escolha)])->toEqualCanonicalizing(array_keys(RecursosDaGrafica::CATALOGO))
        ->and(array_values(array_intersect($telas, [...RecursosDaGrafica::SO_ADMINISTRADOR, 'aviso_pronto'])))->toBe([]) // venda no financeiro e mensagem ao cliente nunca entram sozinhas
        ->and(array_keys(array_filter($escolha, fn (string $motivo) => mb_strlen($motivo) < 30)))->toBe([]);
});

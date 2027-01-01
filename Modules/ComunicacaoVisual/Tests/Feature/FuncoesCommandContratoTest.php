<?php
// @covers-us US-COMVIS-024
// @covers-us US-COMVIS-089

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
 * ligadas em quem tem o pacote e nunca escolheu (UC-CVMUD-20..23 e 27).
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
    // Banco reaproveitado já traz o que as migrações ligaram nestas empresas; cada caso parte do zero e a transação devolve.
    DB::table('comvis_recursos')->whereIn('business_id', [$this->biz->id, $this->outra->id])->delete();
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
})->with([['aviso_pronto,terceiros', true], ['aviso_instalacao', true], ['inventada', true], ['terceiros', false]]);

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

// @covers-us US-COMVIS-089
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

// @covers-us US-COMVIS-089
it('UC-CVMUD-22 a empresa que recebe o pacote depois abre o módulo com as funções ligadas, e as telas abrem com todas juntas', function () {
    DB::table('comvis_recursos')->whereIn('business_id', [$this->biz->id, $this->outra->id])->delete();
    config(['inertia.ssr.enabled' => false]);
    $funcoes = app(RecursosDaGrafica::class);
    $abrir = fn (\App\User $quem, $empresa, string $tela = '') => $this->actingAs($quem)
        ->withSession(['user.business_id' => $empresa->id, 'business.id' => $empresa->id, 'user.id' => $quem->id])->get("/comunicacao-visual{$tela}");

    // Quem não é da empresa não liga nada nela: o administrador do sistema passa no pacote de qualquer uma.
    $this->actingAs($this->usuarioComPermissoes(['superadmin'], $this->biz));
    expect($funcoes->ligarPorPadraoAoAbrir($this->biz->id))->toBe(0);
    $this->actingAs($this->usuarioComPermissoes(['comvis.orcamento.view'], $this->outra));
    expect($funcoes->ligarPorPadraoAoAbrir($this->biz->id))->toBe(0);
    // Empresa sem o pacote não chega a abrir.
    $this->comPacote = [$this->biz->id];
    $abrir($this->usuarioComPermissoes(['comvis.orcamento.view'], $this->outra), $this->outra)->assertForbidden();
    expect(($this->ligadas)($this->biz->id))->toBe([])->and(($this->ligadas)($this->outra->id))->toBe([]);

    // Quem trabalha na empresa abre o orçamento: entram todas, as só de tela e as que agem sozinhas, e a vizinha fica como estava.
    $todas = array_values(array_diff(array_keys(RecursosDaGrafica::CATALOGO), RecursosDaGrafica::NASCEM_DESLIGADAS));
    $abrir($this->usuarioComPermissoes(['comvis.orcamento.view'], $this->biz), $this->biz)->assertOk();
    expect(($this->ligadas)($this->biz->id))->toEqualCanonicalizing($todas)
        ->and(($this->ligadas)($this->outra->id))->toBe([]);

    // Com todas ligadas juntas, cada tela do módulo abre, até a do dia da equipe de rua.
    $tudo = $this->usuarioComPermissoes(['comvis.orcamento.view', 'comvis.orcamento.create', 'comvis.os.view', 'comvis.os.update_status', 'comvis.material.manage', 'comvis.apontamento.create', 'comvis.campo'], $this->biz);
    $telas = ['', '/materiais', '/ordens', '/painel', '/agenda', '/visitas', '/manutencao', '/atencao', '/frota', '/rede', '/pontos', '/robo', '/terceirizados', '/dia'];
    expect(array_map(fn (string $tela) => $abrir($tudo, $this->biz, $tela)->getStatusCode(), array_combine($telas, $telas)))->toBe(array_fill_keys($telas, 200));

    // Desligou em Materiais: abrir de novo, pelo orçamento ou por Materiais, não religa.
    $this->actingAs($tudo)->withSession(['user.business_id' => $this->biz->id, 'business.id' => $this->biz->id, 'user.id' => $tudo->id])
        ->putJson('/comunicacao-visual/api/recursos/terceirizados', ['ligado' => false])->assertOk();
    $abrir($tudo, $this->biz)->assertOk();
    $abrir($tudo, $this->biz, '/materiais')->assertOk();
    $abrir($tudo, $this->biz, '/terceirizados')->assertNotFound();
    expect(($this->ligadas)($this->biz->id))->toHaveCount(count($todas) - 1)->not->toContain('terceirizados')
        ->and($funcoes->ligarPorPadrao($this->biz->id))->toBe(0);

    // A tela Materiais também liga, na empresa que ainda não tinha escolhido nada.
    $this->comPacote = [$this->biz->id, $this->outra->id];
    $abrir($this->usuarioComPermissoes(['comvis.material.manage'], $this->outra), $this->outra, '/materiais')->assertOk();
    expect(($this->ligadas)($this->outra->id))->toEqualCanonicalizing($todas);
});

// @covers-us US-COMVIS-089
it('UC-CVMUD-23 cada função está numa lista só, só de tela ou das que agem sozinhas, e cada publicação liga a sua', function () {
    [$telas, $sozinhas] = [RecursosDaGrafica::SO_TELAS, RecursosDaGrafica::AGEM_SOZINHAS];
    $publicada = function (string $arquivo): array {
        preg_match('/FUNCOES = \\[(.*?)\\];/s', (string) file_get_contents(base_path("Modules/ComunicacaoVisual/Database/Migrations/{$arquivo}")), $m);
        preg_match_all("/'([a-z_]+)'/", $m[1] ?? '', $chaves);

        return $chaves[1];
    };
    expect([...$telas, ...array_keys($sozinhas), ...RecursosDaGrafica::NASCEM_DESLIGADAS])->toEqualCanonicalizing(array_keys(RecursosDaGrafica::CATALOGO))
        ->and(array_values(array_intersect($telas, [...RecursosDaGrafica::SO_ADMINISTRADOR, 'aviso_pronto', 'aviso_instalacao'])))->toBe([]) // a venda da OS e a mensagem ao cliente são das que agem sozinhas
        ->and(array_keys(array_filter($sozinhas, fn (string $motivo) => mb_strlen($motivo) < 30)))->toBe([]) // cada uma diz o que muda
        ->and($publicada('2026_12_30_100000_ligar_as_funcoes_so_de_tela.php'))->toEqualCanonicalizing($telas)
        ->and([...$publicada('2026_12_30_110000_ligar_as_funcoes_que_agem_sozinhas.php'), ...$publicada('2026_12_31_100000_ligar_o_aviso_da_instalacao.php')])->toEqualCanonicalizing(array_keys($sozinhas));
});

// @covers-us US-COMVIS-089
it('UC-CVMUD-27 a publicação liga as funções que agem sozinhas em quem tem o pacote e nunca escolheu, respeita quem escolheu e se desfaz', function () {
    DB::table('comvis_recursos')->whereIn('business_id', [$this->biz->id, $this->outra->id])->delete();
    $funcoes = app(RecursosDaGrafica::class);
    $sozinhas = array_keys(RecursosDaGrafica::AGEM_SOZINHAS);
    $funcoes->definir($this->biz->id, 'aviso_pronto', false, null); // escolheu ficar sem
    $funcoes->definir($this->biz->id, 'terceiros', true, null); // escolheu uma das só de tela
    $migration = require base_path('Modules/ComunicacaoVisual/Database/Migrations/2026_12_30_110000_ligar_as_funcoes_que_agem_sozinhas.php');

    $this->comPacote = [$this->biz->id];
    $migration->up();
    $migration->up(); // rodar de novo não muda nada
    $ligadas = ($this->ligadas)($this->biz->id);
    expect($ligadas)->toHaveCount(17) // 16 que agem sozinhas, sem "aviso_pronto", mais a que a empresa ligou
        ->and(array_values(array_diff($ligadas, $sozinhas)))->toBe(['terceiros'])
        ->and($ligadas)->toContain('faturar_os')->toContain('baixa_estoque')->not->toContain('aviso_pronto')
        ->and(($this->ligadas)($this->outra->id))->toBe([]); // sem o pacote
    // A venda da OS vale a partir da publicação: a OS entregue antes segue lançada à mão.
    expect(Modules\ComunicacaoVisual\Services\OsViraVenda::ligado($this->biz->id))->toBeTrue()
        ->and(Modules\ComunicacaoVisual\Services\OsViraVenda::ligado($this->outra->id))->toBeFalse();

    $quem = $this->usuarioComPermissoes(['comvis.material.manage'], $this->biz);
    $funcoes->definir($this->biz->id, 'limite_cliente', false, $quem->id); // desliga na tela
    $funcoes->definir($this->biz->id, 'pendencias', false, $quem->id); // desliga e liga de novo: passou a ser escolha dela
    $funcoes->definir($this->biz->id, 'pendencias', true, $quem->id);
    $funcoes->ajustar($this->biz->id, 'liberar_producao', ['sinal_pct' => 30.0]); // ajustou: também é dela
    $migration->up();
    expect(($this->ligadas)($this->biz->id))->toHaveCount(16)->not->toContain('limite_cliente');

    $migration->down(); // tira só o que a publicação ligou e ninguém mexeu
    expect(($this->ligadas)($this->biz->id))->toEqualCanonicalizing(['terceiros', 'pendencias', 'liberar_producao'])
        ->and(DB::table('comvis_recursos')->where('business_id', $this->biz->id)->whereIn('recurso', ['aviso_pronto', 'limite_cliente'])->where('ligado', false)->count())->toBe(2)
        ->and(DB::table('comvis_recursos')->where('business_id', $this->biz->id)->count())->toBe(5); // as outras voltam a nunca escolhidas
});

// @covers-us US-COMVIS-090
it('UC-CVMUD-29 o aviso da instalação nasce ligado em quem tem o pacote, e desligado em quem já não manda o aviso de pronto', function () {
    DB::table('comvis_recursos')->whereIn('business_id', [$this->biz->id, $this->outra->id])->delete();
    app(RecursosDaGrafica::class)->definir($this->outra->id, 'aviso_pronto', false, null);
    $migration = require base_path('Modules/ComunicacaoVisual/Database/Migrations/2026_12_31_100000_ligar_o_aviso_da_instalacao.php');
    $this->comPacote = [$this->biz->id];
    $migration->up();
    $migration->up();
    $gravado = fn (int $biz) => DB::table('comvis_recursos')->where('business_id', $biz)->where('recurso', 'aviso_instalacao')->pluck('ligado')->map(fn ($l) => (bool) $l)->all();
    expect($gravado($this->biz->id))->toBe([true])->and($gravado($this->outra->id))->toBe([false]);
    app(RecursosDaGrafica::class)->ligarPorPadrao($this->outra->id); // abrir o módulo não religa
    expect($gravado($this->outra->id))->toBe([false]);
});

it('UC-CVMUD-30 função nova que nasce desligada não liga sozinha em ninguém, e liga quando alguém escolhe', function () {
    DB::table('comvis_recursos')->where('business_id', $this->biz->id)->delete();
    $funcoes = app(RecursosDaGrafica::class);

    expect($funcoes->ligarPorPadrao($this->biz->id))->toBeGreaterThan(50);
    foreach (RecursosDaGrafica::NASCEM_DESLIGADAS as $f) {
        expect($funcoes->ligado($this->biz->id, $f))->toBeFalse("{$f} ligou sozinha");
    }
    expect(Artisan::call('comunicacao-visual:funcoes', ['empresas' => (string) $this->biz->id, '--ligar' => 'ordem_de_entrega']))->toBe(0)
        ->and($funcoes->ligado($this->biz->id, 'ordem_de_entrega'))->toBeTrue()
        ->and($funcoes->ligado($this->outra->id, 'ordem_de_entrega'))->toBeFalse();
});

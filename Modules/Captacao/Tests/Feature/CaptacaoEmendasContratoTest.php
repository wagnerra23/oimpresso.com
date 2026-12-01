<?php

declare(strict_types=1);
// @covers-us US-CAPT-006
// Cobre UC-CAPTE-00..06 (Emendas.casos.md), em Modules/Captacao/Resources/js/Pages/Captacao/.

use App\Facades\Menu;
use App\Services\LegacyMenuAdapter;
use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Captacao\Entities\Emenda;
use Modules\Captacao\Entities\EmendaPendencia;
use Modules\Captacao\Entities\Projeto;
use Modules\Captacao\Http\Controllers\DataController;
use Modules\Captacao\Services\CaptacaoAcesso;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Emendas parlamentares até o pagamento (US-CAPT-006 · ADR 0452, lote C2). Tenant 98 contra o 99
 * (ADR 0358). Deputado, números, CNPJ e valores são fictícios.
 *
 * ⚠️ SKIP em SQLite: schema UltimatePOS (LC-13). A lane é verticais-pest (MySQL).
 */

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('captacao_emendas')) {
        $this->markTestSkipped('Exige MySQL com as migrations do Modules/Captacao (ADR 0358).');
    }
    $this->t98 = $this->seededTenant();
    $this->t99 = $this->seededSupportClientTenant();
    $this->b98 = (int) $this->t98->id;
    $this->b99 = (int) $this->t99->id;

    $fake = Mockery::mock(ModuleUtil::class)->makePartial();
    $fake->shouldReceive('hasThePermissionInSubscription')
        ->andReturnUsing(fn ($biz, $perm) => $perm === CaptacaoAcesso::PACOTE && in_array((int) $biz, [$this->b98, $this->b99], true));
    app()->instance(ModuleUtil::class, $fake);

    $this->editor98 = $this->usuarioComPermissoes([CaptacaoAcesso::PERMISSAO, CaptacaoAcesso::PERMISSAO_EDITAR], $this->t98);
    $this->leitor98 = $this->usuarioComPermissoes([CaptacaoAcesso::PERMISSAO], $this->t98);
    $this->editor99 = $this->usuarioComPermissoes([CaptacaoAcesso::PERMISSAO, CaptacaoAcesso::PERMISSAO_EDITAR], $this->t99);
});

function capt6Como($t, $user): void
{
    $t->actingAs($user);
    session(['user.business_id' => (int) $user->business_id]);
}

/** Lista deferida da tela, como o cliente Inertia pede (partial reload). */
function capt6Lista($t, string $url = '/captacao/emendas'): array
{
    $versao = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
    $r = $t->withHeaders([
        'X-Inertia' => 'true',
        'X-Inertia-Version' => (string) $versao,
        'X-Requested-With' => 'XMLHttpRequest',
        'X-Inertia-Partial-Component' => 'Captacao/Emendas',
        'X-Inertia-Partial-Data' => 'emendas',
    ])->get($url);
    $r->assertOk();

    return (array) $r->json('props.emendas');
}

function capt6Emenda(int $biz, string $situacao = 'indicada'): Emenda
{
    // SUPERADMIN: fixture grava na empresa do teste; o escopo é provado nos asserts.
    return Emenda::withoutGlobalScopes()->create([
        'business_id' => $biz, 'numero' => (string) random_int(1000, 999999), 'ano' => 2026,
        'deputado_nome' => 'Deputado Fixture', 'beneficiaria_tipo' => 'entidade', 'beneficiaria_nome' => 'Associação Fixture',
        'valor_indicado' => 50000, 'situacao' => $situacao, 'situacao_desde' => '2026-03-01',
    ]);
}

/** CNPJ fictício gerado por chamada, com dígitos verificadores certos (nunca literal no repo). */
function capt6Cnpj(bool $digitoErrado = false): string
{
    $n = array_map('intval', str_split(str_pad((string) random_int(10000000, 99999999), 8, '0', STR_PAD_LEFT).'0001'));
    foreach ([[5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2], [6, 5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2]] as $pesos) {
        $soma = 0;
        foreach ($pesos as $i => $peso) {
            $soma += $n[$i] * $peso;
        }
        $resto = $soma % 11;
        $n[] = $resto < 2 ? 0 : 11 - $resto;
    }
    if ($digitoErrado) {
        $n[13] = ($n[13] + 1) % 10;
    }
    $d = implode('', $n);

    return substr($d, 0, 2).'.'.substr($d, 2, 3).'.'.substr($d, 5, 3).'/'.substr($d, 8, 4).'-'.substr($d, 12, 2);
}

/** @return array<string, mixed> */
function capt6Dados(array $extra = []): array
{
    return $extra + [
        'numero' => (string) random_int(1000, 999999), 'ano' => 2026, 'deputado_nome' => 'Deputado Fixture',
        'deputado_partido' => 'PFX', 'indicada_em' => '2026-04-10', 'objeto' => 'Atendimento multiprofissional',
        'beneficiaria_tipo' => 'entidade', 'beneficiaria_nome' => 'Associação Fixture', 'valor_indicado' => 80000,
    ];
}

it('UC-CAPTE-00 · o dropdown "Captação" leva às emendas, e sem o pacote o item some e a rota responde 403', function () {
    capt6Como($this, $this->leitor98);
    Menu::create('admin-sidebar-menu', fn ($m) => $m);
    (new DataController())->modifyAdminMenu();
    expect((string) json_encode((new LegacyMenuAdapter())->build(), JSON_UNESCAPED_SLASHES))->toContain('/captacao/emendas');

    $fake = Mockery::mock(ModuleUtil::class)->makePartial();
    $fake->shouldReceive('hasThePermissionInSubscription')->andReturn(false);
    app()->instance(ModuleUtil::class, $fake);
    Menu::create('admin-sidebar-menu', fn ($m) => $m);
    (new DataController())->modifyAdminMenu();
    expect((string) json_encode((new LegacyMenuAdapter())->build(), JSON_UNESCAPED_SLASHES))->not->toContain('/captacao/emendas');
    $this->get('/captacao/emendas')->assertForbidden();
});

it('UC-CAPTE-01 · cadastra a emenda, que nasce indicada hoje na empresa da sessão; número repetido no mesmo ano é recusado', function () {
    capt6Como($this, $this->editor98);
    $dados = capt6Dados(['business_id' => $this->b99, 'situacao' => 'paga']);

    $this->post('/captacao/emendas', $dados)->assertSessionHasNoErrors()->assertRedirect('/captacao/emendas');
    $e = Emenda::query()->where('numero', $dados['numero'])->firstOrFail();
    expect((int) $e->business_id)->toBe($this->b98)
        ->and($e->situacao)->toBe('indicada')
        ->and($e->situacao_desde?->toDateString())->toBe(now()->toDateString())
        ->and($e->beneficiaria_cnpj)->toBeNull();

    $linha = collect(capt6Lista($this))->firstWhere('id', (int) $e->id);
    expect($linha['deputado_nome'])->toBe('Deputado Fixture')
        ->and($linha['valor_indicado'])->toEqual(80000.0)
        ->and(is_string($linha['valor_indicado']))->toBeFalse()
        ->and($linha['valor_pago'])->toBeNull();

    $this->post('/captacao/emendas', capt6Dados(['numero' => $dados['numero']]))->assertSessionHasErrors('numero');
    $this->post('/captacao/emendas', capt6Dados(['numero' => $dados['numero'], 'ano' => 2027]))->assertSessionHasNoErrors();
});

it('UC-CAPTE-02 · CNPJ com dígito errado, tipo de beneficiária fora da lista, valor zero e projeto de outra empresa são recusados', function () {
    $p99 = Projeto::withoutGlobalScopes()->create([ // SUPERADMIN: fixture na 99
        'business_id' => $this->b99, 'titulo' => 'Projeto da 99 '.uniqid(), 'proponente_nome' => 'X', 'tipo' => 'outro', 'situacao' => 'ideia',
    ]);
    capt6Como($this, $this->editor98);

    $this->post('/captacao/emendas', capt6Dados(['beneficiaria_cnpj' => capt6Cnpj(true)]))->assertSessionHasErrors('beneficiaria_cnpj');
    $this->post('/captacao/emendas', capt6Dados(['beneficiaria_tipo' => 'estado']))->assertSessionHasErrors('beneficiaria_tipo');
    $this->post('/captacao/emendas', capt6Dados(['valor_indicado' => 0]))->assertSessionHasErrors('valor_indicado');
    $this->post('/captacao/emendas', capt6Dados(['projeto_id' => $p99->id]))->assertSessionHasErrors('projeto_id');

    $cnpj = capt6Cnpj();
    $dados = capt6Dados(['beneficiaria_tipo' => 'municipio', 'beneficiaria_nome' => 'Município Fixture', 'beneficiaria_cnpj' => $cnpj]);
    $this->post('/captacao/emendas', $dados)->assertSessionHasNoErrors();
    expect(Emenda::query()->where('numero', $dados['numero'])->value('beneficiaria_cnpj'))->toBe($cnpj);
});
it('UC-CAPTE-03 · situação: SIGEF pede o número, paga pede o valor; mudar grava a data, repetir não mexe, fora da lista é recusado', function () {
    $e = capt6Emenda($this->b98);
    capt6Como($this, $this->editor98);
    $url = "/captacao/emendas/{$e->id}/situacao";

    $this->post($url, ['situacao' => 'cadastrada_sigef'])->assertSessionHasErrors('sigef_numero');
    expect($e->refresh()->situacao)->toBe('indicada');
    $this->post($url, ['situacao' => 'cadastrada_sigef', 'sigef_numero' => 'SIGEF-FX-01', 'sigef_cadastrada_em' => '2026-05-02'])->assertSessionHasNoErrors();
    $e->refresh();
    expect($e->situacao)->toBe('cadastrada_sigef')
        ->and($e->sigef_numero)->toBe('SIGEF-FX-01')
        ->and($e->sigef_cadastrada_em?->toDateString())->toBe('2026-05-02')
        ->and($e->situacao_desde?->toDateString())->toBe(now()->toDateString());

    DB::table('captacao_emendas')->where('id', $e->id)->update(['situacao_desde' => '2026-05-03']);
    $this->post($url, ['situacao' => 'cadastrada_sigef'])->assertSessionHasNoErrors();
    expect($e->refresh()->situacao_desde?->toDateString())->toBe('2026-05-03');

    $this->post($url, ['situacao' => 'empenhada'])->assertSessionHasNoErrors();
    $this->post($url, ['situacao' => 'paga'])->assertSessionHasErrors('valor_pago');
    expect($e->refresh()->situacao)->toBe('empenhada');
    $this->post($url, ['situacao' => 'paga', 'valor_pago' => 79500.25])->assertSessionHasNoErrors();
    $e->refresh();
    expect($e->situacao)->toBe('paga')->and((float) $e->valor_pago)->toEqual(79500.25);

    $this->post($url, ['situacao' => 'arquivada'])->assertSessionHasErrors('situacao');
    expect($e->refresh()->situacao)->toBe('paga');
});

it('UC-CAPTE-04 · pendência do SIGEF põe a emenda em análise como "com pendência", aparece com prazo e é resolvida sem ser apagada', function () {
    $e = capt6Emenda($this->b98, 'em_analise');
    capt6Como($this, $this->editor98);

    $this->post("/captacao/emendas/{$e->id}/pendencias", [])->assertSessionHasErrors('descricao');
    $this->post("/captacao/emendas/{$e->id}/pendencias", ['descricao' => 'Certidão negativa vencida', 'prazo' => '2026-12-20'])->assertSessionHasNoErrors();
    $e->refresh();
    expect($e->situacao)->toBe('com_pendencia')->and($e->situacao_desde?->toDateString())->toBe(now()->toDateString());

    $linha = collect(capt6Lista($this))->firstWhere('id', (int) $e->id);
    expect($linha['pendencias'])->toHaveCount(1)
        ->and($linha['pendencias'][0]['descricao'])->toBe('Certidão negativa vencida')
        ->and($linha['pendencias'][0]['prazo'])->toBe('2026-12-20')
        ->and($linha['pendencias'][0]['resolvida_em'])->toBeNull();

    $pid = (int) $linha['pendencias'][0]['id'];
    $this->post("/captacao/emendas/{$e->id}/pendencias/{$pid}/resolver")->assertSessionHasNoErrors();
    $p = EmendaPendencia::query()->findOrFail($pid);
    expect($p->resolvida_em?->toDateString())->toBe(now()->toDateString());

    DB::table('captacao_emenda_pendencias')->where('id', $pid)->update(['resolvida_em' => '2026-11-30']);
    $this->post("/captacao/emendas/{$e->id}/pendencias/{$pid}/resolver")->assertSessionHasNoErrors();
    expect($p->refresh()->resolvida_em?->toDateString())->toBe('2026-11-30');
    expect(fn () => $p->delete())->toThrow(LogicException::class);

    // Fora da fase de cadastro/análise, a pendência é registrada sem mexer na situação.
    $paga = capt6Emenda($this->b98, 'paga');
    $this->post("/captacao/emendas/{$paga->id}/pendencias", ['descricao' => 'Relatório de execução'])->assertSessionHasNoErrors();
    expect($paga->refresh()->situacao)->toBe('paga');
});

it('UC-CAPTE-05 · a 99 não vê emenda da 98 e editar, mudar situação, registrar e resolver pendência respondem 404', function () {
    $e98 = capt6Emenda($this->b98, 'em_analise');
    // SUPERADMIN: fixture.
    $pend98 = EmendaPendencia::withoutGlobalScopes()->create(['business_id' => $this->b98, 'emenda_id' => $e98->id, 'descricao' => 'Pendência da 98']);
    $e99 = capt6Emenda($this->b99, 'em_analise');
    capt6Como($this, $this->editor99);

    expect(collect(capt6Lista($this))->pluck('id')->all())->not->toContain((int) $e98->id);
    $this->put("/captacao/emendas/{$e98->id}", capt6Dados())->assertNotFound();
    $this->post("/captacao/emendas/{$e98->id}/situacao", ['situacao' => 'cancelada'])->assertNotFound();
    $this->post("/captacao/emendas/{$e98->id}/pendencias", ['descricao' => 'Invasão'])->assertNotFound();
    $this->post("/captacao/emendas/{$e98->id}/pendencias/{$pend98->id}/resolver")->assertNotFound();
    // Pendência da 98 pendurada numa emenda da própria 99: também 404.
    $this->post("/captacao/emendas/{$e99->id}/pendencias/{$pend98->id}/resolver")->assertNotFound();

    // SUPERADMIN: conferência direta no banco de que nada mudou.
    $lida = Emenda::withoutGlobalScopes()->find($e98->id);
    expect($lida->situacao)->toBe('em_analise')->and($lida->deputado_nome)->toBe('Deputado Fixture')
        ->and(EmendaPendencia::withoutGlobalScopes()->where('emenda_id', $e98->id)->count())->toBe(1)
        ->and(EmendaPendencia::withoutGlobalScopes()->find($pend98->id)->resolvida_em)->toBeNull();
});

it('UC-CAPTE-06 · quem só tem acesso vê a lista; cadastrar, editar, mudar situação e pendências respondem 403', function () {
    $e = capt6Emenda($this->b98, 'em_analise');
    // SUPERADMIN: fixture.
    $p = EmendaPendencia::withoutGlobalScopes()->create(['business_id' => $this->b98, 'emenda_id' => $e->id, 'descricao' => 'Pendência fixture']);
    capt6Como($this, $this->leitor98);

    expect(collect(capt6Lista($this))->pluck('id')->all())->toContain((int) $e->id);
    $this->post('/captacao/emendas', capt6Dados())->assertForbidden();
    $this->put("/captacao/emendas/{$e->id}", capt6Dados())->assertForbidden();
    $this->post("/captacao/emendas/{$e->id}/situacao", ['situacao' => 'aprovada'])->assertForbidden();
    $this->post("/captacao/emendas/{$e->id}/pendencias", ['descricao' => 'Sem permissão'])->assertForbidden();
    $this->post("/captacao/emendas/{$e->id}/pendencias/{$p->id}/resolver")->assertForbidden();
});
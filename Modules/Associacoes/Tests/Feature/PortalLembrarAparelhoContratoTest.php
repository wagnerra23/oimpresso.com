<?php

declare(strict_types=1);
// @covers-us US-ASSOC-005

use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Associacoes\Entities\Associacao;
use Modules\Associacoes\Entities\Associada;
use Modules\Associacoes\Entities\ConsentimentoAssociada;
use Modules\Associacoes\Services\AssociacoesAcesso;
use Modules\Associacoes\Services\LinkDoAppDaAssociada;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * "Lembrar este aparelho" para a área da associada — `/associacoes/m/{token}` (UC-AMB-20, UC-AMB-21).
 * Contrato em `Modules/Associacoes/Resources/js/Pages/Associacoes/Public/Membro.casos.md`.
 *
 * Desde 2026-12-05 a área abre só com o link do app do paciente ([W]: "pode remover o link antigo"), e o
 * "lembrar este aparelho" é o do app (UC-FPP-22/23): cookie httpOnly cifrado no caminho `/paciente`, só o
 * sha256 em `fisio_portal_devices`, amarrado à linha do link. Como o cookie só vai para `/paciente`, o
 * aparelho lembrado abre a área passando pelo app (que aceita o aparelho e marca a sessão); é esse o
 * caminho que o navegador faz, e é o que estes testes reproduzem.
 *
 * "Aparelho novo" = sessão vazia e sem cookie. Tenants 98 × 99 (ADR 0358).
 *
 * ⚠️ SKIP em SQLite: schema UltimatePOS (LC-13). A lane é verticais-pest (MySQL).
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite'
        || ! Schema::hasTable('np_pacientes') || ! Schema::hasTable('fisio_portal_tokens') || ! Schema::hasTable('fisio_portal_devices')) {
        $this->markTestSkipped('Exige MySQL com as migrations do Associacoes, NucleoPaciente e Fisio (ADR 0358).');
    }
    Carbon::setTestNow('2026-12-04 10:00:00');
    $this->b98 = (int) $this->seededTenant()->id;
    $this->b99 = (int) $this->seededSupportClientTenant()->id;

    $fake = Mockery::mock(ModuleUtil::class)->makePartial();
    $fake->shouldReceive('hasThePermissionInSubscription')
        ->andReturnUsing(fn ($biz, $perm) => $perm === AssociacoesAcesso::PACOTE && in_array((int) $biz, [$this->b98, $this->b99], true));
    app()->instance(ModuleUtil::class, $fake);

    $this->u98 = $this->usuarioComPermissoes([AssociacoesAcesso::PERMISSAO, AssociacoesAcesso::PERMISSAO_EDITAR], $this->seededTenant());
    $this->a98 = palaAssociada($this->b98, (int) $this->u98->id);
    $this->servico = app(LinkDoAppDaAssociada::class);
    $this->g = $this->servico->emitir($this->a98);
});

afterEach(fn () => Carbon::setTestNow());

/** Associação + associada (contato fictício) + consentimento `associada` no business dado. */
function palaAssociada(int $biz, int $userId): Associada
{
    // SUPERADMIN: fixture grava na empresa do teste; o isolamento é provado nos asserts.
    $assoc = Associacao::withoutGlobalScopes()->create(['business_id' => $biz, 'nome' => 'Associação Fixture '.uniqid(), 'cidade' => 'Cidade Fixture']);
    $contato = (int) DB::table('contacts')->insertGetId([
        'business_id' => $biz, 'type' => 'customer', 'name' => 'Associada Fixture '.uniqid(),
        'mobile' => '48999990000', 'contact_status' => 'active', 'created_by' => $userId,
        'created_at' => now(), 'updated_at' => now(),
    ]);
    // SUPERADMIN: idem.
    $a = Associada::withoutGlobalScopes()->create([
        'business_id' => $biz, 'associacao_id' => $assoc->id, 'contact_id' => $contato, 'entrou_em' => now()->subYear()->toDateString(),
    ]);
    // SUPERADMIN: idem.
    ConsentimentoAssociada::withoutGlobalScopes()->create([
        'business_id' => $biz, 'associada_id' => $a->id, 'finalidade' => 'associada',
        'versao' => (string) config('associacoes.consentimento_versoes.associada'), 'concedido_em' => now(), 'canal' => 'cadastro',
    ]);

    // SUPERADMIN: recarrega com a situação default do banco.
    return Associada::withoutGlobalScopes()->findOrFail($a->id);
}

/** Linha do link do app (`fisio_portal_tokens`) deste token. */
function palaLinha(int $biz, string $token): int
{
    // SUPERADMIN: leitura da linha da fixture, na empresa do teste.
    return (int) DB::table('fisio_portal_tokens')->where('business_id', $biz)->where('token_hash', hash('sha256', $token))->value('id');
}

/** Entra com o PIN do app; devolve o segredo (decifrado) do cookie de aparelho, se houver. */
function palaEntrar($t, array $g, int $linha, bool $lembrar): ?string
{
    $r = $t->postJson('/paciente/'.$g['token'].'/pin', ['pin' => $g['pin'], 'lembrar' => $lembrar])->assertOk();

    return $r->getCookie('fisio_aparelho_'.$linha)?->getValue();
}

/**
 * APARELHO NOVO (sessão vazia) abrindo o link: primeiro o app, levando só o cookie dado (o cookie é do
 * caminho `/paciente`), depois a área na MESMA sessão, sem cookie. Devolve o que a área faz:
 * 'dados' (abriu) · 'app' (levou ao app, PIN pendente) · null (link inválido).
 */
function palaArea($t, string $token, array $cookies = []): ?string
{
    session()->flush();
    (fn () => $this->defaultCookies = [])->call($t);
    $versao = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
    $cab = ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest', 'X-Inertia-Version' => (string) $versao];
    $t->withCookies($cookies)->get('/paciente/'.$token, $cab)->assertOk();
    (fn () => $this->defaultCookies = [])->call($t);

    $r = $t->get('/associacoes/m/'.$token, $cab);
    if ($r->isRedirect()) {
        expect($r->headers->get('Location'))->toEndWith('/paciente/'.$token);

        return 'app';
    }
    $r->assertOk();

    return $r->json('props.erro') === 'link_invalido' ? null : $r->json('props.etapa');
}

it('UC-AMB-20 · "lembrar este aparelho" (o do app) dispensa o PIN no mesmo aparelho; o banco guarda só o hash', function () {
    $linha = palaLinha($this->b98, $this->g['token']);
    expect(palaArea($this, $this->g['token']))->toBe('app');

    $segredo = palaEntrar($this, $this->g, $linha, true);
    expect($segredo)->toBeString()->toMatch('/^[a-f0-9]{64}$/');

    $dev = DB::table('fisio_portal_devices')->where('token_id', $linha)->first();
    expect($dev)->not->toBeNull()
        ->and((int) $dev->business_id)->toBe($this->b98)
        ->and($dev->device_hash)->toBe(hash('sha256', (string) $segredo))
        ->and(Carbon::parse($dev->remembered_until)->toDateString())
        ->toBe(now()->addDays((int) config('nucleopaciente.portal.lembrar_aparelho_dias', config('fisio.portal.lembrar_aparelho_dias', 30)))->toDateString());

    expect(palaArea($this, $this->g['token'], ['fisio_aparelho_'.$linha => (string) $segredo]))->toBe('dados');

    // Controle negativo: aparelho novo sem cookie volta ao PIN; cookie forjado também.
    expect(palaArea($this, $this->g['token']))->toBe('app')
        ->and(palaArea($this, $this->g['token'], ['fisio_aparelho_'.$linha => str_repeat('a', 64)]))->toBe('app');

    // Passado o prazo, o PIN volta (o aparelho nunca vale mais que o prazo).
    config(['nucleopaciente.portal.lembrar_aparelho_dias' => 10]);
    $novoSegredo = (string) palaEntrar($this, $this->g, $linha, true);
    Carbon::setTestNow('2026-12-15 10:00:00');
    expect(palaArea($this, $this->g['token'], ['fisio_aparelho_'.$linha => $novoSegredo]))->toBe('app');
});

it('UC-AMB-20 · sem marcar "lembrar", nenhum aparelho é gravado e o PIN volta no aparelho novo', function () {
    $linha = palaLinha($this->b98, $this->g['token']);
    expect(palaEntrar($this, $this->g, $linha, false))->toBeNull()
        ->and(DB::table('fisio_portal_devices')->where('token_id', $linha)->count())->toBe(0)
        ->and(palaArea($this, $this->g['token']))->toBe('app');
});

it('UC-AMB-21 · revogar o link ou gerar outro derruba o aparelho lembrado', function () {
    $linha = palaLinha($this->b98, $this->g['token']);
    $segredo = (string) palaEntrar($this, $this->g, $linha, true);
    expect(palaArea($this, $this->g['token'], ['fisio_aparelho_'.$linha => $segredo]))->toBe('dados');

    // A associação revoga: o link vira o estado vazio e o aparelho fica revogado no banco.
    $this->servico->revogar($this->a98);
    expect(DB::table('fisio_portal_devices')->where('token_id', $linha)->whereNull('revoked_at')->count())->toBe(0);
    session()->flush();
    $versao = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
    $r = $this->get('/associacoes/m/'.$this->g['token'], ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest', 'X-Inertia-Version' => (string) $versao])->assertOk();
    expect($r->json('props.erro'))->toBe('link_invalido');

    // Link novo: o aparelho lembrado do link anterior também cai.
    $g2 = $this->servico->emitir($this->a98);
    $linha2 = palaLinha($this->b98, $g2['token']);
    session()->flush();
    $segredo2 = (string) palaEntrar($this, $g2, $linha2, true);
    $this->servico->emitir($this->a98);
    expect(DB::table('fisio_portal_devices')->where('token_id', $linha2)->whereNull('revoked_at')->count())->toBe(0);
    session()->flush();
    $r2 = $this->get('/associacoes/m/'.$g2['token'], ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest', 'X-Inertia-Version' => (string) $versao])->assertOk();
    expect($r2->json('props.erro'))->toBe('link_invalido');
});

it('UC-AMB-21 · desligar a associada fecha a área, mesmo no aparelho lembrado', function () {
    $linha = palaLinha($this->b98, $this->g['token']);
    $segredo = (string) palaEntrar($this, $this->g, $linha, true);
    expect(palaArea($this, $this->g['token'], ['fisio_aparelho_'.$linha => $segredo]))->toBe('dados');

    $this->actingAs($this->u98);
    session(['user.business_id' => $this->b98]);
    $this->post('/associacoes/associadas/'.$this->a98->id.'/desligar', ['desligada_em' => '2026-12-04'])->assertSessionHasNoErrors();
    expect($this->a98->fresh()->situacao)->toBe('desligada');

    auth()->logout();
    expect(palaArea($this, $this->g['token'], ['fisio_aparelho_'.$linha => $segredo]))->toBeNull();
});

<?php

declare(strict_types=1);
// @covers-us US-ASSOC-038

use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Associacoes\Entities\Associacao;
use Modules\Associacoes\Entities\Associada;
use Modules\Associacoes\Entities\ConsentimentoAssociada;
use Modules\Associacoes\Services\AssociacoesAcesso;
use Modules\Associacoes\Services\PortalAssociadaService;
use Modules\NucleoPaciente\Entities\Paciente;
use Modules\NucleoPaciente\Services\Portal\AcessoDoPortal;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * US-ASSOC-038 · ADR 0485 D4 (etapa 4): um link só para a pessoa. A associação manda o link do app
 * do paciente (`/paciente/{token}`); a área da associada é um cartão do app e abre com o MESMO token.
 *
 * Contrato: Membro.casos.md UC-AMB-22..25 e App.casos.md UC-NPA-09. Os links antigos da associação
 * seguem abrindo (não há emissão nova por eles). Tenants 98 × 99 (ADR 0358): o pacote da associação
 * fica ligado só para a 98, e nenhum pacote clínico — é a empresa de uma associação.
 * ⚠️ SKIP em SQLite (LC-13: leia as assertions). A lane é verticais-pest (MySQL).
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite'
        || ! Schema::hasTable('assoc_portal_tokens') || ! Schema::hasTable('np_pacientes') || ! Schema::hasTable('fisio_portal_tokens')) {
        $this->markTestSkipped('Exige MySQL com as migrations do Associacoes e do NucleoPaciente (ADR 0358).');
    }
    $this->b98 = (int) $this->seededTenant()->id;
    $this->b99 = (int) $this->seededSupportClientTenant()->id;

    $fake = Mockery::mock(ModuleUtil::class)->makePartial();
    $fake->shouldReceive('hasThePermissionInSubscription')
        ->andReturnUsing(fn ($biz, $perm) => $perm === AssociacoesAcesso::PACOTE && (int) $biz === $this->b98);
    app()->instance(ModuleUtil::class, $fake);

    $this->u98 = $this->usuarioComPermissoes([AssociacoesAcesso::PERMISSAO, AssociacoesAcesso::PERMISSAO_EDITAR], $this->seededTenant());
    $this->a98 = assocAppAssociada($this->b98, (int) $this->u98->id);

    $this->props = function (string $url, string $componente): array {
        $versao = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
        $r = $this->get($url, ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest', 'X-Inertia-Version' => (string) $versao]);
        $r->assertOk();
        expect($r->json('component'))->toBe($componente);

        return (array) $r->json('props');
    };
    // A associação gera o link pela tela (rota real), como a diretoria faz.
    $this->gerar = function (Associada $a): array {
        $this->actingAs($this->u98);
        session(['user.business_id' => $this->b98]);
        $r = $this->postJson('/associacoes/associadas/'.$a->id.'/portal')->assertCreated();
        $token = (string) str((string) $r->json('link'))->afterLast('/paciente/');

        return ['token' => $token, 'pin' => (string) $r->json('pin'), 'link' => (string) $r->json('link')];
    };
});

/** Associação + associada (contato fictício) com o aceite `associada`, no business dado. */
function assocAppAssociada(int $biz, int $userId, string $nome = 'Associada App Fixture'): Associada
{
    // SUPERADMIN: fixture grava na empresa do teste; o isolamento é provado nos asserts.
    $assoc = Associacao::withoutGlobalScopes()->create(['business_id' => $biz, 'nome' => 'Associação App Fixture '.uniqid(), 'cidade' => 'Cidade Fixture']);
    $contato = (int) DB::table('contacts')->insertGetId([
        'business_id' => $biz, 'type' => 'customer', 'name' => $nome.' '.uniqid(),
        'mobile' => '48999990001', 'contact_status' => 'active', 'created_by' => $userId,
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

it('UC-AMB-22 · a associação gera o link do app; ele pede o PIN e não emite link antigo', function () {
    $g = ($this->gerar)($this->a98);

    expect($g['link'])->toStartWith(rtrim((string) config('associacoes.portal.url_base'), '/').'/paciente/')
        ->and($g['pin'])->toMatch('/^\d{4}$/');
    // Âncora positiva: o token é do núcleo e aponta o paciente desta pessoa, na empresa dela.
    $paciente = app(AcessoDoPortal::class)->paciente($g['token']);
    expect($paciente)->not->toBeNull()
        ->and((int) $paciente->business_id)->toBe($this->b98)
        ->and((int) $paciente->contact_id)->toBe((int) $this->a98->contact_id);
    // Nada sai no link antigo da associação.
    expect(DB::table('assoc_portal_tokens')->where('associada_id', $this->a98->id)->count())->toBe(0);

    $p = ($this->props)('/paciente/'.$g['token'], 'NucleoPaciente/Public/App');
    expect($p['etapa'])->toBe('pin')->and($p)->not->toHaveKey('cartoes');
});

it('UC-NPA-09 · UC-AMB-22 · empresa só da associação: início direto, sem termo de teleatendimento, com o cartão da associação', function () {
    $g = ($this->gerar)($this->a98);
    $this->postJson('/paciente/'.$g['token'].'/pin', ['pin' => $g['pin']])->assertOk();

    $p = ($this->props)('/paciente/'.$g['token'], 'NucleoPaciente/Public/App');
    $cartoes = collect($p['cartoes']);
    expect($p['etapa'])->toBe('inicio')
        ->and($p['consentimentos'])->toBe([])
        ->and($cartoes->pluck('chave')->all())->toBe(['associacao'])
        ->and($cartoes->first()['href'])->toBe('/associacoes/m/'.$g['token'])
        ->and($cartoes->first()['titulo'])->toBe('Minha associação');
});

it('UC-AMB-23 · a área da associada abre com o token do app: sem o PIN do app volta ao app; com ele mostra Meus dados', function () {
    $g = ($this->gerar)($this->a98);

    // Antes do PIN: nenhum dado, e o caminho é o PIN do app.
    $this->get('/associacoes/m/'.$g['token'])->assertRedirect('/paciente/'.$g['token']);
    $this->getJson('/associacoes/m/'.$g['token'].'/profissionais')->assertRedirect('/associacoes/m/'.$g['token']);

    $this->postJson('/paciente/'.$g['token'].'/pin', ['pin' => $g['pin']])->assertOk();
    $p = ($this->props)('/associacoes/m/'.$g['token'], 'Associacoes/Public/Membro');
    $nome = (string) DB::table('contacts')->where('id', $this->a98->contact_id)->value('name');
    expect($p['etapa'])->toBe('dados')
        ->and($p['dados']['nome'])->toBe($nome)
        ->and(collect($p['consentimentos'])->pluck('finalidade')->all())->toContain('associada');

    // O PIN da área antiga não vale para o token do app (o PIN é um só, o do app).
    $this->postJson('/associacoes/m/'.$g['token'].'/pin', ['pin' => $g['pin']])->assertNotFound()->assertJsonPath('erro', 'link_invalido');
});

it('UC-AMB-24 · o link antigo da associação continua abrindo, com o PIN dele', function () {
    $antigo = app(PortalAssociadaService::class)->emitir($this->a98);

    $p = ($this->props)('/associacoes/m/'.$antigo['token'], 'Associacoes/Public/Membro');
    expect($p['etapa'])->toBe('pin');
    $this->postJson('/associacoes/m/'.$antigo['token'].'/pin', ['pin' => $antigo['pin']])->assertOk();
    expect(($this->props)('/associacoes/m/'.$antigo['token'], 'Associacoes/Public/Membro')['etapa'])->toBe('dados');

    // Gerar o link novo derruba o antigo: um link vivo por pessoa.
    ($this->gerar)($this->a98);
    expect(($this->props)('/associacoes/m/'.$antigo['token'], 'Associacoes/Public/Membro')['erro'])->toBe('link_invalido');
});

it('UC-AMB-25 · Tier 0: o token da 99 não abre nada, e quem não é associada não vê a área', function () {
    // Empresa 99 sem o pacote: o link do app emitido para a associada dela não abre.
    $u99 = $this->usuarioComPermissoes([AssociacoesAcesso::PERMISSAO], $this->seededSupportClientTenant());
    $a99 = assocAppAssociada($this->b99, (int) $u99->id);
    $g99 = app(\Modules\Associacoes\Services\Portal\AreaDaAssociada::class)->emitir($a99);
    expect(($this->props)('/paciente/'.$g99['token'], 'NucleoPaciente/Public/App')['erro'])->toBe('link_invalido')
        ->and(($this->props)('/associacoes/m/'.$g99['token'], 'Associacoes/Public/Membro')['erro'])->toBe('link_invalido');

    // Paciente da 98 que NÃO é associada: o app abre, mas sem o cartão, e a área é link inválido.
    $contato = (int) DB::table('contacts')->insertGetId([
        'business_id' => $this->b98, 'type' => 'customer', 'name' => 'Paciente sem associação '.uniqid(),
        'contact_status' => 'active', 'created_by' => $this->u98->id, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $g = app(AcessoDoPortal::class)->emitir(Paciente::garantir($this->b98, $contato));
    $this->postJson('/paciente/'.$g['token'].'/pin', ['pin' => $g['pin']])->assertOk();
    $p = ($this->props)('/paciente/'.$g['token'], 'NucleoPaciente/Public/App');
    expect($p['etapa'])->toBe('inicio')
        ->and(collect($p['cartoes'])->pluck('chave')->all())->not->toContain('associacao')
        ->and(($this->props)('/associacoes/m/'.$g['token'], 'Associacoes/Public/Membro')['erro'])->toBe('link_invalido');

    // Associada desligada: o mesmo token deixa de abrir a área.
    $g98 = ($this->gerar)($this->a98);
    $this->postJson('/paciente/'.$g98['token'].'/pin', ['pin' => $g98['pin']])->assertOk();
    // SUPERADMIN: fixture da 98.
    Associada::withoutGlobalScopes()->whereKey($this->a98->id)->update(['situacao' => 'desligada']);
    expect(($this->props)('/associacoes/m/'.$g98['token'], 'Associacoes/Public/Membro')['erro'])->toBe('link_invalido');
});

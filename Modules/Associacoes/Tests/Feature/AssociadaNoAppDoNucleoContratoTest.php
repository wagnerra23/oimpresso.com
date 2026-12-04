<?php

declare(strict_types=1);
// @covers-us US-NP-017

use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Associacoes\Entities\Associacao;
use Modules\Associacoes\Entities\Associada;
use Modules\Associacoes\Entities\PortalAssociada;
use Modules\Associacoes\Services\AssociacoesAcesso;
use Modules\Associacoes\Services\PortalAssociadaService;
use Modules\NucleoPaciente\Entities\Paciente;
use Modules\NucleoPaciente\Entities\PortalToken;
use Modules\NucleoPaciente\Services\Portal\AcessoDoPortal;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * US-NP-017 passo (a) · ADR 0488 D1: a associada vira paciente do núcleo e "Gerar link" entrega o link do app
 * do paciente (`/paciente/{token}`), com a chave `associacoes.portal.link_do_nucleo` ligada.
 *
 * Contrato: (1) o link é do núcleo e o PIN dele abre o app; (2) a associada vira UMA ficha do núcleo, sem
 * duplicar; (3) quem já tinha link e PIN da área continua entrando (ninguém perde o acesso); (4) com a
 * chave desligada nada muda; (5) o pacote da associação libera o app, e empresa sem pacote não abre;
 * (6) associada desligada não recebe link; (7) revogar derruba os dois links; (8) Tier 0: associada da 99
 * não existe para a 98, e o token da 98 nunca abre paciente da 99. Tenants 98 × 99 (ADR 0358).
 *
 * ⚠️ SKIP em SQLite (LC-13). A lane é verticais-pest (MySQL).
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite'
        || ! Schema::hasTable('assoc_portal_tokens') || ! Schema::hasTable('np_pacientes') || ! Schema::hasTable('fisio_portal_tokens')) {
        $this->markTestSkipped('Exige MySQL com as migrations do Associacoes, NucleoPaciente e Fisio (ADR 0358).');
    }
    $this->b98 = (int) $this->seededTenant()->id;
    $this->b99 = (int) $this->seededSupportClientTenant()->id;

    // Só o pacote da ASSOCIAÇÃO, e só na 98: prova que ele sozinho libera o app do núcleo.
    $fake = Mockery::mock(ModuleUtil::class)->makePartial();
    $fake->shouldReceive('hasThePermissionInSubscription')
        ->andReturnUsing(fn ($biz, $perm) => $perm === AssociacoesAcesso::PACOTE && (int) $biz === $this->b98);
    app()->instance(ModuleUtil::class, $fake);

    config(['associacoes.portal.link_do_nucleo' => true, 'associacoes.portal.url_base' => 'https://vivafibro.com.br']);
    $this->u98 = $this->usuarioComPermissoes([AssociacoesAcesso::PERMISSAO, AssociacoesAcesso::PERMISSAO_EDITAR], $this->seededTenant());
    $this->a98 = assocNucleoAssociada($this->b98, (int) $this->u98->id);
    $this->actingAs($this->u98);
    session(['user.business_id' => $this->b98]);

    $this->gerar = function (int $associadaId): array {
        $r = $this->postJson('/associacoes/associadas/'.$associadaId.'/portal')->assertCreated();
        $link = (string) $r->json('link');
        expect($link)->toStartWith('https://vivafibro.com.br/paciente/');

        return ['token' => substr($link, strlen('https://vivafibro.com.br/paciente/')), 'pin' => (string) $r->json('pin')];
    };
    $this->etapa = function (string $token): ?string {
        $versao = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
        $r = $this->get('/paciente/'.$token, ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest', 'X-Inertia-Version' => (string) $versao]);
        $r->assertOk();
        expect($r->json('component'))->toBe('NucleoPaciente/Public/App');

        return $r->json('props.erro') === 'link_invalido' ? 'invalido' : $r->json('props.etapa');
    };
});

/** Associação + associada ativa (contato fictício) no business dado. */
function assocNucleoAssociada(int $biz, int $userId): Associada
{
    // SUPERADMIN: fixture grava na empresa do teste; o isolamento é provado nos asserts.
    $assoc = Associacao::withoutGlobalScopes()->create(['business_id' => $biz, 'nome' => 'Associação Núcleo Fixture '.uniqid(), 'cidade' => 'Cidade Fixture']);
    $contato = (int) DB::table('contacts')->insertGetId([
        'business_id' => $biz, 'type' => 'customer', 'name' => 'Associada Núcleo Fixture '.uniqid(),
        'mobile' => '48999990000', 'contact_status' => 'active', 'created_by' => $userId,
        'created_at' => now(), 'updated_at' => now(),
    ]);
    // SUPERADMIN: idem.
    $a = Associada::withoutGlobalScopes()->create([
        'business_id' => $biz, 'associacao_id' => $assoc->id, 'contact_id' => $contato, 'entrou_em' => now()->subYear()->toDateString(),
    ]);

    // SUPERADMIN: recarrega com a situação default do banco.
    return Associada::withoutGlobalScopes()->findOrFail($a->id);
}

it('o link gerado é o do app do paciente e o PIN dele abre o app', function () {
    $g = ($this->gerar)((int) $this->a98->id);
    auth()->logout();

    expect($g['pin'])->toMatch('/^\d{4}$/')
        ->and(($this->etapa)($g['token']))->toBe('pin');
    $this->postJson('/paciente/'.$g['token'].'/pin', ['pin' => $g['pin']])->assertOk();
    expect(($this->etapa)($g['token']))->toBe('consentimento');
});

it('a associada vira uma ficha só do núcleo, mesmo gerando o link duas vezes', function () {
    $g1 = ($this->gerar)((int) $this->a98->id);
    $g2 = ($this->gerar)((int) $this->a98->id);

    // SUPERADMIN: leitura da fixture na empresa do teste.
    $fichas = Paciente::withoutGlobalScopes()->where('business_id', $this->b98)->where('contact_id', $this->a98->contact_id)->get();
    expect($fichas)->toHaveCount(1);
    // Um link vivo por paciente: o segundo troca o primeiro.
    expect(app(AcessoDoPortal::class)->resolver($g1['token']))->toBeNull()
        ->and(app(AcessoDoPortal::class)->resolver($g2['token']))->not->toBeNull();
});

it('quem já tinha link e PIN da área continua entrando depois do link novo', function () {
    $antigo = app(PortalAssociadaService::class)->emitir($this->a98);
    ($this->gerar)((int) $this->a98->id);
    auth()->logout();

    $this->get('/associacoes/m/'.$antigo['token'])->assertOk();
    $this->postJson('/associacoes/m/'.$antigo['token'].'/pin', ['pin' => $antigo['pin']])->assertOk();
    // SUPERADMIN: leitura da linha da fixture.
    expect(PortalAssociada::withoutGlobalScopes()->where('associada_id', $this->a98->id)->whereNull('revogado_em')->count())->toBe(1);
});

it('com a chave desligada nada muda: o link segue o da área', function () {
    config(['associacoes.portal.link_do_nucleo' => false]);

    $r = $this->postJson('/associacoes/associadas/'.$this->a98->id.'/portal')->assertCreated();
    expect($r->json('link'))->toStartWith('https://vivafibro.com.br/associacoes/m/');
    // SUPERADMIN: âncora negativa, nenhuma ficha do núcleo criada.
    expect(Paciente::withoutGlobalScopes()->where('business_id', $this->b98)->where('contact_id', $this->a98->contact_id)->exists())->toBeFalse();
});

it('o pacote da associação libera o app; empresa sem pacote não abre', function () {
    $acesso = app(AcessoDoPortal::class);
    expect((array) config('nucleopaciente.portal.pacotes'))->toContain(AssociacoesAcesso::PACOTE)
        ->and($acesso->appLiberado($this->b98))->toBeTrue()
        ->and($acesso->appLiberado($this->b99))->toBeFalse();
});

it('associada desligada não recebe link e nenhuma ficha nasce', function () {
    // SUPERADMIN: fixture na empresa do teste.
    Associada::withoutGlobalScopes()->whereKey($this->a98->id)->update(['situacao' => 'desligada']);

    $this->postJson('/associacoes/associadas/'.$this->a98->id.'/portal')->assertStatus(422)->assertJsonPath('erro', 'associada_desligada');
    // SUPERADMIN: âncora negativa na fixture.
    expect(Paciente::withoutGlobalScopes()->where('business_id', $this->b98)->where('contact_id', $this->a98->contact_id)->exists())->toBeFalse();
});

it('revogar derruba o link do app e o da área', function () {
    $antigo = app(PortalAssociadaService::class)->emitir($this->a98);
    $novo = ($this->gerar)((int) $this->a98->id);

    $this->deleteJson('/associacoes/associadas/'.$this->a98->id.'/portal')->assertOk()->assertJsonPath('revogados', 1);
    auth()->logout();

    expect(($this->etapa)($novo['token']))->toBe('invalido')
        ->and(app(PortalAssociadaService::class)->resolver($antigo['token']))->toBeNull();
});

it('Tier 0: associada da 99 não existe para a 98, e o token da 98 nunca abre paciente da 99', function () {
    $u99 = $this->usuarioComPermissoes([AssociacoesAcesso::PERMISSAO, AssociacoesAcesso::PERMISSAO_EDITAR], $this->seededSupportClientTenant());
    $a99 = assocNucleoAssociada($this->b99, (int) $u99->id);
    $this->postJson('/associacoes/associadas/'.$a99->id.'/portal')->assertNotFound();
    // SUPERADMIN: âncora negativa, nada nasceu na 99.
    expect(Paciente::withoutGlobalScopes()->where('business_id', $this->b99)->where('contact_id', $a99->contact_id)->exists())->toBeFalse();

    $g = ($this->gerar)((int) $this->a98->id);
    $paciente = app(AcessoDoPortal::class)->paciente($g['token']);
    expect($paciente)->not->toBeNull()
        ->and((int) $paciente->business_id)->toBe($this->b98);
    // SUPERADMIN: a linha do token é da 98 e aponta para a ficha da 98.
    $linha = PortalToken::withoutGlobalScopes()->where('token_hash', hash('sha256', $g['token']))->firstOrFail();
    expect((int) $linha->business_id)->toBe($this->b98)->and((int) $linha->patient_id)->toBe((int) $paciente->id);
});

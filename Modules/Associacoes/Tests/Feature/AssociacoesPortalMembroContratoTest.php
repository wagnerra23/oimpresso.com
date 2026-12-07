<?php

declare(strict_types=1);
// @covers-us US-ASSOC-005
// @covers-us US-ASSOC-026

use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Associacoes\Entities\Associacao;
use Modules\Associacoes\Entities\Associada;
use Modules\Associacoes\Entities\ConsentimentoAssociada;
use Modules\Associacoes\Services\AssociacoesAcesso;
use Modules\Associacoes\Services\LinkDoAppDaAssociada;
use Modules\Associacoes\Services\PortalAssociadaService;
use Modules\NucleoPaciente\Entities\Paciente;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Área da associada no site da Uniafibro e no app — `/associacoes/m/{token}` (ADR 0451 D6 · US-ASSOC-005). Contrato em
 * `Modules/Associacoes/Resources/js/Pages/Associacoes/Public/Membro.casos.md` (UC-AMB-01..07).
 *
 * Desde 2026-12-05 a área abre só com o link do app do paciente (`/paciente/{token}`) e o PIN dele
 * ([W]: "pode remover o link antigo, ninguém vai usar mais"). Sem o PIN do app, a área leva ao app.
 * O link antigo da área (`PortalAssociadaService`) não abre mais nada e o PIN próprio dela não existe.
 *
 * Tenant 98 × 99 (ADR 0358): o pacote fica ligado só para a 98.
 *
 * ⚠️ SKIP em SQLite: schema UltimatePOS (LC-13). A lane é verticais-pest (MySQL).
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('assoc_portal_tokens') || ! Schema::hasTable('np_pacientes') || ! Schema::hasTable('fisio_portal_tokens')) {
        $this->markTestSkipped('Exige MySQL com as migrations do Associacoes, NucleoPaciente e Fisio (ADR 0358).');
    }
    $this->b98 = (int) $this->seededTenant()->id;
    $this->b99 = (int) $this->seededSupportClientTenant()->id;

    $fake = Mockery::mock(ModuleUtil::class)->makePartial();
    $fake->shouldReceive('hasThePermissionInSubscription')
        ->andReturnUsing(fn ($biz, $perm) => $perm === AssociacoesAcesso::PACOTE && (int) $biz === $this->b98);
    app()->instance(ModuleUtil::class, $fake);

    $this->u98 = $this->usuarioComPermissoes([AssociacoesAcesso::PERMISSAO, AssociacoesAcesso::PERMISSAO_EDITAR], $this->seededTenant());
    $this->a98 = assocMembroAssociada($this->b98, (int) $this->u98->id);
    $this->servico = app(LinkDoAppDaAssociada::class);
});

/** Associação + associada (contato fictício) + consentimentos `associada` e `whatsapp` no business dado. */
function assocMembroAssociada(int $biz, int $userId): Associada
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
    foreach (['associada', 'whatsapp'] as $finalidade) {
        // SUPERADMIN: idem.
        ConsentimentoAssociada::withoutGlobalScopes()->create([
            'business_id' => $biz, 'associada_id' => $a->id, 'finalidade' => $finalidade,
            'versao' => (string) config("associacoes.consentimento_versoes.{$finalidade}"), 'concedido_em' => now(), 'canal' => 'cadastro',
        ]);
    }

    // SUPERADMIN: recarrega com a situação default do banco.
    return Associada::withoutGlobalScopes()->findOrFail($a->id);
}

/** Props da página pela visita Inertia (o que o app recebe). */
function assocMembroProps($t, string $token): array
{
    $versao = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
    $r = $t->get('/associacoes/m/'.$token, ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest', 'X-Inertia-Version' => (string) $versao]);
    $r->assertOk();
    expect($r->json('component'))->toBe('Associacoes/Public/Membro');

    return (array) $r->json('props');
}

/** Entra com o PIN do app do paciente (a única porta, ADR 0488). */
function assocMembroEntrar($t, array $g): void
{
    $t->postJson('/paciente/'.$g['token'].'/pin', ['pin' => $g['pin']])->assertOk();
}

/** Linhas vivas do link do app da associada (via a ficha do núcleo). */
function assocMembroLinksVivos(int $biz, Associada $a): int
{
    // SUPERADMIN: leitura da ficha e dos links da fixture, na empresa do teste.
    $paciente = (int) Paciente::withoutGlobalScopes()->where('business_id', $biz)->where('contact_id', $a->contact_id)->value('id');

    return DB::table('fisio_portal_tokens')->where('business_id', $biz)->where('patient_id', $paciente)->whereNull('revoked_at')->count();
}

function assocMembroPinErrado(string $pin): string
{
    return $pin === '0000' ? '1111' : '0000';
}

it('UC-AMB-01 · sem o PIN do app, a área leva ao app e não entrega dado nenhum', function () {
    $g = $this->servico->emitir($this->a98);
    $nome = (string) DB::table('contacts')->where('id', $this->a98->contact_id)->value('name');

    // Visita Inertia e primeira visita (HTML): as duas só redirecionam para o app, sem o nome.
    $versao = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
    $inertia = $this->get('/associacoes/m/'.$g['token'], ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest', 'X-Inertia-Version' => (string) $versao]);
    $inertia->assertRedirect('/paciente/'.$g['token']);
    $this->assertStringNotContainsString($nome, (string) $inertia->getContent(), 'o nome da associada vazou antes do PIN');
    $html = $this->get('/associacoes/m/'.$g['token'])->assertRedirect('/paciente/'.$g['token'])->getContent();
    $this->assertStringNotContainsString($nome, (string) $html, 'o nome da associada vazou antes do PIN');

    // O banco guarda só hashes.
    // SUPERADMIN: leitura da linha da fixture.
    $linha = DB::table('fisio_portal_tokens')->where('business_id', $this->b98)->where('token_hash', hash('sha256', $g['token']))->first();
    expect($linha)->not->toBeNull()
        ->and($linha->pin_hash)->not->toBe($g['pin']);
});

it('UC-AMB-02 · link de outra empresa, adulterado ou revogado é o mesmo estado vazio', function () {
    // Empresa 99 sem o pacote: o link emitido para ela não abre.
    $u99 = $this->usuarioComPermissoes([AssociacoesAcesso::PERMISSAO], $this->seededSupportClientTenant());
    $a99 = assocMembroAssociada($this->b99, (int) $u99->id);
    $g99 = $this->servico->emitir($a99);
    expect(assocMembroProps($this, $g99['token'])['erro'])->toBe('link_invalido');
    $this->postJson('/paciente/'.$g99['token'].'/pin', ['pin' => $g99['pin']])->assertNotFound()->assertJsonPath('erro', 'link_invalido');

    // Payload trocado para apontar a ficha da 99 com a assinatura da 98: assinatura não confere.
    $g98 = $this->servico->emitir($this->a98);
    // SUPERADMIN: leitura da ficha da fixture na 99.
    $paciente99 = (int) Paciente::withoutGlobalScopes()->where('business_id', $this->b99)->where('contact_id', $a99->contact_id)->value('id');
    [, $assinatura] = explode('.', $g98['token']);
    $forjado = rtrim(strtr(base64_encode(json_encode(['b' => $this->b99, 'p' => $paciente99, 'n' => 'x'])), '+/', '-_'), '=').'.'.$assinatura;
    expect(assocMembroProps($this, $forjado)['erro'])->toBe('link_invalido');

    // Revogado: gerar de novo derruba o anterior.
    $novo = $this->servico->emitir($this->a98);
    expect(assocMembroProps($this, $g98['token'])['erro'])->toBe('link_invalido');
    $this->get('/associacoes/m/'.$novo['token'])->assertRedirect('/paciente/'.$novo['token']);
});

it('UC-AMB-02 · o link antigo da área não abre mais nada, e o PIN próprio dela não existe', function () {
    // Um token do link antigo (emitido antes de 2026-12-05, ainda vivo no banco) cai no estado vazio.
    $antigo = app(PortalAssociadaService::class)->emitir($this->a98);
    $props = assocMembroProps($this, $antigo['token']);
    expect($props['erro'])->toBe('link_invalido')
        ->and($props)->not->toHaveKey('dados')
        ->and($props)->not->toHaveKey('area');

    // `POST /associacoes/m/{token}/pin` saiu: nem com o token antigo, nem com o do app.
    $this->postJson('/associacoes/m/'.$antigo['token'].'/pin', ['pin' => $antigo['pin']])->assertNotFound();
    $g = $this->servico->emitir($this->a98);
    $this->postJson('/associacoes/m/'.$g['token'].'/pin', ['pin' => $g['pin']])->assertNotFound();
    // Âncora: a tentativa não liberou a área.
    $this->get('/associacoes/m/'.$g['token'])->assertRedirect('/paciente/'.$g['token']);
});

it('UC-AMB-03 · 5 PINs errados no app travam, e o PIN certo também fica travado', function () {
    $g = $this->servico->emitir($this->a98);
    $errado = assocMembroPinErrado($g['pin']);

    for ($i = 4; $i >= 1; $i--) {
        $this->postJson('/paciente/'.$g['token'].'/pin', ['pin' => $errado])->assertStatus(422)->assertJsonPath('tentativas_restantes', $i);
    }
    $this->postJson('/paciente/'.$g['token'].'/pin', ['pin' => $errado])->assertStatus(423)->assertJsonPath('erro', 'bloqueado');
    $this->postJson('/paciente/'.$g['token'].'/pin', ['pin' => $g['pin']])->assertStatus(423);

    // Travado, a área segue levando ao app, sem dado nenhum.
    $this->get('/associacoes/m/'.$g['token'])->assertRedirect('/paciente/'.$g['token']);
});

it('UC-AMB-04 · PIN certo abre Meus dados e os consentimentos', function () {
    $g = $this->servico->emitir($this->a98);
    assocMembroEntrar($this, $g);

    $props = assocMembroProps($this, $g['token']);
    expect($props['etapa'])->toBe('dados')
        ->and($props['inicio_url'])->toBe('/paciente/'.$g['token'])
        ->and($props['dados']['situacao'])->toBe('ativa')
        ->and($props['dados']['entrou_em'])->toBe($this->a98->entrou_em->toDateString())
        ->and(collect($props['consentimentos'])->firstWhere('finalidade', 'whatsapp')['vigente'])->toBeTrue()
        ->and(collect($props['consentimentos'])->firstWhere('finalidade', 'associada')['revogavel'])->toBeFalse()
        // ADR 0469: não existe mais rede; o aceite `visivel_rede` não é oferecido no portal.
        // US-ASSOC-020: `dossie_saude` (mostrar a saúde à associação) é finalidade oferecida desde então.
        ->and(collect($props['consentimentos'])->pluck('finalidade')->all())->toBe(['associada', 'whatsapp', 'dossie_saude']);
});

it('UC-AMB-05 · revogar grava revoked_at e não apaga; o consentimento associada não se revoga aqui', function () {
    $g = $this->servico->emitir($this->a98);

    // Sem PIN, nada.
    $this->deleteJson('/associacoes/m/'.$g['token'].'/consentimentos/whatsapp')->assertForbidden();

    assocMembroEntrar($this, $g);
    $this->deleteJson('/associacoes/m/'.$g['token'].'/consentimentos/whatsapp')->assertOk()
        ->assertJsonPath('consentimentos.1.finalidade', 'whatsapp')
        ->assertJsonPath('consentimentos.1.vigente', false);

    // SUPERADMIN: leitura das linhas da fixture.
    $linhas = ConsentimentoAssociada::withoutGlobalScopes()->where('associada_id', $this->a98->id)->get();
    expect($linhas)->toHaveCount(2)
        ->and($linhas->firstWhere('finalidade', 'whatsapp')->revoked_at)->not->toBeNull();

    $this->deleteJson('/associacoes/m/'.$g['token'].'/consentimentos/associada')->assertStatus(422)->assertJsonPath('erro', 'so_pela_associacao');
    $this->deleteJson('/associacoes/m/'.$g['token'].'/consentimentos/inventada')->assertNotFound();
    expect($linhas->fresh()->firstWhere('finalidade', 'associada')->revoked_at)->toBeNull();

    // ADR 0469: um aceite `visivel_rede` gravado antes continua na tabela (é prova), mas a
    // finalidade não existe mais — não aparece, não se revoga pelo portal e não tem efeito.
    // SUPERADMIN: fixture do aceite antigo.
    ConsentimentoAssociada::withoutGlobalScopes()->create([
        'business_id' => $this->b98, 'associada_id' => $this->a98->id, 'finalidade' => 'visivel_rede',
        'versao' => '1', 'concedido_em' => now()->subMonth(), 'canal' => 'cadastro',
    ]);
    $this->deleteJson('/associacoes/m/'.$g['token'].'/consentimentos/visivel_rede')->assertNotFound();
    // SUPERADMIN: leitura da linha da fixture.
    $antigo = ConsentimentoAssociada::withoutGlobalScopes()->where('associada_id', $this->a98->id)->where('finalidade', 'visivel_rede')->firstOrFail();
    expect($antigo->revoked_at)->toBeNull();
    expect(collect(assocMembroProps($this, $g['token'])['consentimentos'])->pluck('finalidade')->all())->not->toContain('visivel_rede');
});

it('UC-AMB-06 · gerar e revogar o link: só quem edita e alcança a associada, nunca de outra empresa', function () {
    $this->actingAs($this->u98);
    session(['user.business_id' => $this->b98]);

    $r = $this->postJson('/associacoes/associadas/'.$this->a98->id.'/portal')->assertCreated();
    expect($r->json('link'))->toContain('/paciente/')
        ->and($r->json('link'))->not->toContain('/associacoes/m/')
        ->and($r->json('pin'))->toMatch('/^\d{4}$/');

    // Associada da 99 não existe para a 98.
    $u99 = $this->usuarioComPermissoes([AssociacoesAcesso::PERMISSAO], $this->seededSupportClientTenant());
    $a99 = assocMembroAssociada($this->b99, (int) $u99->id);
    $this->postJson('/associacoes/associadas/'.$a99->id.'/portal')->assertNotFound();

    // Sem associacoes.editar: 403.
    $leitor = $this->usuarioComPermissoes([AssociacoesAcesso::PERMISSAO], $this->seededTenant());
    $this->actingAs($leitor);
    $this->postJson('/associacoes/associadas/'.$this->a98->id.'/portal')->assertForbidden();
    // Âncora positiva: a recusa não emitiu nada (segue 1 link vivo, o primeiro).
    expect(assocMembroLinksVivos($this->b98, $this->a98))->toBe(1);

    // Revogar marca revoked_at e não apaga.
    $this->actingAs($this->u98);
    $this->deleteJson('/associacoes/associadas/'.$this->a98->id.'/portal')->assertOk();
    $token = substr((string) $r->json('link'), strrpos((string) $r->json('link'), '/paciente/') + strlen('/paciente/'));
    // SUPERADMIN: leitura da linha da fixture.
    $linha = DB::table('fisio_portal_tokens')->where('business_id', $this->b98)->where('token_hash', hash('sha256', $token))->first();
    expect($linha)->not->toBeNull()
        ->and($linha->revoked_at)->not->toBeNull()
        ->and(assocMembroLinksVivos($this->b98, $this->a98))->toBe(0);
});

it('UC-AMB-07 · o link abre no site da Uniafibro, o PIN funciona lá, e o site segue igual', function () {
    config(['associacoes.portal.url_base' => 'https://vivafibro.com.br']);
    $this->actingAs($this->u98);
    session(['user.business_id' => $this->b98]);
    $r = $this->postJson('/associacoes/associadas/'.$this->a98->id.'/portal')->assertCreated();
    expect($r->json('link'))->toStartWith('https://vivafibro.com.br/paciente/');
    auth()->logout();

    // O link de UMA associada: o PIN do app vale no domínio do site, e a área abre lá.
    $g = $this->servico->emitir($this->a98);
    $this->get('https://vivafibro.com.br/associacoes/m/'.$g['token'])->assertRedirect();
    $this->postJson('https://vivafibro.com.br/paciente/'.$g['token'].'/pin', ['pin' => $g['pin']])->assertOk();
    $this->get('https://vivafibro.com.br/associacoes/m/'.$g['token'])->assertOk();

    // Âncora negativa: a rota nova não abre o caminho genérico do site para o ERP.
    $this->get('https://vivafibro.com.br/associacoes/lista')->assertRedirect('https://vivafibro.com.br');
    $this->get('https://vivafibro.com.br/')->assertOk();
});

<?php

declare(strict_types=1);
// @covers-us US-NP-018

use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Associacoes\Entities\Assembleia;
use Modules\Associacoes\Entities\Associacao;
use Modules\Associacoes\Entities\Associada;
use Modules\Associacoes\Services\AssociacoesAcesso;
use Modules\Associacoes\Services\LinkDoAppDaAssociada;
use Modules\Associacoes\Services\PortalAssociadaService;
use Modules\NucleoPaciente\Entities\Paciente;
use Modules\NucleoPaciente\Services\Portal\AcessoDoPortal;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * US-NP-018 passo (b) · ADR 0488 D2: as telas da associada (`/associacoes/m/{token}`) abrem com o link do app
 * do paciente, pelos portões do núcleo (link e PIN do app). Desde 2026-12-05 é o único link ([W]).
 *
 * Contrato: (1) sem o PIN do app, a tela leva ao app do paciente, sem dado; (2) com o PIN do app, a tela abre e
 * mostra o caminho de volta ao início; (3) as ações (assembleia, aposentadoria, profissionais) valem com o
 * mesmo link; (4) não existe mais PIN próprio da área (`POST /associacoes/m/{token}/pin`); (5) quem não é
 * associada (só paciente) e a empresa sem o pacote da associação veem "link inválido"; (6) o link antigo da
 * área não abre mais a tela; (7) Tier 0: um
 * token adulterado ou de outra empresa nunca abre a associada. Tenants 98 × 99 (ADR 0358).
 *
 * ⚠️ SKIP em SQLite (LC-13). A lane é verticais-pest (MySQL).
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite'
        || ! Schema::hasTable('assoc_assembleias') || ! Schema::hasTable('np_pacientes') || ! Schema::hasTable('fisio_portal_tokens')) {
        $this->markTestSkipped('Exige MySQL com as migrations do Associacoes, NucleoPaciente e Fisio (ADR 0358).');
    }
    $this->b98 = (int) $this->seededTenant()->id;
    $this->b99 = (int) $this->seededSupportClientTenant()->id;

    $fake = Mockery::mock(ModuleUtil::class)->makePartial();
    $fake->shouldReceive('hasThePermissionInSubscription')
        ->andReturnUsing(fn ($biz, $perm) => $perm === AssociacoesAcesso::PACOTE && (int) $biz === $this->b98);
    app()->instance(ModuleUtil::class, $fake);

    $this->u98 = $this->usuarioComPermissoes([AssociacoesAcesso::PERMISSAO], $this->seededTenant());
    $this->a98 = assocTelasAssociada($this->b98, (int) $this->u98->id);
    $g = app(LinkDoAppDaAssociada::class)->emitir($this->a98);
    $this->token = substr($g['link'], strrpos($g['link'], '/paciente/') + strlen('/paciente/'));
    $this->pin = $g['pin'];

    $this->props = function (string $url): \Illuminate\Testing\TestResponse {
        $versao = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());

        return $this->get($url, ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest', 'X-Inertia-Version' => (string) $versao]);
    };
});

function assocTelasAssociada(int $biz, int $userId): Associada
{
    // SUPERADMIN: fixture grava na empresa do teste; o isolamento é provado nos asserts.
    $assoc = Associacao::withoutGlobalScopes()->create(['business_id' => $biz, 'nome' => 'Associação Telas Fixture', 'cidade' => 'Cidade Fixture']);
    $contato = (int) DB::table('contacts')->insertGetId([
        'business_id' => $biz, 'type' => 'customer', 'name' => 'Associada Telas Fixture '.uniqid(),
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

it('UC-AMB-22 · sem o PIN do app, a tela da associação leva ao app do paciente, sem dado', function () {
    $this->get('/associacoes/m/'.$this->token)->assertRedirect('/paciente/'.$this->token);
    $this->get('/associacoes/m/'.$this->token.'/aposentadoria')->assertRedirect('/associacoes/m/'.$this->token);
    $this->postJson('/associacoes/m/'.$this->token.'/consentimentos/whatsapp')->assertForbidden();
});

it('UC-AMB-22 · com o PIN do app, a tela abre e mostra o caminho de volta ao início', function () {
    $this->postJson('/paciente/'.$this->token.'/pin', ['pin' => $this->pin])->assertOk();

    $r = ($this->props)('/associacoes/m/'.$this->token);
    $r->assertOk();
    expect($r->json('component'))->toBe('Associacoes/Public/Membro')
        ->and($r->json('props.etapa'))->toBe('dados')
        ->and($r->json('props.inicio_url'))->toBe('/paciente/'.$this->token)
        ->and($r->json('props.dados.associacao'))->toBe('Associação Telas Fixture');
});

it('UC-AMB-22 · as ações valem com o mesmo link: assembleia, aposentadoria e profissionais', function () {
    // SUPERADMIN: fixture direto no banco.
    $a = Assembleia::withoutGlobalScopes()->create([
        'business_id' => $this->b98, 'associacao_id' => $this->a98->associacao_id, 'tipo' => 'ordinaria',
        'data' => now()->addDays(8)->setTime(14, 0), 'local' => 'Sede Fixture', 'pauta' => 'Contas', 'situacao' => 'convocada', 'mostrar_no_portal' => true,
    ]);
    $this->postJson('/paciente/'.$this->token.'/pin', ['pin' => $this->pin])->assertOk();

    $this->postJson('/associacoes/m/'.$this->token.'/assembleias/'.$a->id.'/confirmar')->assertOk()->assertJsonPath('ok', true);
    expect(DB::table('assoc_assembleia_confirmacoes')->where('business_id', $this->b98)->where('assembleia_id', $a->id)->where('contact_id', $this->a98->contact_id)->exists())->toBeTrue();
    ($this->props)('/associacoes/m/'.$this->token.'/aposentadoria')->assertOk();
    ($this->props)('/associacoes/m/'.$this->token.'/profissionais')->assertOk();
});

it('UC-AMB-22 · não existe mais PIN próprio da área: o PIN entra só pelo app', function () {
    $this->postJson('/associacoes/m/'.$this->token.'/pin', ['pin' => $this->pin])->assertNotFound();
    // Âncora: a tentativa não liberou nada; a tela segue levando ao app.
    $this->get('/associacoes/m/'.$this->token)->assertRedirect('/paciente/'.$this->token);
});

it('UC-AMB-22 · quem é só paciente e a empresa sem o pacote da associação veem link inválido', function () {
    $contato = (int) DB::table('contacts')->insertGetId([
        'business_id' => $this->b98, 'type' => 'customer', 'name' => 'Só paciente '.uniqid(),
        'contact_status' => 'active', 'created_by' => $this->u98->id, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $soPaciente = app(AcessoDoPortal::class)->emitir(Paciente::garantir($this->b98, $contato));
    expect(($this->props)('/associacoes/m/'.$soPaciente['token'])->json('props.erro'))->toBe('link_invalido');

    // A 99 tem associada, mas não tem o pacote da associação.
    $u99 = $this->usuarioComPermissoes([AssociacoesAcesso::PERMISSAO], $this->seededSupportClientTenant());
    $a99 = assocTelasAssociada($this->b99, (int) $u99->id);
    $t99 = app(AcessoDoPortal::class)->emitir(Paciente::garantir($this->b99, (int) $a99->contact_id));
    expect(($this->props)('/associacoes/m/'.$t99['token'])->json('props.erro'))->toBe('link_invalido');
});

it('UC-AMB-22 · o link antigo da área não abre mais a tela', function () {
    $area = app(PortalAssociadaService::class)->emitir($this->a98);

    $r = ($this->props)('/associacoes/m/'.$area['token']);
    $r->assertOk();
    expect($r->json('props.erro'))->toBe('link_invalido')
        ->and($r->json('props'))->not->toHaveKey('dados');
    $this->postJson('/associacoes/m/'.$area['token'].'/pin', ['pin' => $area['pin']])->assertNotFound();
});

it('UC-AMB-22 · Tier 0: token adulterado nunca abre a associada', function () {
    $this->postJson('/paciente/'.$this->token.'/pin', ['pin' => $this->pin])->assertOk();
    [$payload, $assinatura] = explode('.', $this->token);
    $dados = json_decode(base64_decode(strtr($payload, '-_', '+/')), true);
    $dados['b'] = $this->b99;
    $falso = rtrim(strtr(base64_encode(json_encode($dados)), '+/', '-_'), '=').'.'.$assinatura;

    expect(($this->props)('/associacoes/m/'.$falso)->json('props.erro'))->toBe('link_invalido');
});

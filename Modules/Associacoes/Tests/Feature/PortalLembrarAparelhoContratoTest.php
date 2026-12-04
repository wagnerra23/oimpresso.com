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
use Modules\Associacoes\Services\PortalAssociadaService;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * "Lembrar este aparelho" na área da associada — `/associacoes/m/{token}` (UC-AMB-20, UC-AMB-21).
 * Contrato em `Modules/Associacoes/Resources/js/Pages/Associacoes/Public/Membro.casos.md`.
 * Mesmo mecanismo e prazo do app do paciente (UC-FPP-22/23, `FisioPortalAparelhoTest`): cookie
 * httpOnly cifrado com um segredo aleatório, só o sha256 em `assoc_portal_devices`, amarrado à
 * linha do link e ao business do token.
 *
 * "Aparelho novo" = sessão vazia e sem cookie. Tenant 98 contra 99 (ADR 0358): o pacote fica
 * ligado nas duas, para o 99 provar que o cookie de outra empresa não abre por causa do vínculo,
 * e não por falta de pacote.
 *
 * ⚠️ SKIP em SQLite: schema UltimatePOS (LC-13). A lane é verticais-pest (MySQL).
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('assoc_portal_tokens') || ! Schema::hasTable('assoc_portal_devices')) {
        $this->markTestSkipped('Exige MySQL com as migrations do Modules/Associacoes (ADR 0358).');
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
    $this->servico = app(PortalAssociadaService::class);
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

function palaLinha(int $associadaId): int
{
    return (int) DB::table('assoc_portal_tokens')->where('associada_id', $associadaId)->whereNull('revogado_em')->value('id');
}

/** Entra com o PIN; devolve o segredo (decifrado) do cookie de aparelho, se houver. */
function palaEntrar($t, array $g, int $linha, bool $lembrar): ?string
{
    $r = $t->postJson('/associacoes/m/'.$g['token'].'/pin', ['pin' => $g['pin'], 'lembrar' => $lembrar])->assertOk();

    return $r->getCookie('assoc_aparelho_'.$linha)?->getValue();
}

/** Abre a área como APARELHO NOVO (sessão vazia), levando só o cookie dado. Devolve a etapa (null = link inválido). */
function palaEtapa($t, string $token, array $cookies = []): ?string
{
    session()->flush();
    (fn () => $this->defaultCookies = [])->call($t);
    $versao = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
    $r = $t->withCookies($cookies)->get('/associacoes/m/'.$token, ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest', 'X-Inertia-Version' => (string) $versao]);
    $r->assertOk();
    (fn () => $this->defaultCookies = [])->call($t);

    return $r->json('props.etapa');
}

it('UC-AMB-20 · "lembrar este aparelho" dispensa o PIN no mesmo aparelho; o banco guarda só o hash', function () {
    $linha = palaLinha((int) $this->a98->id);
    expect(palaEtapa($this, $this->g['token']))->toBe('pin');

    $segredo = palaEntrar($this, $this->g, $linha, true);
    expect($segredo)->toBeString()->toMatch('/^[a-f0-9]{64}$/');

    $dev = DB::table('assoc_portal_devices')->where('token_id', $linha)->first();
    expect($dev)->not->toBeNull()
        ->and((int) $dev->business_id)->toBe($this->b98)
        ->and($dev->device_hash)->toBe(hash('sha256', (string) $segredo))
        ->and(Carbon::parse($dev->remembered_until)->toDateString())->toBe('2027-01-03');

    expect(palaEtapa($this, $this->g['token'], ['assoc_aparelho_'.$linha => (string) $segredo]))->toBe('dados');

    // Controle negativo: aparelho novo sem cookie volta ao PIN; cookie forjado também.
    expect(palaEtapa($this, $this->g['token']))->toBe('pin')
        ->and(palaEtapa($this, $this->g['token'], ['assoc_aparelho_'.$linha => str_repeat('a', 64)]))->toBe('pin');

    // Passado o prazo, o PIN volta (o aparelho nunca vale mais que o prazo).
    config(['associacoes.portal.lembrar_aparelho_dias' => 10]);
    $novoSegredo = (string) palaEntrar($this, $this->g, $linha, true);
    Carbon::setTestNow('2026-12-15 10:00:00');
    expect(palaEtapa($this, $this->g['token'], ['assoc_aparelho_'.$linha => $novoSegredo]))->toBe('pin');
});

it('UC-AMB-20 · sem marcar "lembrar", nenhum aparelho é gravado e o PIN volta no aparelho novo', function () {
    $linha = palaLinha((int) $this->a98->id);
    expect(palaEntrar($this, $this->g, $linha, false))->toBeNull()
        ->and(DB::table('assoc_portal_devices')->where('token_id', $linha)->count())->toBe(0)
        ->and(palaEtapa($this, $this->g['token']))->toBe('pin');
});

it('UC-AMB-21 · revogar o link ou gerar outro derruba o aparelho lembrado', function () {
    $linha = palaLinha((int) $this->a98->id);
    $segredo = (string) palaEntrar($this, $this->g, $linha, true);
    expect(palaEtapa($this, $this->g['token'], ['assoc_aparelho_'.$linha => $segredo]))->toBe('dados');

    // A associação revoga: o link vira o estado vazio e o aparelho fica revogado no banco.
    $this->servico->revogar($this->a98);
    expect(DB::table('assoc_portal_devices')->where('token_id', $linha)->whereNull('revoked_at')->count())->toBe(0)
        ->and(palaEtapa($this, $this->g['token'], ['assoc_aparelho_'.$linha => $segredo]))->toBeNull();

    // Link novo: o aparelho lembrado do link anterior também cai.
    $g2 = $this->servico->emitir($this->a98);
    $linha2 = palaLinha((int) $this->a98->id);
    session()->flush();
    $segredo2 = (string) palaEntrar($this, $g2, $linha2, true);
    $this->servico->emitir($this->a98);
    expect(DB::table('assoc_portal_devices')->where('token_id', $linha2)->whereNull('revoked_at')->count())->toBe(0)
        ->and(palaEtapa($this, $g2['token'], ['assoc_aparelho_'.$linha2 => $segredo2]))->toBeNull();
});

it('UC-AMB-21 · desligar a associada derruba o aparelho lembrado', function () {
    $linha = palaLinha((int) $this->a98->id);
    $segredo = (string) palaEntrar($this, $this->g, $linha, true);
    expect(palaEtapa($this, $this->g['token'], ['assoc_aparelho_'.$linha => $segredo]))->toBe('dados');

    $this->actingAs($this->u98);
    session(['user.business_id' => $this->b98]);
    $this->post('/associacoes/associadas/'.$this->a98->id.'/desligar', ['desligada_em' => '2026-12-04'])->assertSessionHasNoErrors();
    expect($this->a98->fresh()->situacao)->toBe('desligada')
        ->and(DB::table('assoc_portal_devices')->where('token_id', $linha)->whereNull('revoked_at')->count())->toBe(0);

    auth()->logout();
    expect(palaEtapa($this, $this->g['token'], ['assoc_aparelho_'.$linha => $segredo]))->toBeNull();
});

it('UC-AMB-21 · cookie de outra associada ou de outra empresa não abre este link', function () {
    $linha = palaLinha((int) $this->a98->id);
    $segredo = (string) palaEntrar($this, $this->g, $linha, true);

    // Outra associada da mesma empresa, com o segredo deste aparelho no cookie do link DELA: não abre.
    $outra = palaAssociada($this->b98, (int) $this->u98->id);
    $gOutra = $this->servico->emitir($outra);
    $linhaOutra = palaLinha((int) $outra->id);
    expect(palaEtapa($this, $gOutra['token'], ['assoc_aparelho_'.$linhaOutra => $segredo]))->toBe('pin');

    // Empresa 99 (pacote ligado): o aparelho lembrado da 99 não abre o link da 98, nem o da 98 abre o da 99.
    $u99 = $this->usuarioComPermissoes([AssociacoesAcesso::PERMISSAO], $this->seededSupportClientTenant());
    $a99 = palaAssociada($this->b99, (int) $u99->id);
    $g99 = $this->servico->emitir($a99);
    $linha99 = palaLinha((int) $a99->id);
    session()->flush();
    $segredo99 = (string) palaEntrar($this, $g99, $linha99, true);
    expect((int) DB::table('assoc_portal_devices')->where('token_id', $linha99)->value('business_id'))->toBe($this->b99)
        ->and(palaEtapa($this, $this->g['token'], ['assoc_aparelho_'.$linha => $segredo99]))->toBe('pin')
        ->and(palaEtapa($this, $g99['token'], ['assoc_aparelho_'.$linha99 => $segredo]))->toBe('pin')
        // Controle positivo: cada um no seu link abre.
        ->and(palaEtapa($this, $g99['token'], ['assoc_aparelho_'.$linha99 => $segredo99]))->toBe('dados');
});

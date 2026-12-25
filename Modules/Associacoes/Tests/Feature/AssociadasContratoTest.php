<?php

declare(strict_types=1);
// @covers-us US-ASSOC-003
// @covers-us US-ASSOC-005
// Cobre UC-ASSOCI-00..09 (Modules/Associacoes/Resources/js/Pages/Associacoes/Associadas.casos.md).

use App\Facades\Menu;
use App\Services\LegacyMenuAdapter;
use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Associacoes\Entities\Associacao;
use Modules\Associacoes\Entities\Associada;
use Modules\Associacoes\Entities\ConsentimentoAssociada;
use Modules\Associacoes\Entities\Representante;
use Modules\Associacoes\Http\Controllers\AssociadasController;
use Modules\Associacoes\Http\Controllers\DataController;
use Modules\Associacoes\Services\AssociacoesAcesso;
use Modules\Associacoes\Services\Consentimentos;
use Modules\NucleoPaciente\Entities\Paciente;
use Modules\NucleoPaciente\Entities\PortalToken;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Associadas e consentimentos (US-ASSOC-003; ADR 0451 D4/D5). Tenant 98 contra o 99 (ADR 0358),
 * e associação A contra B dentro da 98. Celulares são fictícios e gerados por chamada.
 *
 * ⚠️ SKIP em SQLite: schema UltimatePOS + trigger do consentimento (LC-13 — leia assertions).
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('assoc_consentimentos')) {
        $this->markTestSkipped('Exige MySQL com as migrations do Modules/Associacoes (ADR 0358).');
    }
    $this->t98 = $this->seededTenant();
    $this->t99 = $this->seededSupportClientTenant();
    $this->b98 = (int) $this->t98->id;
    $this->b99 = (int) $this->t99->id;

    $fake = Mockery::mock(ModuleUtil::class)->makePartial();
    $fake->shouldReceive('hasThePermissionInSubscription')
        ->andReturnUsing(fn ($biz, $perm) => $perm === AssociacoesAcesso::PACOTE && in_array((int) $biz, [$this->b98, $this->b99], true));
    app()->instance(ModuleUtil::class, $fake);

    $this->a = assocdAssociacao($this->b98, 'Associação A');
    $this->b = assocdAssociacao($this->b98, 'Associação B');
    $this->diretoria = $this->usuarioComPermissoes([AssociacoesAcesso::PERMISSAO, AssociacoesAcesso::PERMISSAO_EDITAR], $this->t98);
    // Sem papel de rede (ADR 0469): quem vê todas as fichas da empresa da plataforma é o superadmin.
    config(['constants.administrator_usernames' => $this->diretoria->username]);
    $this->repA = $this->usuarioComPermissoes([AssociacoesAcesso::PERMISSAO, AssociacoesAcesso::PERMISSAO_EDITAR], $this->t98);
    // SUPERADMIN: fixture do vínculo representante → associação A.
    Representante::withoutGlobalScopes()->create(['business_id' => $this->b98, 'associacao_id' => $this->a->id, 'user_id' => $this->repA->id]);
});

function assocdAssociacao(int $biz, string $nome): Associacao
{
    // SUPERADMIN: fixture grava na empresa do teste; o alcance é provado nos asserts.
    return Associacao::withoutGlobalScopes()->create(['business_id' => $biz, 'nome' => $nome.' '.uniqid(), 'cidade' => 'Cidade Fixture']);
}

function assocdComo($t, $user): void
{
    $t->actingAs($user);
    session(['user.business_id' => (int) $user->business_id]);
}

/** Celular fictício e único por chamada (nunca número real). */
function assocdCelular(): string
{
    return '4890'.str_pad((string) random_int(0, 9999999), 7, '0', STR_PAD_LEFT);
}

function assocdContato(int $biz, int $criadoPor, ?string $celular = null): int
{
    return (int) DB::table('contacts')->insertGetId([
        'business_id' => $biz, 'type' => 'customer', 'name' => 'Associada Fixture '.uniqid(),
        'mobile' => $celular ?? assocdCelular(), 'contact_status' => 'active', 'created_by' => $criadoPor,
        'created_at' => now(), 'updated_at' => now(),
    ]);
}

function assocdAssociada(int $biz, int $associacaoId, int $contactId): Associada
{
    // SUPERADMIN: fixture direto no banco, sem passar pela rota.
    return Associada::withoutGlobalScopes()->create([
        'business_id' => $biz, 'associacao_id' => $associacaoId, 'contact_id' => $contactId,
        'entrou_em' => now()->toDateString(), 'situacao' => 'ativa',
    ]);
}

/** Props deferidas da lista, como o cliente Inertia pede (partial reload). */
function assocdLista($t, array $query = []): array
{
    $versao = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
    $r = $t->withHeaders([
        'X-Inertia' => 'true',
        'X-Inertia-Version' => (string) $versao,
        'X-Requested-With' => 'XMLHttpRequest',
        'X-Inertia-Partial-Component' => 'Associacoes/Associadas',
        'X-Inertia-Partial-Data' => 'associadas,associacoes',
    ])->get('/associacoes/associadas'.($query ? '?'.http_build_query($query) : ''));
    $r->assertOk();

    return (array) $r->json('props');
}

it('UC-ASSOCI-00 · o item "Associadas" aparece no menu para quem tem acesso, e some sem o pacote', function () {
    $menu = function ($user) {
        assocdComo($this, $user);
        Menu::create('admin-sidebar-menu', fn ($m) => $m);
        (new DataController())->modifyAdminMenu();

        // Sem escapar as barras: com o json_encode padrão o href vira "\/associacoes\/associadas" e o
        // assert positivo cai enquanto o negativo passa vazio (medido na 1ª rodada da lane).
        return json_encode((new LegacyMenuAdapter())->build(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    };

    expect($menu($this->repA))->toContain('/associacoes/associadas');

    // Controle negativo: mesma pessoa, empresa sem o pacote.
    $fake = Mockery::mock(ModuleUtil::class)->makePartial();
    $fake->shouldReceive('hasThePermissionInSubscription')->andReturn(false);
    app()->instance(ModuleUtil::class, $fake);
    expect($menu($this->repA))->not->toContain('/associacoes/associadas');
});

it('UC-ASSOCI-01 · cadastra com contato novo e grava os aceites marcados na versão da config, nunca a do request', function () {
    config(['associacoes.consentimento_versoes.associada' => '7']);
    assocdComo($this, $this->diretoria);
    $celular = assocdCelular();

    $this->post('/associacoes/associadas', [
        'associacao_id' => $this->a->id,
        'entrou_em' => now()->toDateString(),
        'novo_contato' => ['nome' => 'Associada Nova', 'telefone' => $celular, 'cidade' => 'Tubarão'],
        // `visivel_rede` no request é ignorado: a finalidade saiu da config (ADR 0469).
        'consentimentos' => ['associada' => true, 'whatsapp' => true, 'visivel_rede' => true],
        'versao' => '999',
    ])->assertSessionHasNoErrors()->assertRedirect();

    $contato = DB::table('contacts')->where('business_id', $this->b98)->where('mobile', $celular)->first();
    expect($contato)->not->toBeNull()->and($contato->type)->toBe('customer')->and($contato->contact_type)->toBe('person');
    $associada = Associada::query()->where('contact_id', $contato->id)->firstOrFail();
    expect((int) $associada->associacao_id)->toBe((int) $this->a->id)->and($associada->situacao)->toBe('ativa');

    $aceites = ConsentimentoAssociada::query()->where('associada_id', $associada->id)->pluck('versao', 'finalidade')->all();
    expect($aceites)->toBe(['associada' => '7', 'whatsapp' => '1']);

    // Celular repetido na empresa: recusado, nada nasce.
    $this->post('/associacoes/associadas', [
        'associacao_id' => $this->a->id, 'entrou_em' => now()->toDateString(),
        'novo_contato' => ['nome' => 'Outra', 'telefone' => $celular], 'consentimentos' => ['associada' => true],
    ])->assertSessionHasErrors('novo_contato.telefone');
    expect(DB::table('contacts')->where('business_id', $this->b98)->where('mobile', $celular)->count())->toBe(1);
});

it('UC-ASSOCI-02 · empresa 99 não vê nem cadastra associada da 98', function () {
    $contato98 = assocdContato($this->b98, $this->diretoria->id);
    $associada98 = assocdAssociada($this->b98, (int) $this->a->id, $contato98);
    $u99 = $this->usuarioComPermissoes([AssociacoesAcesso::PERMISSAO, AssociacoesAcesso::PERMISSAO_EDITAR], $this->t99);

    assocdComo($this, $u99);
    $ids = array_column(assocdLista($this)['associadas'], 'id');
    expect($ids)->not->toContain((int) $associada98->id);

    // Associação e contato da 98 não servem para cadastrar na 99.
    $this->post('/associacoes/associadas', [
        'associacao_id' => $this->a->id, 'entrou_em' => now()->toDateString(),
        'contact_id' => assocdContato($this->b98, $this->diretoria->id), 'consentimentos' => ['associada' => true],
    ])->assertSessionHasErrors(['associacao_id', 'contact_id']);
    $this->post('/associacoes/associadas/'.$associada98->id.'/desligar', ['desligada_em' => now()->toDateString()])->assertNotFound();

    // Controle positivo: o representante da associação A, na 98, vê a mesma associada.
    assocdComo($this, $this->repA);
    expect(array_column(assocdLista($this)['associadas'], 'id'))->toContain((int) $associada98->id);
});

it('UC-ASSOCI-03 · representante vê e cadastra só na associação dele', function () {
    $naA = assocdAssociada($this->b98, (int) $this->a->id, assocdContato($this->b98, $this->diretoria->id));
    $naB = assocdAssociada($this->b98, (int) $this->b->id, assocdContato($this->b98, $this->diretoria->id));

    assocdComo($this, $this->repA);
    $props = assocdLista($this);
    expect(array_column($props['associadas'], 'id'))->toContain((int) $naA->id)->not->toContain((int) $naB->id)
        ->and(array_column($props['associacoes'], 'id'))->toBe([(int) $this->a->id]);

    $contato = assocdContato($this->b98, $this->diretoria->id);
    $this->post('/associacoes/associadas', [
        'associacao_id' => $this->b->id, 'entrou_em' => now()->toDateString(),
        'contact_id' => $contato, 'consentimentos' => ['associada' => true],
    ])->assertForbidden();
    expect(Associada::query()->where('contact_id', $contato)->exists())->toBeFalse();
    $this->post('/associacoes/associadas/'.$naB->id.'/desligar', ['desligada_em' => now()->toDateString()])->assertNotFound();

    // Controle positivo: na associação dele, o mesmo contato entra.
    $this->post('/associacoes/associadas', [
        'associacao_id' => $this->a->id, 'entrou_em' => now()->toDateString(),
        'contact_id' => $contato, 'consentimentos' => ['associada' => true],
    ])->assertSessionHasNoErrors();
    expect(Associada::query()->where('contact_id', $contato)->exists())->toBeTrue();
});

it('UC-ASSOCI-04 · celular sai mascarado; na empresa da plataforma, o superadmin vê a linha (acesso geral) e o aceite antigo de rede não muda nada', function () {
    $celular = '48912345678';
    $contato = assocdContato($this->b98, $this->diretoria->id, $celular);
    $associada = assocdAssociada($this->b98, (int) $this->a->id, $contato);
    // Aceite `visivel_rede` gravado antes da ADR 0469: fica na tabela, mas não tem efeito.
    // SUPERADMIN: fixture do aceite antigo.
    ConsentimentoAssociada::withoutGlobalScopes()->create([
        'business_id' => $this->b98, 'associada_id' => $associada->id, 'finalidade' => 'visivel_rede',
        'versao' => '1', 'concedido_em' => now()->subMonth(), 'canal' => 'cadastro',
    ]);

    // Decisão do [W] em 2026-12-03: o superadmin da plataforma tem acesso geral; o celular segue mascarado.
    assocdComo($this, $this->diretoria);
    expect(collect(assocdLista($this)['associadas'])->firstWhere('id', (int) $associada->id))->not->toBeNull()
        ->and(json_encode(assocdLista($this)))->not->toContain($celular);

    // O representante da associação vê o nome, com o celular mascarado.
    assocdComo($this, $this->repA);
    $linha = collect(assocdLista($this)['associadas'])->firstWhere('id', (int) $associada->id);
    expect($linha)->not->toBeNull()
        ->and($linha['nome'])->not->toBe('')
        ->and($linha['celular'])->toBe('(48) 9****-**78')
        ->and($linha['autorizacoes'])->not->toHaveKey('visivel_rede')
        ->and(json_encode(assocdLista($this)))->not->toContain($celular);

    expect(AssociadasController::mascarar('+55 (48) 99876-5432'))->toBe('(48) 9****-**32')
        ->and(AssociadasController::mascarar(''))->toBe('');
});

it('UC-ASSOCI-05 · sem o aceite "fazer parte da associação" o cadastro é recusado', function () {
    assocdComo($this, $this->diretoria);
    $contato = assocdContato($this->b98, $this->diretoria->id);

    $this->post('/associacoes/associadas', [
        'associacao_id' => $this->a->id, 'entrou_em' => now()->toDateString(),
        'contact_id' => $contato, 'consentimentos' => ['associada' => false, 'whatsapp' => true],
    ])->assertSessionHasErrors('consentimentos.associada');
    expect(Associada::query()->where('contact_id', $contato)->exists())->toBeFalse();
});

it('UC-ASSOCI-06 · desligar guarda situação e data; consentimento não se apaga, só revoga', function () {
    $associada = assocdAssociada($this->b98, (int) $this->a->id, assocdContato($this->b98, $this->diretoria->id));
    $servico = app(Consentimentos::class);
    $servico->conceder($associada, Consentimentos::ASSOCIADA, 'cadastro');
    expect($servico->conceder($associada, Consentimentos::ASSOCIADA, 'cadastro')['criado'])->toBeFalse()
        ->and($servico->vigente($associada, Consentimentos::ASSOCIADA))->toBeTrue();

    assocdComo($this, $this->repA);
    $this->post('/associacoes/associadas/'.$associada->id.'/desligar', ['desligada_em' => '2026-11-01'])->assertSessionHasNoErrors();
    $associada->refresh();
    expect($associada->situacao)->toBe('desligada')->and($associada->desligada_em->toDateString())->toBe('2026-11-01');
    // Repetir não muda a data do primeiro desligamento.
    $this->post('/associacoes/associadas/'.$associada->id.'/desligar', ['desligada_em' => '2026-11-05']);
    expect($associada->fresh()->desligada_em->toDateString())->toBe('2026-11-01');

    expect($servico->revogar($associada, Consentimentos::ASSOCIADA))->toBe(1)
        ->and($servico->vigente($associada, Consentimentos::ASSOCIADA))->toBeFalse();
    $linha = ConsentimentoAssociada::query()->where('associada_id', $associada->id)->firstOrFail();
    expect($linha->revoked_at)->not->toBeNull()
        ->and(fn () => $linha->delete())->toThrow(LogicException::class);
    // E o banco também recusa (trigger), por fora do Model.
    expect(fn () => DB::table('assoc_consentimentos')->where('id', $linha->id)->delete())->toThrow(\Illuminate\Database\QueryException::class);
    expect(ConsentimentoAssociada::query()->whereKey($linha->id)->exists())->toBeTrue();
});

it('UC-ASSOCI-07 · sem associacoes.editar não cadastra nem desliga, mas vê a lista', function () {
    $leitor = $this->usuarioComPermissoes([AssociacoesAcesso::PERMISSAO], $this->t98);
    $associada = assocdAssociada($this->b98, (int) $this->a->id, assocdContato($this->b98, $this->diretoria->id));
    // Na empresa da plataforma só o representante vê a associada (ADR 0469): o leitor representa a A.
    // SUPERADMIN: fixture do vínculo.
    Representante::withoutGlobalScopes()->create(['business_id' => $this->b98, 'associacao_id' => $this->a->id, 'user_id' => $leitor->id]);

    assocdComo($this, $leitor);
    expect(array_column(assocdLista($this)['associadas'], 'id'))->toContain((int) $associada->id);
    $this->post('/associacoes/associadas', [
        'associacao_id' => $this->a->id, 'entrou_em' => now()->toDateString(),
        'contact_id' => assocdContato($this->b98, $this->diretoria->id), 'consentimentos' => ['associada' => true],
    ])->assertForbidden();
    $this->post('/associacoes/associadas/'.$associada->id.'/desligar', ['desligada_em' => now()->toDateString()])->assertForbidden();
    $this->getJson('/associacoes/associadas/contatos?q=a')->assertForbidden();
    expect($associada->fresh()->situacao)->toBe('ativa');
});

it('UC-ASSOCI-08 · a lista mostra as autorizações por finalidade e quem edita retira uma opcional, sem apagar', function () {
    $associada = assocdAssociada($this->b98, (int) $this->a->id, assocdContato($this->b98, $this->diretoria->id));
    $naB = assocdAssociada($this->b98, (int) $this->b->id, assocdContato($this->b98, $this->diretoria->id));
    $servico = app(Consentimentos::class);
    foreach ([$associada, $naB] as $x) {
        $servico->conceder($x, Consentimentos::ASSOCIADA, 'cadastro');
        $servico->conceder($x, Consentimentos::WHATSAPP, 'cadastro');
    }

    assocdComo($this, $this->repA);
    $linha = collect(assocdLista($this)['associadas'])->firstWhere('id', (int) $associada->id);
    // ADR 0469: `visivel_rede` não é mais finalidade; a lista só traz as que a config oferece.
    // US-ASSOC-020: `dossie_saude` também é finalidade da config; sem aceite, vem false.
    expect($linha['autorizacoes'])->toBe(['associada' => true, 'whatsapp' => true, 'dossie_saude' => false]);

    $this->post('/associacoes/associadas/'.$associada->id.'/consentimentos/whatsapp/revogar')->assertSessionHasNoErrors()->assertRedirect();
    expect($servico->vigente($associada, Consentimentos::WHATSAPP))->toBeFalse()
        ->and(ConsentimentoAssociada::query()->where('associada_id', $associada->id)->where('finalidade', 'whatsapp')->whereNotNull('revoked_at')->exists())->toBeTrue();
    $linha = collect(assocdLista($this)['associadas'])->firstWhere('id', (int) $associada->id);
    expect($linha['autorizacoes']['whatsapp'])->toBeFalse()->and($linha['autorizacoes']['associada'])->toBeTrue();

    // "Fazer parte" não se retira aqui (é Desligar), nem finalidade fora da lista da config.
    $this->post('/associacoes/associadas/'.$associada->id.'/consentimentos/associada/revogar')->assertSessionHasErrors('finalidade');
    $this->post('/associacoes/associadas/'.$associada->id.'/consentimentos/inventada/revogar')->assertSessionHasErrors('finalidade');
    expect($servico->vigente($associada, Consentimentos::ASSOCIADA))->toBeTrue();

    // Alcance D4: o representante de A não mexe na associada de B; a empresa 99 não alcança a 98.
    $this->post('/associacoes/associadas/'.$naB->id.'/consentimentos/whatsapp/revogar')->assertNotFound();
    $u99 = $this->usuarioComPermissoes([AssociacoesAcesso::PERMISSAO, AssociacoesAcesso::PERMISSAO_EDITAR], $this->t99);
    assocdComo($this, $u99);
    $this->post('/associacoes/associadas/'.$naB->id.'/consentimentos/whatsapp/revogar')->assertNotFound();
    // Sem associacoes.editar: 403.
    $leitor = $this->usuarioComPermissoes([AssociacoesAcesso::PERMISSAO], $this->t98);
    assocdComo($this, $leitor);
    $this->post('/associacoes/associadas/'.$naB->id.'/consentimentos/whatsapp/revogar')->assertForbidden();
    expect($servico->vigente($naB, Consentimentos::WHATSAPP))->toBeTrue();

    // Controle positivo: o superadmin (suporte, na empresa da plataforma) retira a da associação B.
    assocdComo($this, $this->diretoria);
    $this->post('/associacoes/associadas/'.$naB->id.'/consentimentos/whatsapp/revogar')->assertSessionHasNoErrors();
    expect($servico->vigente($naB, Consentimentos::WHATSAPP))->toBeFalse();
});
it('UC-ASSOCI-09 · a tela gera e revoga o link + PIN da área da associada; a lista só diz até quando vale', function () {
    // Desde 2026-12-05 ([W]) o único link é o do app do paciente (`/paciente/{token}`, ADR 0488).
    if (! Schema::hasTable('np_pacientes') || ! Schema::hasTable('fisio_portal_tokens')) {
        $this->markTestSkipped('Exige as migrations do NucleoPaciente e do Fisio (link do app).');
    }
    $associada = assocdAssociada($this->b98, (int) $this->a->id, assocdContato($this->b98, $this->diretoria->id));
    $naB = assocdAssociada($this->b98, (int) $this->b->id, assocdContato($this->b98, $this->diretoria->id));
    app(Consentimentos::class)->conceder($associada, Consentimentos::ASSOCIADA, 'cadastro');

    assocdComo($this, $this->repA);
    $linha = collect(assocdLista($this)['associadas'])->firstWhere('id', (int) $associada->id);
    expect($linha)->toHaveKey('area_ate')->and($linha['area_ate'])->toBeNull();

    // Gerar: link do app do paciente no site da Uniafibro e PIN de 4 dígitos, uma vez só.
    $r = $this->postJson('/associacoes/associadas/'.$associada->id.'/portal')->assertCreated();
    expect((string) $r->json('link'))->toStartWith(rtrim((string) config('associacoes.portal.url_base'), '/').'/paciente/')
        ->and((string) $r->json('link'))->not->toContain('/associacoes/m/')
        ->and((string) $r->json('pin'))->toMatch('/^\d{4}$/');
    $token = (string) str((string) $r->json('link'))->afterLast('/paciente/');
    // SUPERADMIN: leitura de conferência na empresa do teste.
    $paciente = Paciente::withoutGlobalScopes()->where('business_id', $this->b98)->where('contact_id', (int) $associada->contact_id)->firstOrFail();
    $tokensDoPaciente = fn () => PortalToken::withoutGlobalScopes()->where('business_id', $this->b98)->where('patient_id', (int) $paciente->id); // SUPERADMIN: idem.

    // A lista diz só até quando vale: nem token, nem PIN, nem hash.
    $props = assocdLista($this);
    $linha = collect($props['associadas'])->firstWhere('id', (int) $associada->id);
    expect($linha['area_ate'])->toBe((string) $r->json('expira_em'));
    $bruto = json_encode($props['associadas']);
    expect($bruto)->not->toContain($token)->not->toContain('"'.$r->json('pin').'"')->not->toContain('hash');

    // Gerar de novo derruba o anterior; fica um link vivo só.
    $this->postJson('/associacoes/associadas/'.$associada->id.'/portal')->assertCreated();
    expect($tokensDoPaciente()->whereNull('revoked_at')->count())->toBe(1);

    // Alcance D4 e empresa: o representante de A não gera para B; a 99 não alcança a 98; sem editar, 403.
    $this->postJson('/associacoes/associadas/'.$naB->id.'/portal')->assertNotFound();
    $u99 = $this->usuarioComPermissoes([AssociacoesAcesso::PERMISSAO, AssociacoesAcesso::PERMISSAO_EDITAR], $this->t99);
    assocdComo($this, $u99);
    $this->postJson('/associacoes/associadas/'.$associada->id.'/portal')->assertNotFound();
    $leitor = $this->usuarioComPermissoes([AssociacoesAcesso::PERMISSAO], $this->t98);
    assocdComo($this, $leitor);
    $this->postJson('/associacoes/associadas/'.$associada->id.'/portal')->assertForbidden();
    $this->deleteJson('/associacoes/associadas/'.$associada->id.'/portal')->assertForbidden();

    // Revogar fecha a área: a lista volta a "sem link ativo", e a linha continua no banco.
    assocdComo($this, $this->repA);
    $this->deleteJson('/associacoes/associadas/'.$associada->id.'/portal')->assertOk();
    $linha = collect(assocdLista($this)['associadas'])->firstWhere('id', (int) $associada->id);
    expect($linha['area_ate'])->toBeNull()
        ->and($tokensDoPaciente()->whereNull('revoked_at')->count())->toBe(0)
        ->and($tokensDoPaciente()->count())->toBe(2);
});

it('dossiê do paciente na empresa da plataforma: o representante e o superadmin abrem (com registro); o aceite antigo de rede não abre nada', function () {
    $associada = assocdAssociada($this->b98, (int) $this->a->id, assocdContato($this->b98, $this->diretoria->id));
    // SUPERADMIN: fixture do aceite antigo `visivel_rede` (gravado antes da ADR 0469).
    ConsentimentoAssociada::withoutGlobalScopes()->create([
        'business_id' => $this->b98, 'associada_id' => $associada->id, 'finalidade' => 'visivel_rede',
        'versao' => '1', 'concedido_em' => now()->subMonth(), 'canal' => 'cadastro',
    ]);

    // Decisão do [W] em 2026-12-03: o superadmin da plataforma abre, e a abertura fica registrada.
    assocdComo($this, $this->diretoria);
    $this->get('/associacoes/associadas/'.$associada->id.'/dossie')->assertOk();
    expect(\Spatie\Activitylog\Models\Activity::query()->where('event', 'dossie_aberto_plataforma')->where('subject_id', $associada->id)->exists())->toBeTrue();

    // Quem representa a associação abre.
    assocdComo($this, $this->repA);
    $this->get('/associacoes/associadas/'.$associada->id.'/dossie')->assertOk();
});
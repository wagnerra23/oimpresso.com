<?php

declare(strict_types=1);
// @covers-us US-ASSOC-032
// Cobre UC-ASSOCX-00..02 (Dossie.casos.md), UC-ASSOCD-05..06 (Documentos.casos.md), UC-ASSOCM-07..08
// (Mensalidades.casos.md), UC-ASSOCI-19..20 (Associadas.casos.md), UC-ASSOCG-11..13 (Assembleias.casos.md),
// UC-ASSOCL-03 (Lembretes.casos.md) e UC-AMB-17 (Public/Membro.casos.md). ADR 0470.

use App\Utils\ModuleUtil;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Associacoes\Entities\Assembleia;
use Modules\Associacoes\Entities\Associacao;
use Modules\Associacoes\Entities\Associada;
use Modules\Associacoes\Http\Controllers\DossieController;
use Modules\Associacoes\Services\AssociacoesAcesso;
use Modules\Associacoes\Services\MensalidadesDaAssociada;
use Modules\Associacoes\Services\LinkDoAppDaAssociada;
use Modules\Financeiro\Contracts\CriaTituloAReceber;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Gestão da associação completa (US-ASSOC-032): dossiê no visual aprovado, telas vazias, chaves da
 * convocação (WhatsApp só prepara a mensagem; portal) e a regra da mensalidade com "Conta que recebe"
 * e "Gerar para novas associadas". A 98 e a 99 são duas associações-empresa (ADR 0358). Valores fictícios.
 *
 * ⚠️ SKIP em SQLite: schema UltimatePOS (LC-13). A lane é a de MySQL.
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasColumn('assoc_assembleias', 'mostrar_no_portal')) {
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

    // SUPERADMIN: a ficha de cada empresa-associação, gravada direto na empresa do teste.
    $this->a98 = Associacao::withoutGlobalScopes()->create(['business_id' => $this->b98, 'nome' => 'Associação Completa 98 '.uniqid(), 'cidade' => 'Cidade Fixture', 'mensalidade_valor' => 30, 'mensalidade_dia' => 10]);
    // SUPERADMIN: idem, na 99.
    $this->a99 = Associacao::withoutGlobalScopes()->create(['business_id' => $this->b99, 'nome' => 'Associação Completa 99 '.uniqid(), 'cidade' => 'Cidade Fixture']);
    $perms = [AssociacoesAcesso::PERMISSAO, AssociacoesAcesso::PERMISSAO_EDITAR];
    $this->editor98 = $this->usuarioComPermissoes($perms, $this->t98);
    $this->leitor98 = $this->usuarioComPermissoes([AssociacoesAcesso::PERMISSAO], $this->t98);
    $this->editor99 = $this->usuarioComPermissoes($perms, $this->t99);
});

/** A mensalidade gerada pode vencer no mês que vem, conforme o dia em que o teste roda. @return list<int> */
function agccAdiantar(Associada $a): array
{
    $s = app(MensalidadesDaAssociada::class);
    $t = $s->adiantavel($s->titulosDeMensalidade((int) $a->business_id, [(int) $a->contact_id]));

    return $t === null ? [] : [$t['id']];
}

function agccComo($t, $user): void
{
    $t->actingAs($user);
    session(['user.business_id' => (int) $user->business_id]);
}

function agccAssociada(int $biz, int $associacaoId, int $criadoPor): Associada
{
    $contato = (int) DB::table('contacts')->insertGetId([
        'business_id' => $biz, 'type' => 'customer', 'name' => 'Associada Completa '.uniqid(),
        'mobile' => '4891'.str_pad((string) random_int(0, 9999999), 7, '0', STR_PAD_LEFT),
        'contact_status' => 'active', 'created_by' => $criadoPor, 'created_at' => now(), 'updated_at' => now(),
    ]);

    // SUPERADMIN: fixture direto no banco.
    return Associada::withoutGlobalScopes()->create([
        'business_id' => $biz, 'associacao_id' => $associacaoId, 'contact_id' => $contato,
        'entrou_em' => now()->subMonths(2)->toDateString(), 'situacao' => 'ativa',
    ]);
}

/** @param array<string, mixed> $extra */
function agccAssembleia(int $biz, int $associacaoId, array $extra = []): Assembleia
{
    // SUPERADMIN: fixture da assembleia na empresa do teste.
    return Assembleia::withoutGlobalScopes()->create($extra + [
        'business_id' => $biz, 'associacao_id' => $associacaoId, 'tipo' => 'ordinaria', 'data' => now()->addDays(5)->setTime(14, 0),
        'local' => 'Sede Fixture', 'pauta' => "1. Contas\n2. Eleição", 'situacao' => 'convocada',
    ]);
}

function agccProps($t, string $url, string $componente, ?string $prop = null): array
{
    $versao = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
    $h = ['X-Inertia' => 'true', 'X-Inertia-Version' => (string) $versao, 'X-Requested-With' => 'XMLHttpRequest'];
    if ($prop !== null) {
        $h += ['X-Inertia-Partial-Component' => $componente, 'X-Inertia-Partial-Data' => $prop];
    }
    $r = $t->withHeaders($h)->get($url);
    $r->assertOk();
    expect($r->json('component'))->toBe($componente);

    return (array) $r->json('props');
}

function agccFinanceiro(): bool
{
    return Schema::hasTable('rb_subscriptions') && Schema::hasTable('fin_titulos') && app()->bound(CriaTituloAReceber::class);
}

/** Conta bancária do Financeiro (accounts + fin_contas_bancarias) na empresa dada. */
function agccConta(int $biz, int $criadoPor): int
{
    $account = (int) DB::table('accounts')->insertGetId([
        'business_id' => $biz, 'name' => 'Conta Fixture '.uniqid(), 'account_number' => 'N'.uniqid(),
        'created_by' => $criadoPor, 'is_closed' => 0, 'created_at' => now(), 'updated_at' => now(),
    ]);

    return (int) DB::table('fin_contas_bancarias')->insertGetId([
        'business_id' => $biz, 'account_id' => $account, 'banco_codigo' => '077', 'agencia' => '0001', 'carteira' => '112',
        'beneficiario_documento' => '00000000000191', 'beneficiario_razao_social' => 'Associação Fixture',
        'ativo_para_boleto' => false, 'created_at' => now(), 'updated_at' => now(),
    ]);
}

function agccTela(string $arquivo): string
{
    return (string) file_get_contents(base_path('Modules/Associacoes/Resources/js/Pages/Associacoes/'.$arquivo));
}
// ── Dossiê da associação ───────────────────────────────────────────────────

it('UC-ASSOCX-00 · o dossiê traz o retrato da gestão: associadas, diretoria, finanças e assembleias, da empresa da sessão', function () {
    DB::table('assoc_associacoes')->where('id', $this->a98->id)->update(['plano' => 'premium', 'diretoria' => json_encode([['cargo' => 'Presidente', 'nome' => 'Presidente Fixture']])]);
    agccAssociada($this->b98, (int) $this->a98->id, (int) $this->editor98->id);
    $asmb = agccAssembleia($this->b98, (int) $this->a98->id);
    agccAssembleia($this->b99, (int) $this->a99->id);
    agccComo($this, $this->editor98);

    $g = agccProps($this, "/associacoes/{$this->a98->id}/dossie", 'Associacoes/Dossie')['gestao'];
    expect($g['ativas'])->toBe(1)
        ->and($g['diretoria'][0]['nome'])->toBe('Presidente Fixture')
        ->and(collect($g['assembleias'])->pluck('id')->all())->toBe([(int) $asmb->id])
        ->and($g['proxima_assembleia'])->toBe($asmb->data->format('Y-m-d\TH:i'))
        ->and($g['financas'])->toHaveKeys(['mes', 'previsto', 'recebido', 'em_aberto', 'inadimplentes', 'regra_valor', 'conta'])
        ->and($g['financas']['regra_valor'])->toEqual(30.0)
        ->and($g['atualizado_em'])->toBe(now()->toDateString());
    // A tela monta o retrato com as peças do dossiê comum (US-ASSOC-023), sem componente paralelo.
    expect(agccTela('Dossie.tsx'))->toContain("from '@/Components/shared/Dossie'")->toContain('DossieCabecalho')->toContain('origem="Financeiro · mensalidades"');
});

it('UC-ASSOCX-01 · MROSC (Lei 13.019, art. 33, V, a): Município 1 ano, Distrito Federal 2, Estado e União 3', function () {
    $m = DossieController::mrosc(CarbonImmutable::parse('2024-03-12'), CarbonImmutable::parse('2026-12-02'));
    expect(array_column($m, 'ente'))->toBe(['Município', 'Distrito Federal', 'Estado', 'União'])
        ->and(array_column($m, 'anos'))->toBe([1, 2, 3, 3])
        ->and(array_column($m, 'pode'))->toBe([true, true, false, false])
        ->and(array_column($m, 'a_partir_de'))->toBe(['2025-03-12', '2026-03-12', '2027-03-12', '2027-03-12']);
});

it('UC-ASSOCX-02 · a 99 não abre o dossiê da 98 e associação sem Premium não abre o dela', function () {
    DB::table('assoc_associacoes')->where('id', $this->a98->id)->update(['plano' => 'premium']);
    agccComo($this, $this->editor99);
    $this->get("/associacoes/{$this->a98->id}/dossie")->assertNotFound();
    $this->get("/associacoes/{$this->a99->id}/dossie")->assertForbidden();
});

// ── Regra da mensalidade: conta que recebe e gerar para novas ──────────────

it('UC-ASSOCD-05 · a regra grava a conta que recebe (só conta do Financeiro da empresa) e "gerar para novas"', function () {
    if (! Schema::hasTable('fin_contas_bancarias') || ! Schema::hasTable('accounts')) {
        $this->markTestSkipped('Exige o Financeiro.');
    }
    $minha = agccConta($this->b98, (int) $this->editor98->id);
    $alheia = agccConta($this->b99, (int) $this->editor99->id);
    agccComo($this, $this->editor98);

    $this->post("/associacoes/{$this->a98->id}/mensalidade-regra", ['mensalidade_valor' => 30, 'mensalidade_dia' => 10, 'mensalidade_conta_id' => $alheia])
        ->assertSessionHasErrors('mensalidade_conta_id');
    $this->post("/associacoes/{$this->a98->id}/mensalidade-regra", ['mensalidade_valor' => 30, 'mensalidade_dia' => 10, 'mensalidade_conta_id' => $minha, 'mensalidade_auto' => true])
        ->assertSessionHasNoErrors();
    expect($this->a98->fresh()->mensalidade_conta_id)->toBe($minha)->and($this->a98->fresh()->mensalidade_auto)->toBeTrue();
    // Quem manda só valor e dia não mexe na conta nem na chave.
    $this->post("/associacoes/{$this->a98->id}/mensalidade-regra", ['mensalidade_valor' => 32, 'mensalidade_dia' => 10])->assertSessionHasNoErrors();
    expect($this->a98->fresh()->mensalidade_conta_id)->toBe($minha)->and($this->a98->fresh()->mensalidade_auto)->toBeTrue();

    $ficha = agccProps($this, '/associacoes', 'Associacoes/Painel', 'ficha')['ficha'];
    expect($ficha['regra']['conta_id'])->toBe($minha)->and($ficha['regra']['auto'])->toBeTrue()
        ->and(collect($ficha['contas'])->pluck('id')->all())->toContain($minha)->not->toContain($alheia);
});

it('UC-ASSOCD-06 · sem documento, Documentos e diretoria abre vazia com o próximo passo', function () {
    agccComo($this, $this->editor98);
    expect(agccProps($this, '/associacoes/documentos', 'Associacoes/Documentos')['documentos'])->toBe([]);
    expect(agccTela('Documentos.tsx'))->toContain('VazioPrimeiraVez')->toContain('Enviar documento');
});

it('UC-ASSOCM-07 · "Marcar como pago" baixa na conta que recebe; conta apagada volta para a primeira da empresa', function () {
    if (! Schema::hasTable('fin_contas_bancarias') || ! Schema::hasTable('accounts')) {
        $this->markTestSkipped('Exige o Financeiro.');
    }
    agccConta($this->b98, (int) $this->editor98->id);
    $escolhida = agccConta($this->b98, (int) $this->editor98->id);
    DB::table('assoc_associacoes')->where('id', $this->a98->id)->update(['mensalidade_conta_id' => $escolhida]);
    $servico = app(MensalidadesDaAssociada::class);
    expect($servico->contaQueRecebe($this->b98, (int) $this->a98->id))->toBe($escolhida);

    if (agccFinanceiro()) {
        $a = agccAssociada($this->b98, (int) $this->a98->id, (int) $this->editor98->id);
        agccComo($this, $this->editor98);
        $servico->gerar($a);
        $this->post('/associacoes/mensalidades/lote', ['acao' => 'pagar', 'associadas' => [$a->id], 'adiantar' => agccAdiantar($a)])->assertSessionHasNoErrors();
        $titulo = DB::table('fin_titulos')->where('business_id', $this->b98)->where('cliente_id', $a->contact_id)->where('origem_chave', 'like', 'recurring:%')->value('id');
        expect(DB::table('fin_titulo_baixas')->where('business_id', $this->b98)->where('titulo_id', $titulo)->value('conta_bancaria_id'))->toBe($escolhida);
    }

    // Conta escolhida apagada: volta para a primeira conta ativa da empresa (regra anterior).
    DB::table('fin_contas_bancarias')->where('id', $escolhida)->update(['deleted_at' => now()]);
    $ativas = DB::table('fin_contas_bancarias')->where('business_id', $this->b98)->whereNull('deleted_at')->pluck('id')->map('intval')->all();
    expect($servico->contaQueRecebe($this->b98, (int) $this->a98->id))->not->toBe($escolhida)->toBeIn($ativas);
});

it('UC-ASSOCM-08 · sem conta no Financeiro a tela Mensalidades avisa (tem_conta = false)', function () {
    if (Schema::hasTable('fin_contas_bancarias') && DB::table('fin_contas_bancarias')->where('business_id', $this->b99)->whereNull('deleted_at')->exists()) {
        $this->markTestSkipped('A empresa 99 do seed já tem conta bancária.');
    }
    agccComo($this, $this->editor99);
    $props = agccProps($this, '/associacoes/mensalidades', 'Associacoes/Mensalidades');
    expect($props['tem_conta'])->toBeFalse()->and($props['linhas'])->toBe([]);
    expect(agccTela('Mensalidades.tsx'))->toContain('AvisoSemContaBancaria')->toContain('VazioSemResultado')->toContain('VazioPrimeiraVez');
});
// ── Associadas: gerar para novas e lista vazia ─────────────────────────────

it('UC-ASSOCI-19 · com "Gerar para novas associadas" ligado, a associada cadastrada já sai com a mensalidade', function () {
    $cadastrar = fn (string $nome) => $this->post('/associacoes/associadas', [
        'associacao_id' => $this->a98->id, 'entrou_em' => now()->toDateString(),
        'novo_contato' => ['nome' => $nome, 'telefone' => '4899'.str_pad((string) random_int(0, 9999999), 7, '0', STR_PAD_LEFT), 'cidade' => 'Cidade Fixture'],
        'consentimentos' => ['associada' => true],
    ]);
    $assinaturas = fn (string $nome) => Schema::hasTable('rb_subscriptions') ? DB::table('rb_subscriptions as s')->join('contacts as c', 'c.id', '=', 's.contact_id')
        ->where('s.business_id', $this->b98)->where('c.name', $nome)->count() : 0;
    agccComo($this, $this->editor98);

    // Desligada (padrão): só o cadastro.
    $sem = 'Sem Auto '.uniqid();
    $cadastrar($sem)->assertSessionHasNoErrors();
    expect($assinaturas($sem))->toBe(0);

    DB::table('assoc_associacoes')->where('id', $this->a98->id)->update(['mensalidade_auto' => true]);
    $com = 'Com Auto '.uniqid();
    $r = $cadastrar($com)->assertSessionHasNoErrors();
    expect(DB::table('assoc_associadas as a')->join('contacts as c', 'c.id', '=', 'a.contact_id')->where('a.business_id', $this->b98)->where('c.name', $com)->exists())->toBeTrue();
    if (agccFinanceiro()) {
        expect($assinaturas($com))->toBe(1);
    } else {
        // Sem Financeiro o cadastro fica e a tela diz por que a mensalidade não saiu.
        $r->assertSessionHas('warning');
    }
});

it('UC-ASSOCI-20 · sem associada, a lista vem vazia e a tela mostra primeira vez ou filtro sem resultado', function () {
    agccComo($this, $this->editor99);
    expect(agccProps($this, '/associacoes/associadas', 'Associacoes/Associadas', 'associadas')['associadas'])->toBe([]);
    expect(agccTela('Associadas.tsx'))->toContain('VazioPrimeiraVez')->toContain('VazioSemResultado')->toContain('Ver todos os associados'); // rótulo do U1 (UC-ASSOCI-20 unido)
});

// ── Assembleias: chaves da convocação ──────────────────────────────────────

it('UC-ASSOCG-11 · "Avisar por WhatsApp" prepara a mensagem e o link wa.me, sem envio automático', function () {
    agccComo($this, $this->editor98);
    $this->post('/associacoes/assembleias', [
        'tipo' => 'ordinaria', 'data' => now()->addDays(10)->format('Y-m-d').' 14:00', 'local' => 'Sede da Fixture',
        'pauta' => "Prestação de contas\nEleição", 'avisar_whatsapp' => true, 'mostrar_no_portal' => true,
    ])->assertSessionHasNoErrors();
    $a = Assembleia::withoutGlobalScopes()->where('business_id', $this->b98)->latest('id')->first(); // SUPERADMIN: leitura do teste.
    expect($a->avisar_whatsapp)->toBeTrue()->and($a->mostrar_no_portal)->toBeTrue();

    $props = agccProps($this, "/associacoes/assembleias?ver={$a->id}", 'Associacoes/Assembleias');
    $aviso = $props['aberta']['aviso_whatsapp'];
    expect($aviso['mensagem'])->toContain('Sede da Fixture')->toContain('1. Prestação de contas')->toContain('portal do associado')
        ->and($aviso['link'])->toStartWith('https://wa.me/?text=')
        ->and($props['com_whatsapp'])->toBeInt();
    expect(agccTela('Assembleias.tsx'))->toContain('Envio automático ainda não existe');

    // Desligada: nada de mensagem.
    $sem = agccAssembleia($this->b98, (int) $this->a98->id, ['avisar_whatsapp' => false]);
    expect(agccProps($this, "/associacoes/assembleias?ver={$sem->id}", 'Associacoes/Assembleias')['aberta']['aviso_whatsapp'])->toBeNull();
});

it('UC-ASSOCG-12 · "Mostrar no portal" desligado tira a assembleia do portal da associada', function () {
    $assoc = agccAssociada($this->b98, (int) $this->a98->id, (int) $this->editor98->id);
    $oculta = agccAssembleia($this->b98, (int) $this->a98->id, ['mostrar_no_portal' => false, 'data' => now()->addDays(3)->setTime(14, 0)]);
    $g = app(LinkDoAppDaAssociada::class)->emitir($assoc);
    $this->postJson('/paciente/'.$g['token'].'/pin', ['pin' => $g['pin']])->assertOk();
    $versao = (string) app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());

    expect($this->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => $versao])->get('/associacoes/m/'.$g['token'])->json('props.assembleia'))->toBeNull();
    $this->postJson('/associacoes/m/'.$g['token'].'/assembleias/'.$oculta->id.'/confirmar')->assertNotFound();

    $visivel = agccAssembleia($this->b98, (int) $this->a98->id, ['data' => now()->addDays(4)->setTime(14, 0)]);
    expect($this->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => $versao])->get('/associacoes/m/'.$g['token'])->json('props.assembleia.id'))->toBe((int) $visivel->id);
});

it('UC-ASSOCG-13 · sem assembleia, a lista vem vazia e a tela oferece convocar a primeira', function () {
    agccComo($this, $this->editor99);
    expect(agccProps($this, '/associacoes/assembleias', 'Associacoes/Assembleias')['assembleias'])->toBe([]);
    expect(agccTela('Assembleias.tsx'))->toContain('VazioPrimeiraVez')->toContain('AvisoSemQuorum');
});

// ── Lembretes e portal ─────────────────────────────────────────────────────

it('UC-ASSOCL-03 · quem só tem acesso cai em "Esta área é da diretoria" nos lembretes', function () {
    agccComo($this, $this->leitor98);
    expect(agccProps($this, '/associacoes/mensalidades/lembretes', 'Associacoes/Lembretes')['pode_editar'])->toBeFalse();
    agccComo($this, $this->editor98);
    expect(agccProps($this, '/associacoes/mensalidades/lembretes', 'Associacoes/Lembretes')['pode_editar'])->toBeTrue();
    expect(agccTela('Lembretes.tsx'))->toContain('VazioSemPermissao');
});

it('UC-AMB-17 · no portal, sem mensalidade e sem assembleia, a associada vê o porquê do vazio', function () {
    $assoc = agccAssociada($this->b98, (int) $this->a98->id, (int) $this->editor98->id);
    $g = app(LinkDoAppDaAssociada::class)->emitir($assoc);
    $this->postJson('/paciente/'.$g['token'].'/pin', ['pin' => $g['pin']])->assertOk();
    $props = $this->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => (string) app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request())])
        ->get('/associacoes/m/'.$g['token'])->assertOk()->json('props');
    expect($props['assembleia'])->toBeNull()->and($props['mensalidade']['situacao'])->toBe('sem_mensalidade');
    expect(agccTela('Public/Membro.tsx'))->toContain('assoc-membro-assembleia-vazia')->toContain('assoc-membro-mensalidade-vazia');
});
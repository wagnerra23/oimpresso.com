<?php

declare(strict_types=1);
// @covers-us US-ASSOC-024
// @covers-us US-ASSOC-025
// Cobre UC-ASSOCM-00..06 (Mensalidades.casos.md), UC-ASSOCL-00..02 (Lembretes.casos.md),
// UC-ASSOCD-00..04 (Documentos.casos.md) e UC-ASSOCG-09..10 (Assembleias.casos.md). ADR 0470.

use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Modules\Associacoes\Entities\Assembleia;
use Modules\Associacoes\Entities\Associacao;
use Modules\Associacoes\Entities\Associada;
use Modules\Associacoes\Services\AssociacoesAcesso;
use Modules\Associacoes\Services\MensalidadesDaAssociada;
use Modules\Associacoes\Services\LinkDoAppDaAssociada;
use Modules\Financeiro\Contracts\CriaTituloAReceber;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Telas da gestão da associação (ADR 0470 · canvas aprovado): Mensalidades, Lembretes, Documentos e
 * diretoria, Painel, deliberações e o "Vou participar" do portal. Cada associação é uma empresa: a
 * 98 e a 99 são duas associações (ADR 0358). Valores fictícios.
 *
 * ⚠️ SKIP em SQLite: schema UltimatePOS (LC-13). A lane é a de MySQL.
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('assoc_lembretes')) {
        $this->markTestSkipped('Exige MySQL com as migrations do Modules/Associacoes (ADR 0358).');
    }
    Storage::fake(config('arquivos.disk_default', 'local'));
    Storage::fake(config('arquivos.disk_vault', 'vault'));
    $this->t98 = $this->seededTenant();
    $this->t99 = $this->seededSupportClientTenant();
    $this->b98 = (int) $this->t98->id;
    $this->b99 = (int) $this->t99->id;

    $fake = Mockery::mock(ModuleUtil::class)->makePartial();
    $fake->shouldReceive('hasThePermissionInSubscription')
        ->andReturnUsing(fn ($biz, $perm) => $perm === AssociacoesAcesso::PACOTE && in_array((int) $biz, [$this->b98, $this->b99], true));
    app()->instance(ModuleUtil::class, $fake);

    // SUPERADMIN: a ficha de cada empresa-associação, gravada direto na empresa do teste.
    $this->a98 = Associacao::withoutGlobalScopes()->create(['business_id' => $this->b98, 'nome' => 'Associação Telas 98 '.uniqid(), 'cidade' => 'Cidade Fixture', 'mensalidade_valor' => 30, 'mensalidade_dia' => 10]);
    // SUPERADMIN: idem, na 99.
    $this->a99 = Associacao::withoutGlobalScopes()->create(['business_id' => $this->b99, 'nome' => 'Associação Telas 99 '.uniqid(), 'cidade' => 'Cidade Fixture']);
    $perms = [AssociacoesAcesso::PERMISSAO, AssociacoesAcesso::PERMISSAO_EDITAR];
    $this->editor98 = $this->usuarioComPermissoes($perms, $this->t98);
    $this->leitor98 = $this->usuarioComPermissoes([AssociacoesAcesso::PERMISSAO], $this->t98);
    $this->editor99 = $this->usuarioComPermissoes($perms, $this->t99);
});

/** A mensalidade gerada pode vencer no mês que vem, conforme o dia em que o teste roda. @return list<int> */
function assoctAdiantar(Associada $a): array
{
    $s = app(MensalidadesDaAssociada::class);
    $t = $s->adiantavel($s->titulosDeMensalidade((int) $a->business_id, [(int) $a->contact_id]));

    return $t === null ? [] : [$t['id']];
}

function assoctComo($t, $user): void
{
    $t->actingAs($user);
    session(['user.business_id' => (int) $user->business_id]);
}

function assoctAssociada(int $biz, int $associacaoId, int $criadoPor): Associada
{
    $contato = (int) DB::table('contacts')->insertGetId([
        'business_id' => $biz, 'type' => 'customer', 'name' => 'Associada Telas '.uniqid(),
        'mobile' => '4890'.str_pad((string) random_int(0, 9999999), 7, '0', STR_PAD_LEFT),
        'contact_status' => 'active', 'created_by' => $criadoPor, 'created_at' => now(), 'updated_at' => now(),
    ]);

    // SUPERADMIN: fixture direto no banco.
    return Associada::withoutGlobalScopes()->create([
        'business_id' => $biz, 'associacao_id' => $associacaoId, 'contact_id' => $contato,
        'entrou_em' => now()->subMonths(2)->toDateString(), 'situacao' => 'ativa',
    ]);
}

function assoctProps($t, string $url, string $componente, ?string $prop = null): array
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

function assoctFinanceiro(): bool
{
    return Schema::hasTable('rb_subscriptions') && Schema::hasTable('fin_titulos') && app()->bound(CriaTituloAReceber::class);
}
// ── Mensalidades ───────────────────────────────────────────────────────────

it('UC-ASSOCM-00 · a tela Mensalidades lista as associadas da empresa com a situação e os KPIs do mês', function () {
    $a = assoctAssociada($this->b98, (int) $this->a98->id, (int) $this->editor98->id);
    $de99 = assoctAssociada($this->b99, (int) $this->a99->id, (int) $this->editor99->id);
    assoctComo($this, $this->editor98);

    $props = assoctProps($this, '/associacoes/mensalidades', 'Associacoes/Mensalidades');
    $ids = collect($props['linhas'])->pluck('id')->all();
    expect($ids)->toContain((int) $a->id)->not->toContain((int) $de99->id)
        ->and($props['kpis'])->toHaveKeys(['previsto', 'recebido', 'em_aberto', 'inadimplentes', 'sem_mensalidade'])
        ->and($props['regra']['valor'])->toEqual(30.0);
    expect(collect($props['linhas'])->firstWhere('id', (int) $a->id)['situacao'])->toBe('sem_mensalidade');
});

it('UC-ASSOCM-01 · gerar as mensalidades do mês gera para cada associada ativa, uma vez só', function () {
    if (! assoctFinanceiro()) {
        $this->markTestSkipped('Exige Cobrança Recorrente e Financeiro.');
    }
    $a = assoctAssociada($this->b98, (int) $this->a98->id, (int) $this->editor98->id);
    $b = assoctAssociada($this->b98, (int) $this->a98->id, (int) $this->editor98->id);
    assoctComo($this, $this->editor98);

    $this->post('/associacoes/mensalidades/gerar')->assertSessionHasNoErrors();
    $this->post('/associacoes/mensalidades/gerar')->assertSessionHasNoErrors();
    foreach ([$a, $b] as $x) {
        expect(DB::table('fin_titulos')->where('business_id', $this->b98)->where('cliente_id', $x->contact_id)->where('origem_chave', 'like', 'recurring:%')->count())->toBe(1);
    }
});

it('UC-ASSOCM-10 · a tela conta só a mensalidade nova e diz o vencimento que ainda está em aberto', function () {
    if (! assoctFinanceiro()) {
        $this->markTestSkipped('Exige Cobrança Recorrente e Financeiro.');
    }
    $a = assoctAssociada($this->b98, (int) $this->a98->id, (int) $this->editor98->id);
    assoctComo($this, $this->editor98);

    $this->post("/associacoes/associadas/{$a->id}/mensalidade")->assertSessionHasNoErrors();
    $vence = DB::table('fin_titulos')->where('business_id', $this->b98)->where('cliente_id', $a->contact_id)->where('origem_chave', 'like', 'recurring:%')->value('vencimento');
    $dia = Illuminate\Support\Carbon::parse($vence)->format('d/m/Y');
    expect(session('success'))->toBe("Mensalidade gerada. Próximo vencimento: {$dia}.");
    $this->post("/associacoes/associadas/{$a->id}/mensalidade")->assertSessionHasNoErrors();
    expect(session('success'))->toBe("A mensalidade do período já estava gerada. Próximo vencimento: {$dia}.");

    // Um associado novo entra: só a dele é nova.
    assoctAssociada($this->b98, (int) $this->a98->id, (int) $this->editor98->id);
    $lote = fn () => (new Modules\Associacoes\Jobs\GerarMensalidadesEmLote($this->b98, Modules\Associacoes\Entities\Associada::query()->where('business_id', $this->b98)->where('associacao_id', $this->a98->id)->pluck('id')->all()))->handle(app(MensalidadesDaAssociada::class));
    $um = $lote();
    $dois = $lote();
    expect([$um['geradas'], $um['ja_tinham']])->toBe([1, 1])->and([$dois['geradas'], $dois['ja_tinham']])->toBe([0, 2]);
    $this->post('/associacoes/mensalidades/gerar')->assertSessionHasNoErrors();
    expect(session('success'))->toStartWith('Nenhuma mensalidade nova.')->toContain('já tinham a do período');
});

it('UC-ASSOCM-02 · marcar como pago registra a baixa no Financeiro e quita o título', function () {
    if (! assoctFinanceiro()) {
        $this->markTestSkipped('Exige Cobrança Recorrente e Financeiro.');
    }
    $a = assoctAssociada($this->b98, (int) $this->a98->id, (int) $this->editor98->id);
    assoctComo($this, $this->editor98);
    app(MensalidadesDaAssociada::class)->gerar($a);
    if (! DB::table('fin_contas_bancarias')->where('business_id', $this->b98)->exists()) {
        $this->post('/associacoes/mensalidades/lote', ['acao' => 'pagar', 'associadas' => [$a->id]])->assertSessionHasErrors('mensalidade');

        return;
    }

    $this->post('/associacoes/mensalidades/lote', ['acao' => 'pagar', 'associadas' => [$a->id], 'adiantar' => assoctAdiantar($a)])->assertSessionHasNoErrors();
    $titulo = DB::table('fin_titulos')->where('business_id', $this->b98)->where('cliente_id', $a->contact_id)->where('origem_chave', 'like', 'recurring:%')->first();
    expect($titulo->status)->toBe('quitado')->and((float) $titulo->valor_aberto)->toBe(0.0)
        ->and(DB::table('fin_titulo_baixas')->where('business_id', $this->b98)->where('titulo_id', $titulo->id)->count())->toBe(1);

    // Paga e gerada de novo: não diz que gerou, porque nada novo saiu (UC-ASSOCM-10).
    $n = DB::table('fin_titulos')->where('business_id', $this->b98)->where('cliente_id', $a->contact_id)->count();
    DB::table('rb_invoices')->where('business_id', $this->b98)->where('contact_id', $a->contact_id)->update(['status' => 'paid']);
    $this->post("/associacoes/associadas/{$a->id}/mensalidade")->assertSessionHasNoErrors();
    expect(session('success'))->toStartWith('Nenhuma mensalidade a gerar agora.')
        ->and(DB::table('fin_titulos')->where('business_id', $this->b98)->where('cliente_id', $a->contact_id)->count())->toBe($n);
});

it('UC-ASSOCM-03 · suspender pausa a assinatura de mensalidade na Cobrança Recorrente', function () {
    if (! assoctFinanceiro()) {
        $this->markTestSkipped('Exige Cobrança Recorrente e Financeiro.');
    }
    $a = assoctAssociada($this->b98, (int) $this->a98->id, (int) $this->editor98->id);
    assoctComo($this, $this->editor98);
    app(MensalidadesDaAssociada::class)->gerar($a);

    $this->post('/associacoes/mensalidades/lote', ['acao' => 'suspender', 'associadas' => [$a->id]])->assertSessionHasNoErrors();
    expect(DB::table('rb_subscriptions')->where('business_id', $this->b98)->where('contact_id', $a->contact_id)->value('status'))->toBe('paused');
});

it('UC-ASSOCM-04 · a 2ª via ainda não envia: avisa na tela e não muda nada', function () {
    $a = assoctAssociada($this->b98, (int) $this->a98->id, (int) $this->editor98->id);
    assoctComo($this, $this->editor98);
    $this->post('/associacoes/mensalidades/lote', ['acao' => 'segunda_via', 'associadas' => [$a->id]])
        ->assertSessionHasNoErrors()->assertSessionHas('warning');
});

it('UC-ASSOCM-05 · exportar baixa o CSV da lista do mês', function () {
    $a = assoctAssociada($this->b98, (int) $this->a98->id, (int) $this->editor98->id);
    assoctComo($this, $this->editor98);
    $r = $this->get('/associacoes/mensalidades/exportar?mes='.now()->format('Y-m'));
    $r->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
    expect($r->streamedContent())->toContain('Associado;Situação')->toContain((string) DB::table('contacts')->where('id', $a->contact_id)->value('name'));
});

it('UC-ASSOCM-06 · a 99 não age sobre associada da 98 e quem só tem acesso não age', function () {
    $a = assoctAssociada($this->b98, (int) $this->a98->id, (int) $this->editor98->id);
    assoctComo($this, $this->editor99);
    $this->post('/associacoes/mensalidades/lote', ['acao' => 'suspender', 'associadas' => [$a->id]])->assertNotFound();
    expect(collect(assoctProps($this, '/associacoes/mensalidades', 'Associacoes/Mensalidades')['linhas'])->pluck('id')->all())->not->toContain((int) $a->id);

    assoctComo($this, $this->leitor98);
    $this->post('/associacoes/mensalidades/lote', ['acao' => 'pagar', 'associadas' => [$a->id]])->assertForbidden();
    $this->post('/associacoes/mensalidades/gerar')->assertForbidden();
});
// ── Lembretes ──────────────────────────────────────────────────────────────

it('UC-ASSOCL-00 · a tela de lembretes mostra os 4 lembretes padrão, desligados, e diz que o envio não está ligado', function () {
    assoctComo($this, $this->editor98);
    $props = assoctProps($this, '/associacoes/mensalidades/lembretes', 'Associacoes/Lembretes');
    expect(collect($props['lembretes'])->pluck('chave')->all())->toBe(['antes_3', 'no_dia', 'depois_7', 'assembleia'])
        ->and(collect($props['lembretes'])->pluck('ativo')->unique()->all())->toBe([false])
        ->and($props['envio_ligado'])->toBeFalse();
});

it('UC-ASSOCL-01 · salvar grava ligado, canal e texto só na empresa da sessão', function () {
    assoctComo($this, $this->editor98);
    $this->post('/associacoes/mensalidades/lembretes/no_dia', ['ativo' => true, 'canal' => 'email', 'modelo' => 'Olá {nome}, hoje vence.'])->assertSessionHasNoErrors();
    $this->post('/associacoes/mensalidades/lembretes/no_dia', ['ativo' => true, 'canal' => 'fax', 'modelo' => 'x'])->assertSessionHasErrors(['canal', 'modelo']);
    $this->post('/associacoes/mensalidades/lembretes/inventado', ['ativo' => true, 'canal' => 'email', 'modelo' => 'Texto qualquer'])->assertNotFound();

    $l = collect(assoctProps($this, '/associacoes/mensalidades/lembretes', 'Associacoes/Lembretes')['lembretes'])->firstWhere('chave', 'no_dia');
    expect($l['ativo'])->toBeTrue()->and($l['canal'])->toBe('email');

    assoctComo($this, $this->editor99);
    $l99 = collect(assoctProps($this, '/associacoes/mensalidades/lembretes', 'Associacoes/Lembretes')['lembretes'])->firstWhere('chave', 'no_dia');
    expect($l99['ativo'])->toBeFalse()->and($l99['canal'])->toBe('whatsapp');
});

it('UC-ASSOCL-02 · quem só tem acesso vê os lembretes, mas salvar responde 403', function () {
    assoctComo($this, $this->leitor98);
    expect(assoctProps($this, '/associacoes/mensalidades/lembretes', 'Associacoes/Lembretes')['pode_editar'])->toBeFalse();
    $this->post('/associacoes/mensalidades/lembretes/no_dia', ['ativo' => true, 'canal' => 'email', 'modelo' => 'Texto qualquer'])->assertForbidden();
});

// ── Documentos e diretoria · Painel ────────────────────────────────────────

it('UC-ASSOCD-00 · Documentos e diretoria abre com a ficha da empresa, os documentos e os cargos', function () {
    assoctComo($this, $this->editor98);
    $props = assoctProps($this, '/associacoes/documentos', 'Associacoes/Documentos');
    expect($props['associacao']['id'])->toBe((int) $this->a98->id)
        ->and($props['documentos'])->toBeArray()
        ->and($props['cargos'])->toContain('Presidente');

    assoctComo($this, $this->editor99);
    expect(assoctProps($this, '/associacoes/documentos', 'Associacoes/Documentos')['associacao']['id'])->toBe((int) $this->a99->id);
});

it('UC-ASSOCD-01 · trocar diretoria pela ata grava nomes e cargos; a 99 não troca a da 98', function () {
    assoctComo($this, $this->editor98);
    $this->post("/associacoes/{$this->a98->id}/diretoria/membros", ['membros' => [['cargo' => 'Presidente', 'nome' => 'Presidente Fixture'], ['cargo' => 'Secretária', 'nome' => 'Secretária Fixture']]])
        ->assertSessionHasNoErrors();
    // toEqual: a coluna JSON do MySQL reordena as chaves de cada membro; o contrato é a lista e os valores.
    expect($this->a98->fresh()->diretoria)->toEqual([['cargo' => 'Presidente', 'nome' => 'Presidente Fixture'], ['cargo' => 'Secretária', 'nome' => 'Secretária Fixture']]);
    $this->post("/associacoes/{$this->a98->id}/diretoria/membros", ['membros' => []])->assertSessionHasErrors('membros');

    assoctComo($this, $this->editor99);
    $this->post("/associacoes/{$this->a98->id}/diretoria/membros", ['membros' => [['cargo' => 'Presidente', 'nome' => 'Invasora']]])->assertNotFound();
    expect($this->a98->fresh()->diretoria[0]['nome'])->toBe('Presidente Fixture');
});

it('UC-ASSOCD-02 · a regra da mensalidade (valor e dia) é salva pelo Painel', function () {
    assoctComo($this, $this->editor98);
    $this->post("/associacoes/{$this->a98->id}/mensalidade-regra", ['mensalidade_valor' => 35, 'mensalidade_dia' => 5])->assertSessionHasNoErrors();
    expect((float) $this->a98->fresh()->mensalidade_valor)->toBe(35.0)->and($this->a98->fresh()->mensalidade_dia)->toBe(5);
    $this->post("/associacoes/{$this->a98->id}/mensalidade-regra", ['mensalidade_valor' => 35, 'mensalidade_dia' => 30])->assertSessionHasErrors('mensalidade_dia');

    assoctComo($this, $this->leitor98);
    $this->post("/associacoes/{$this->a98->id}/mensalidade-regra", ['mensalidade_valor' => 1, 'mensalidade_dia' => 1])->assertForbidden();
});

it('UC-ASSOCD-03 · a aba Dossiê leva ao dossiê da ficha da empresa', function () {
    assoctComo($this, $this->editor98);
    $this->get('/associacoes/dossie')->assertRedirect("/associacoes/{$this->a98->id}/dossie");
});

it('UC-ASSOCD-04 · o Painel da associação traz dados, regra da mensalidade, KPIs e atalhos (canvas AssocFicha)', function () {
    assoctAssociada($this->b98, (int) $this->a98->id, (int) $this->editor98->id);
    assoctComo($this, $this->editor98);
    $ficha = assoctProps($this, '/associacoes', 'Associacoes/Painel', 'ficha')['ficha'];
    expect($ficha['id'])->toBe((int) $this->a98->id)
        ->and($ficha['regra']['valor'])->toEqual(30.0)
        ->and($ficha['regra']['dia'])->toBe(10)
        ->and($ficha['kpis']['ativas'])->toBe(1)
        ->and($ficha['atalhos'])->toHaveKeys(['assembleias', 'projetos']);
});

// ── Assembleias: deliberações e "Vou participar" ───────────────────────────

it('UC-ASSOCG-09 · as deliberações (votos por item) são salvas e entram na ata', function () {
    // SUPERADMIN: fixture da assembleia na empresa do teste.
    $asmb = Assembleia::withoutGlobalScopes()->create([
        'business_id' => $this->b98, 'associacao_id' => $this->a98->id, 'tipo' => 'ordinaria', 'data' => now()->addDays(5),
        'local' => 'Sede Fixture', 'pauta' => "1. Contas\n2. Eleição", 'situacao' => 'convocada',
    ]);
    assoctComo($this, $this->editor98);
    expect(collect(assoctProps($this, "/associacoes/assembleias?ver={$asmb->id}", 'Associacoes/Assembleias')['aberta']['deliberacoes'])->pluck('item')->all())->toBe(['Contas', 'Eleição']);

    $this->post("/associacoes/assembleias/{$asmb->id}/deliberacoes", ['itens' => [
        ['item' => 'Contas', 'favor' => 10, 'contra' => 1, 'abstencao' => 2, 'resultado' => 'aprovado'],
        ['item' => 'Eleição', 'favor' => 12, 'contra' => 0, 'abstencao' => 1, 'resultado' => 'aprovado'],
    ]])->assertSessionHasNoErrors();
    expect($asmb->fresh()->deliberacoes[0])->toBe(['item' => 'Contas', 'favor' => 10, 'contra' => 1, 'abstencao' => 2, 'resultado' => 'aprovado']);
    $this->post("/associacoes/assembleias/{$asmb->id}/deliberacoes", ['itens' => [['item' => 'Contas', 'favor' => -1]]])->assertSessionHasErrors('itens.0.favor');

    $this->post("/associacoes/assembleias/{$asmb->id}/realizada")->assertSessionHasNoErrors();
    $this->post("/associacoes/assembleias/{$asmb->id}/ata")->assertSessionHasNoErrors();
    expect($asmb->fresh()->ata_documento_id)->not->toBeNull();

    assoctComo($this, $this->editor99);
    $this->post("/associacoes/assembleias/{$asmb->id}/deliberacoes", ['itens' => []])->assertNotFound();
});

it('UC-ASSOCG-10 · no portal, a associada diz "Vou participar" da próxima assembleia da associação dela', function () {
    $a = assoctAssociada($this->b98, (int) $this->a98->id, (int) $this->editor98->id);
    // SUPERADMIN: fixture da assembleia convocada na empresa do teste.
    $asmb = Assembleia::withoutGlobalScopes()->create([
        'business_id' => $this->b98, 'associacao_id' => $this->a98->id, 'tipo' => 'ordinaria', 'data' => now()->addDays(5),
        'local' => 'Sede Fixture', 'pauta' => 'Contas', 'situacao' => 'convocada',
    ]);
    $g = app(LinkDoAppDaAssociada::class)->emitir($a);
    $this->postJson('/paciente/'.$g['token'].'/pin', ['pin' => $g['pin']])->assertOk();

    $props = $this->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => (string) app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request())])
        ->get('/associacoes/m/'.$g['token'])->assertOk()->json('props');
    expect($props['assembleia']['id'])->toBe((int) $asmb->id)->and($props['assembleia']['confirmada'])->toBeFalse()
        ->and($props['mensalidade'])->toHaveKeys(['situacao', 'meses', 'proxima']);

    $this->postJson('/associacoes/m/'.$g['token'].'/assembleias/'.$asmb->id.'/confirmar')->assertOk();
    $this->postJson('/associacoes/m/'.$g['token'].'/assembleias/'.$asmb->id.'/confirmar')->assertOk();
    expect(DB::table('assoc_assembleia_confirmacoes')->where('business_id', $this->b98)->where('assembleia_id', $asmb->id)->count())->toBe(1);

    // Assembleia de outra empresa: 404.
    // SUPERADMIN: fixture da 99.
    $de99 = Assembleia::withoutGlobalScopes()->create([
        'business_id' => $this->b99, 'associacao_id' => $this->a99->id, 'tipo' => 'ordinaria', 'data' => now()->addDays(5),
        'local' => 'Sede 99', 'pauta' => 'Contas', 'situacao' => 'convocada',
    ]);
    $this->postJson('/associacoes/m/'.$g['token'].'/assembleias/'.$de99->id.'/confirmar')->assertNotFound();
});
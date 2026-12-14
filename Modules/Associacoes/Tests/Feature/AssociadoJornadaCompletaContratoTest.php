<?php

declare(strict_types=1);
// @covers-us US-ASSOC-005
// @covers-us US-ASSOC-024
// @covers-us US-ASSOC-027
// @covers-us US-ASSOC-029
// Cobre UC-AMB-02, 06, 07, 09, 12, 13, 15, 17 (Public/Membro.casos.md), UC-ASSOCG-10 (Assembleias) e
// UC-AMPROF-01, 03, 04 (Public/MeusProfissionais.casos.md).

use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Modules\Associacoes\Entities\Assembleia;
use Modules\Associacoes\Entities\Associacao;
use Modules\Associacoes\Entities\Associada;
use Modules\Associacoes\Entities\ConsentimentoAssociada;
use Modules\Associacoes\Services\AssociacoesAcesso;
use Modules\Associacoes\Services\LinkDoAppDaAssociada;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Jornada completa do ASSOCIADO (paciente com fibromialgia) na área dele — `/associacoes/m/{token}` —
 * pelo fluxo HTTP real, sem dublê do próprio código. Completa o que os testes irmãos ainda não
 * provavam (sem repetir o que já provam):
 *
 *  - AssociacoesPortalMembroContratoTest (UC-AMB-01..07): PIN do app, link adulterado/substituído, trava,
 *    Meus dados, revogar, gerar/revogar link, site da Uniafibro.
 *  - AssociadoPortalC2ContratoTest (UC-AMB-10..15): trava de 30 min, carteirinha + QR, laudo sem nota
 *    privada, revogar saúde some do dossiê, WhatsApp só com aceite, link de um ≠ de outro.
 *  - AssociacoesGestaoTelasContratoTest UC-ASSOCG-10 e AssociacoesGestaoCompletaContratoTest
 *    UC-ASSOCG-12/UC-AMB-17: "Vou participar" no caminho feliz, assembleia oculta, vazios.
 *  - Modules/Clinica/Tests/Feature/Clinica{Convite,Compartilhamento,FluxoIndicacao}ContratoTest:
 *    convidar (WhatsApp/e-mail), mudar permissão, revogar, quem abriu o quê.
 *
 * O que ESTE arquivo acrescenta: link vencido (30 dias), área aberta que cai quando a associação
 * revoga ou desliga, autorizar pela área (portões e idempotência), "Vou participar" (portões, passada,
 * outra associação, outro associado) e no site vivafibro.com.br, mensalidade lançada no portal,
 * direitos e documentos, sessão do ERP que não muda o que o token resolve, e em "Meus profissionais":
 * cancelar convite e o isolamento do revogar entre associados e empresas.
 *
 * Entrada pelo link do app do paciente (`/paciente/{token}`) e o PIN dele (ADR 0488): desde 2026-12-05 é o
 * único link ([W]: "pode remover o link antigo"). Sem o PIN, a área leva ao app.
 *
 * Tenant 98 × 99 (ADR 0358): o pacote fica ligado só para a 98. Nunca biz=4. Nomes fictícios.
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
    $this->a98 = ajcAssociada($this->b98, (int) $this->u98->id);
    $this->servico = app(LinkDoAppDaAssociada::class);
});

/**
 * Associação (ou a dada) + associado com contato fictício + aceites `associada` e `whatsapp`.
 *
 * @param  array<string, mixed>  $assocAttrs
 */
function ajcAssociada(int $biz, int $userId, ?int $associacaoId = null, array $assocAttrs = []): Associada
{
    // SUPERADMIN: fixture grava na empresa do teste; o isolamento é provado nos asserts.
    $assoc = $associacaoId ?? (int) Associacao::withoutGlobalScopes()->create(['business_id' => $biz, 'nome' => 'Associação Jornada '.uniqid(), 'cidade' => 'Cidade Fixture'] + $assocAttrs)->id;
    $contato = (int) DB::table('contacts')->insertGetId([
        'business_id' => $biz, 'type' => 'customer', 'name' => 'Associado Jornada '.uniqid(),
        'mobile' => '48999990000', 'contact_status' => 'active', 'created_by' => $userId,
        'created_at' => now(), 'updated_at' => now(),
    ]);
    // SUPERADMIN: idem.
    $a = Associada::withoutGlobalScopes()->create([
        'business_id' => $biz, 'associacao_id' => $assoc, 'contact_id' => $contato, 'entrou_em' => now()->subYear()->toDateString(),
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

/** Visita Inertia da área (o que o app recebe). */
function ajcProps($t, string $token, string $base = ''): array
{
    $versao = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
    $r = $t->get($base.'/associacoes/m/'.$token, ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest', 'X-Inertia-Version' => (string) $versao]);
    $r->assertOk();
    expect($r->json('component'))->toBe('Associacoes/Public/Membro');

    return (array) $r->json('props');
}

function ajcEntrar($t, array $g): void
{
    $t->postJson('/paciente/'.$g['token'].'/pin', ['pin' => $g['pin']])->assertOk();
}

function ajcComoAssociacao($t, $user, int $biz): void
{
    $t->actingAs($user);
    session(['user.business_id' => $biz]);
}

function ajcNome(Associada $a): string
{
    return (string) DB::table('contacts')->where('id', $a->contact_id)->value('name');
}

/** @param  array<string, mixed>  $attrs */
function ajcAssembleia(int $biz, int $associacaoId, array $attrs = []): Assembleia
{
    // SUPERADMIN: fixture da assembleia convocada na empresa do teste.
    return Assembleia::withoutGlobalScopes()->create(array_replace([
        'business_id' => $biz, 'associacao_id' => $associacaoId, 'tipo' => 'ordinaria', 'data' => now()->addDays(5),
        'local' => 'Sede Fixture', 'pauta' => 'Contas', 'situacao' => 'convocada',
    ], $attrs));
}

// ── Link: validade, revogação e desligamento ───────────────────────────────

it('UC-AMB-02 · US-ASSOC-005 · link vale 30 dias: depois disso é o mesmo estado vazio e o PIN certo responde 404', function () {
    $g = $this->servico->emitir($this->a98);
    expect((int) round(now()->diffInDays($g['expires_at'])))->toBe((int) config('nucleopaciente.portal.validade_dias', config('fisio.portal.validade_dias', 30)));

    // No 29º dia ainda leva ao app, que pede o PIN.
    $this->travel(29)->days();
    $this->get('/associacoes/m/'.$g['token'])->assertRedirect('/paciente/'.$g['token']);

    // Passou da validade: link inválido, sem dizer por quê, e o PIN certo não entra.
    $this->travel(2)->days();
    $props = ajcProps($this, $g['token']);
    expect($props['erro'])->toBe('link_invalido')->and($props)->not->toHaveKey('dados')->and($props)->not->toHaveKey('area');
    $this->postJson('/paciente/'.$g['token'].'/pin', ['pin' => $g['pin']])->assertNotFound()->assertJsonPath('erro', 'link_invalido');
});

it('UC-AMB-06 · UC-AMB-02 · a associação revoga o link e a área JÁ ABERTA com o PIN fecha no request seguinte', function () {
    $g = $this->servico->emitir($this->a98);
    ajcEntrar($this, $g);
    expect(ajcProps($this, $g['token'])['etapa'])->toBe('dados');

    ajcComoAssociacao($this, $this->u98, $this->b98);
    $this->deleteJson('/associacoes/associadas/'.$this->a98->id.'/portal')->assertOk();
    auth()->logout();
    // SUPERADMIN: leitura — a linha do link do app fica (revogada, não apagada).
    expect(DB::table('fisio_portal_tokens')->where('business_id', $this->b98)->where('token_hash', hash('sha256', $g['token']))->whereNotNull('revoked_at')->count())->toBe(1);

    // A sessão ainda guarda o PIN aceito, mas o link morreu: nada mais sai nem se grava.
    expect(ajcProps($this, $g['token'])['erro'])->toBe('link_invalido');
    $this->deleteJson('/associacoes/m/'.$g['token'].'/consentimentos/whatsapp')->assertNotFound()->assertJsonPath('erro', 'link_invalido');
    $this->postJson('/associacoes/m/'.$g['token'].'/consentimentos/dossie_saude')->assertNotFound();
    $this->get('/associacoes/m/'.$g['token'].'/profissionais')->assertRedirect('/associacoes/m/'.$g['token']);
    // SUPERADMIN: leitura das linhas da fixture — a tentativa não gravou nada.
    expect(ConsentimentoAssociada::withoutGlobalScopes()->where('associada_id', $this->a98->id)->where('finalidade', 'whatsapp')->whereNull('revoked_at')->count())->toBe(1)
        ->and(ConsentimentoAssociada::withoutGlobalScopes()->where('associada_id', $this->a98->id)->where('finalidade', 'dossie_saude')->count())->toBe(0);
});

it('UC-AMB-02 · UC-AMB-06 · associado desligado perde a área na hora, e a associação não gera link novo para ele (422)', function () {
    $g = $this->servico->emitir($this->a98);
    ajcEntrar($this, $g);

    ajcComoAssociacao($this, $this->u98, $this->b98);
    $this->post('/associacoes/associadas/'.$this->a98->id.'/desligar', ['desligada_em' => now()->toDateString()])->assertRedirect();
    $this->postJson('/associacoes/associadas/'.$this->a98->id.'/portal')->assertStatus(422)->assertJsonPath('erro', 'associada_desligada');
    auth()->logout();

    // Com o PIN do app já aceito na sessão, a área segue fechada: a associada desligada não abre.
    expect(ajcProps($this, $g['token'])['erro'])->toBe('link_invalido');
    $this->deleteJson('/associacoes/m/'.$g['token'].'/consentimentos/whatsapp')->assertNotFound();
    // SUPERADMIN: leitura — o desligamento não apagou o cadastro nem o link (fica a prova).
    expect(Associada::withoutGlobalScopes()->whereKey($this->a98->id)->value('situacao'))->toBe('desligada')
        ->and(DB::table('fisio_portal_tokens')->where('business_id', $this->b98)->where('token_hash', hash('sha256', $g['token']))->count())->toBe(1);
});

// ── Autorizações dadas pela área ───────────────────────────────────────────

it('UC-AMB-09 · UC-AMB-13 · autorizar pela área: sem PIN 403, filiação 422, desconhecida 404; autoriza com canal app e repetir não duplica', function () {
    $g = $this->servico->emitir($this->a98);

    $this->postJson('/associacoes/m/'.$g['token'].'/consentimentos/dossie_saude')->assertForbidden()->assertJsonPath('erro', 'pin_pendente');

    ajcEntrar($this, $g);
    $this->postJson('/associacoes/m/'.$g['token'].'/consentimentos/associada')->assertStatus(422)->assertJsonPath('erro', 'so_pela_associacao');
    $this->postJson('/associacoes/m/'.$g['token'].'/consentimentos/inventada')->assertNotFound();

    $r = $this->postJson('/associacoes/m/'.$g['token'].'/consentimentos/dossie_saude')->assertOk();
    $saude = collect($r->json('consentimentos'))->firstWhere('finalidade', 'dossie_saude');
    expect($saude['vigente'])->toBeTrue()->and($saude['concedido_em'])->toBe(now()->toDateString())->and($saude['revogavel'])->toBeTrue();

    $this->postJson('/associacoes/m/'.$g['token'].'/consentimentos/dossie_saude')->assertOk();
    // SUPERADMIN: leitura das linhas da fixture.
    $linhas = ConsentimentoAssociada::withoutGlobalScopes()->where('business_id', $this->b98)->where('associada_id', $this->a98->id)->where('finalidade', 'dossie_saude')->get();
    expect($linhas)->toHaveCount(1)->and($linhas->first()->canal)->toBe('app')->and($linhas->first()->revoked_at)->toBeNull();
});

// ── "Vou participar" da assembleia ─────────────────────────────────────────

it('UC-ASSOCG-10 · "Vou participar": sem PIN 403; passada ou de outra associação 404; confirmar marca só o próprio associado', function () {
    $assoc = (int) $this->a98->associacao_id;
    $colega = ajcAssociada($this->b98, (int) $this->u98->id, $assoc);
    $futura = ajcAssembleia($this->b98, $assoc);
    $passada = ajcAssembleia($this->b98, $assoc, ['data' => now()->subDays(2)]);
    $outraAssoc = (int) Associacao::withoutGlobalScopes()->create(['business_id' => $this->b98, 'nome' => 'Outra Associação '.uniqid(), 'cidade' => 'Cidade Fixture'])->id; // SUPERADMIN: fixture.
    $deOutra = ajcAssembleia($this->b98, $outraAssoc);

    $g = $this->servico->emitir($this->a98);
    $this->postJson('/associacoes/m/'.$g['token'].'/assembleias/'.$futura->id.'/confirmar')->assertForbidden();
    $this->postJson('/associacoes/m/inexistente.'.str_repeat('a', 64).'/assembleias/'.$futura->id.'/confirmar')->assertNotFound()->assertJsonPath('erro', 'link_invalido');

    ajcEntrar($this, $g);
    $this->postJson('/associacoes/m/'.$g['token'].'/assembleias/'.$passada->id.'/confirmar')->assertNotFound();
    $this->postJson('/associacoes/m/'.$g['token'].'/assembleias/'.$deOutra->id.'/confirmar')->assertNotFound();
    $this->postJson('/associacoes/m/'.$g['token'].'/assembleias/'.$futura->id.'/confirmar')->assertOk()->assertJsonPath('ok', true);

    expect(ajcProps($this, $g['token'])['assembleia'])->toMatchArray(['id' => (int) $futura->id, 'confirmada' => true]);
    $linhas = DB::table('assoc_assembleia_confirmacoes')->where('business_id', $this->b98)->whereIn('assembleia_id', [$futura->id, $passada->id, $deOutra->id])->get();
    expect($linhas)->toHaveCount(1)->and((int) $linhas[0]->contact_id)->toBe((int) $this->a98->contact_id);

    // A confirmação de um não marca o colega da mesma associação.
    $gc = $this->servico->emitir($colega);
    ajcEntrar($this, $gc);
    expect(ajcProps($this, $gc['token'])['assembleia'])->toMatchArray(['id' => (int) $futura->id, 'confirmada' => false]);
});

it('UC-AMB-07 · UC-ASSOCG-10 · no site vivafibro.com.br o "Vou participar" grava, como no app', function () {
    $futura = ajcAssembleia($this->b98, (int) $this->a98->associacao_id);
    $g = $this->servico->emitir($this->a98);
    $site = 'https://vivafibro.com.br';

    // O link entregue é o do app no site (`{url_base}/paciente/{token}`): o PIN entra por ele.
    $this->postJson($site.'/paciente/'.$g['token'].'/pin', ['pin' => $g['pin']])->assertOk();
    expect(ajcProps($this, $g['token'], $site)['assembleia']['confirmada'])->toBeFalse();

    // O botão do Membro.tsx posta no mesmo domínio em que a página abriu.
    $this->postJson($site.'/associacoes/m/'.$g['token'].'/assembleias/'.$futura->id.'/confirmar')->assertOk()->assertJsonPath('ok', true);
    expect(DB::table('assoc_assembleia_confirmacoes')->where('business_id', $this->b98)->where('assembleia_id', $futura->id)->where('contact_id', $this->a98->contact_id)->count())->toBe(1)
        ->and(ajcProps($this, $g['token'], $site)['assembleia']['confirmada'])->toBeTrue();
});

// ── Mensalidade, direitos e documentos ─────────────────────────────────────

it('US-ASSOC-024 · UC-AMB-17 · com a mensalidade gerada, o associado vê a próxima em aberto com o valor da associação; o colega sem mensalidade não vê a dele', function () {
    if (! Schema::hasColumn('assoc_associacoes', 'mensalidade_valor') || ! Schema::hasTable('rb_subscriptions') || ! Schema::hasTable('fin_titulos')
        || ! app()->bound(\Modules\Financeiro\Contracts\CriaTituloAReceber::class)) {
        $this->markTestSkipped('Exige RecurringBilling + Financeiro ativos (mensalidade, ADR 0470).');
    }
    $comMensal = ajcAssociada($this->b98, (int) $this->u98->id, null, ['mensalidade_valor' => 30, 'mensalidade_dia' => 10]);
    $colega = ajcAssociada($this->b98, (int) $this->u98->id, (int) $comMensal->associacao_id);

    // Gera pelo serviço (o mesmo que a tela chama), como o AssociacoesMensalidadeContratoTest UC-ASSOCI-13.
    app(\Modules\Associacoes\Services\MensalidadesDaAssociada::class)->gerar($comMensal);

    $g = $this->servico->emitir($comMensal);
    ajcEntrar($this, $g);
    $m = ajcProps($this, $g['token'])['mensalidade'];
    expect($m['situacao'])->not->toBe('sem_mensalidade')
        ->and($m['proxima'])->not->toBeNull()
        ->and((float) $m['proxima']['valor'])->toBe(30.0)
        ->and($m['proxima']['vencimento'])->toMatch('/^\d{4}-\d{2}-\d{2}$/')
        ->and($m['pagar_url'])->toBeNull();

    $gc = $this->servico->emitir($colega);
    ajcEntrar($this, $gc);
    $mc = ajcProps($this, $gc['token'])['mensalidade'];
    expect($mc['situacao'])->toBe('sem_mensalidade')->and($mc['proxima'])->toBeNull();
});

it('US-ASSOC-027 · UC-AMB-12 · guia de direitos é o mesmo do site (Modules/Direitos) e os documentos da carteirinha aparecem faltando antes da etapa 2', function () {
    $g = $this->servico->emitir($this->a98);
    ajcEntrar($this, $g);
    $area = ajcProps($this, $g['token'])['area'];

    expect($area['direitos'])->toHaveKeys(['guia', 'leis'])->and($area['direitos']['leis'])->toBeArray();
    if (class_exists(\Modules\Direitos\Services\GuiaDireitos::class)) {
        expect(array_column($area['direitos']['guia'], 'chave'))->toBe(array_column(\Modules\Direitos\Services\GuiaDireitos::secoes(), 'chave'))
            ->and($area['direitos']['guia'])->not->toBeEmpty();
        foreach ($area['direitos']['guia'] as $secao) {
            expect($secao)->toHaveKeys(['titulo', 'resumo', 'pontos', 'cuidado']);
        }
    }

    // Sem pedido de carteirinha, nada conta como entregue.
    expect($area['documentos'])->not->toBeEmpty()
        ->and(collect($area['documentos'])->every(fn ($d) => $d['entregue'] === false && is_string($d['titulo']) && $d['titulo'] !== ''))->toBeTrue();
});

// ── Tier 0 ─────────────────────────────────────────────────────────────────

it('UC-AMB-15 · Tier 0 · usuário logado no ERP da empresa 99 abrindo o link da 98 vê só o dono do link — a sessão do ERP não muda o que o token resolve', function () {
    $colega = ajcAssociada($this->b98, (int) $this->u98->id, (int) $this->a98->associacao_id);
    $u99 = $this->usuarioComPermissoes([AssociacoesAcesso::PERMISSAO, AssociacoesAcesso::PERMISSAO_EDITAR], $this->seededSupportClientTenant());
    $a99 = ajcAssociada($this->b99, (int) $u99->id);

    ajcComoAssociacao($this, $u99, $this->b99);
    $g = $this->servico->emitir($this->a98);
    ajcEntrar($this, $g);
    $versao = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
    $r = $this->get('/associacoes/m/'.$g['token'], ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest', 'X-Inertia-Version' => (string) $versao])->assertOk();

    expect($r->json('props.dados.nome'))->toBe(ajcNome($this->a98));
    $this->assertStringNotContainsString(ajcNome($colega), (string) $r->getContent(), 'a área trouxe outro associado da 98');
    $this->assertStringNotContainsString(ajcNome($a99), (string) $r->getContent(), 'a sessão do ERP da 99 vazou para a área da 98');

    // E o mesmo usuário da 99 não emite nem revoga link de associado da 98 (403 do portão do pacote ou
    // 404 da empresa: os dois negam sem revelar o associado); o link da 98 segue vivo.
    expect($this->postJson('/associacoes/associadas/'.$this->a98->id.'/portal')->status())->toBeIn([403, 404]);
    expect($this->deleteJson('/associacoes/associadas/'.$this->a98->id.'/portal')->status())->toBeIn([403, 404]);
    expect(ajcProps($this, $g['token'])['etapa'])->toBe('dados');
});

// ── Meus profissionais (PR C4 · ADR 0474) ──────────────────────────────────

/** Liga o ambiente do C4 (pacotes + conselho falso + e-mail falso), ou pula se não houver o schema. */
function ajcAmbienteProfissionais($t): void
{
    if (! Schema::hasTable('np_convites_profissional') || ! Schema::hasTable('np_compartilhamentos') || ! Schema::hasTable('clinica_atendimentos')
        || ! class_exists(\Modules\Clinica\Tests\Support\ClinicaFixtures::class)) {
        $t->markTestSkipped('Exige MySQL com as migrations do C4 (NucleoPaciente + Clinica, ADR 0474).');
    }
    // withoutVite() é protected no TestCase: chama no escopo do próprio teste.
    (fn () => $this->withoutVite())->call($t);
    $t->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
    \Modules\Clinica\Tests\Support\ClinicaFixtures::ambiente();
    \Modules\Clinica\Tests\Support\ClinicaFixtures::conselhoFalso();
    Mail::fake();
}

it('US-ASSOC-029 · UC-AMPROF-01 · cancelar convite: o de outro associado é 404; cancelado some da lista, o link deixa de abrir; sem PIN 403', function () {
    ajcAmbienteProfissionais($this);
    $F = \Modules\Clinica\Tests\Support\ClinicaFixtures::class;
    $dono98 = (int) DB::table('business')->where('id', $this->b98)->value('owner_id');
    $a = $F::associadoNoPortal($this->b98, $dono98, 'Ana Fixture');
    $b = $F::associadoNoPortal($this->b98, $dono98, 'Bia Fixture');

    $r = $this->postJson("/associacoes/m/{$a['token']}/profissionais/convites", ['nome' => 'Dra. Fixture', 'canal' => 'email', 'contato' => 'dra.'.uniqid().'@exemplo.test'])->assertCreated();
    $convite = (int) $r->json('convites.0.id');
    $link = basename((string) $r->json('link'));

    // O link de B não alcança o convite de A.
    $this->deleteJson("/associacoes/m/{$b['token']}/profissionais/convites/{$convite}")->assertNotFound();
    expect(DB::table('np_convites_profissional')->where('id', $convite)->value('revogado_em'))->toBeNull();

    $this->deleteJson("/associacoes/m/{$a['token']}/profissionais/convites/{$convite}")->assertOk()->assertJsonPath('convites', []);
    expect(DB::table('np_convites_profissional')->where('id', $convite)->value('revogado_em'))->not->toBeNull()
        ->and(DB::table('np_auditoria')->where('business_id', $this->b98)->where('evento', 'convite_profissional_revogado')->where('referencia_id', $convite)->count())->toBe(1);

    $versao = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
    $tela = $this->get('/convite/profissional/'.$link, ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest', 'X-Inertia-Version' => (string) $versao])->assertOk();
    expect($tela->json('props.erro'))->toBe('convite_invalido');

    session()->flush();
    $this->deleteJson("/associacoes/m/{$a['token']}/profissionais/convites/{$convite}")->assertForbidden()->assertJsonPath('erro', 'pin_pendente');
    $this->patchJson("/associacoes/m/{$a['token']}/profissionais/1", ['permissoes' => ['ver_etapas' => true]])->assertForbidden();
    $this->deleteJson("/associacoes/m/{$a['token']}/profissionais/1")->assertForbidden();
});

it('US-ASSOC-029 · UC-AMPROF-03 · UC-AMPROF-04 · Tier 0: outro associado (98) ou de outra empresa (99) não revoga o profissional; revogado não se altera mais (422)', function () {
    ajcAmbienteProfissionais($this);
    $F = \Modules\Clinica\Tests\Support\ClinicaFixtures::class;
    $dono98 = (int) DB::table('business')->where('id', $this->b98)->value('owner_id');
    $dono99 = (int) DB::table('business')->where('id', $this->b99)->value('owner_id');
    $a = $F::associadoNoPortal($this->b98, $dono98, 'Ana Fixture');
    $c = $F::clinicaIndicada($this, $a['token']);
    $F::sair($this);
    $b = $F::associadoNoPortal($this->b98, $dono98, 'Bia Fixture');
    $de99 = $F::associadoNoPortal($this->b99, $dono99, 'Carla Fixture');

    foreach ([$b['token'], $de99['token']] as $alheio) {
        $this->deleteJson("/associacoes/m/{$alheio}/profissionais/{$c['compartilhamento']}")->assertNotFound()->assertJsonPath('erro', 'nao_encontrado');
        $this->patchJson("/associacoes/m/{$alheio}/profissionais/{$c['compartilhamento']}", ['permissoes' => ['ver_evolucao' => true]])->assertNotFound();
    }
    expect(DB::table('np_compartilhamentos')->where('id', $c['compartilhamento'])->value('revogado_em'))->toBeNull();

    // O dono revoga: a lista dele mostra "revogado" e mudar permissão passa a ser recusado.
    $r = $this->deleteJson("/associacoes/m/{$a['token']}/profissionais/{$c['compartilhamento']}")->assertOk();
    $prof = collect($r->json('profissionais'))->firstWhere('id', $c['compartilhamento']);
    expect($prof['vigente'])->toBeFalse()->and($prof['etapa'])->toBe('revogado')->and($prof['revogado_em'])->toBe(now()->toDateString());
    $this->patchJson("/associacoes/m/{$a['token']}/profissionais/{$c['compartilhamento']}", ['permissoes' => ['ver_etapas' => true]])
        ->assertStatus(422)->assertJsonPath('erro', 'revogado');

    // A área de B não lista o profissional de A.
    $versao = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
    $tela = $this->get("/associacoes/m/{$b['token']}/profissionais", ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest', 'X-Inertia-Version' => (string) $versao])->assertOk();
    expect($tela->json('props.profissionais'))->toBe([])->and($tela->json('props.convites'))->toBe([]);
});

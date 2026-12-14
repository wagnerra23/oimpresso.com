<?php

declare(strict_types=1);
// @covers-us US-ASSOC-044
// @covers-us US-ASSOC-045
// @covers-us US-ASSOC-046
// Cobre UC-AMB-60..64 (Public/Membro.casos.md) e UC-AMEXT-01/02 (Public/DaAssociacao.casos.md),
// em Modules/Associacoes/Resources/js/Pages/Associacoes/.

use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Associacoes\Entities\Associacao;
use Modules\Associacoes\Entities\Associada;
use Modules\Associacoes\Entities\Aula;
use Modules\Associacoes\Entities\AulaInscricao;
use Modules\Associacoes\Entities\ParceiroExame;
use Modules\Associacoes\Entities\Pesquisa;
use Modules\Associacoes\Entities\PesquisaResposta;
use Modules\Associacoes\Services\AssociacoesAcesso;
use Modules\Associacoes\Services\AulasEmGrupo;
use Modules\Associacoes\Services\LinkDoAppDaAssociada;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Exames com desconto, pesquisa e aulas em grupo na área do associado (US-ASSOC-044/045/046), pelo mesmo
 * link + PIN do app do paciente (ADR 0488; o link antigo da área saiu em 2026-12-05). Tenant 98 × 99 (ADR 0358), nomes fictícios.
 *
 * ⚠️ SKIP em SQLite: schema UltimatePOS (LC-13). A lane é verticais-pest (MySQL).
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('assoc_aulas')) {
        $this->markTestSkipped('Exige MySQL com as migrations do Modules/Associacoes (ADR 0358).');
    }
    $this->b98 = (int) $this->seededTenant()->id;
    $this->b99 = (int) $this->seededSupportClientTenant()->id;

    $fake = Mockery::mock(ModuleUtil::class)->makePartial();
    $fake->shouldReceive('hasThePermissionInSubscription')
        ->andReturnUsing(fn ($biz, $perm) => $perm === AssociacoesAcesso::PACOTE && in_array((int) $biz, [$this->b98, $this->b99], true));
    app()->instance(ModuleUtil::class, $fake);

    $this->u98 = $this->usuarioComPermissoes([AssociacoesAcesso::PERMISSAO], $this->seededTenant());
    $this->u99 = $this->usuarioComPermissoes([AssociacoesAcesso::PERMISSAO], $this->seededSupportClientTenant());
    $this->a98 = extrasAssociada($this->b98, (int) $this->u98->id);
    $this->a99 = extrasAssociada($this->b99, (int) $this->u99->id);
    $this->servico = app(LinkDoAppDaAssociada::class);
});

function extrasAssociada(int $biz, int $userId, ?int $associacaoId = null): Associada
{
    // SUPERADMIN: fixture grava na empresa do teste; o isolamento é provado nos asserts.
    $assoc = $associacaoId ?? (int) Associacao::withoutGlobalScopes()->create(['business_id' => $biz, 'nome' => 'Associação Extras '.uniqid(), 'cidade' => 'Cidade Fixture'])->id;
    $contato = (int) DB::table('contacts')->insertGetId([
        'business_id' => $biz, 'type' => 'customer', 'name' => 'Associada Extras '.uniqid(),
        'mobile' => '4899'.random_int(1000000, 9999999), 'contact_status' => 'active', 'created_by' => $userId, 'created_at' => now(), 'updated_at' => now(),
    ]);

    // SUPERADMIN: idem.
    return Associada::withoutGlobalScopes()->create([
        'business_id' => $biz, 'associacao_id' => $assoc, 'contact_id' => $contato, 'entrou_em' => now()->subYear()->toDateString(),
    ])->refresh();
}

/** Abre a área pelo link do app com o PIN do app (ADR 0488) e devolve o token. */
function extrasEntrar($t, Associada $a): string
{
    $g = app(LinkDoAppDaAssociada::class)->emitir($a);
    $t->postJson('/paciente/'.$g['token'].'/pin', ['pin' => $g['pin']])->assertOk();

    return (string) $g['token'];
}

function extrasTela($t, string $url): array
{
    $r = $t->get($url, ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest',
        'X-Inertia-Version' => (string) app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request())]);
    $r->assertOk();

    return (array) $r->json('props');
}

function extrasPremium(Associada $a): void
{
    // SUPERADMIN: liga o Premium na ficha do teste.
    Associacao::withoutGlobalScopes()->whereKey($a->associacao_id)->update(['plano' => 'premium']);
}

function extrasAula(Associada $a, int $vagas = 6): Aula
{
    // SUPERADMIN: fixture direto no banco.
    return Aula::withoutGlobalScopes()->create([
        'business_id' => (int) $a->business_id, 'associacao_id' => (int) $a->associacao_id,
        'inicio' => now()->addDays(2), 'titulo' => 'Alongamento Fixture', 'vagas' => $vagas,
    ]);
}

function extrasAvaliar(Associada $a): void
{
    app(AulasEmGrupo::class)->registrarAvaliacao($a, now()->toDateString(), 1);
}

it('UC-AMB-60 · exames com desconto: parceiro, preço e coleta em grupo, sem "plano de saúde" em lugar nenhum; sem parceiro a tela não existe', function () {
    $token = extrasEntrar($this, $this->a98);
    $this->get('/associacoes/m/'.$token.'/descontos')->assertNotFound();

    // SUPERADMIN: fixture direto no banco.
    ParceiroExame::withoutGlobalScopes()->create([
        'business_id' => $this->b98, 'associacao_id' => (int) $this->a98->associacao_id, 'parceiro' => 'Laboratório Fixture', 'exame' => 'Hemograma',
        'preco_desconto' => 19.9, 'coleta_em' => now()->addWeek(), 'coleta_local' => 'Sede Fixture',
    ]);
    $p = extrasTela($this, '/associacoes/m/'.$token.'/descontos');
    expect($p['tela'])->toBe('descontos')
        ->and($p['descontos'])->toHaveCount(1)
        ->and($p['descontos'][0]['preco_desconto'])->toBe(19.9)
        ->and($p['descontos'][0]['coleta']['local'])->toBe('Sede Fixture')
        ->and(mb_strtolower(json_encode($p, JSON_UNESCAPED_UNICODE)))->not->toContain('plano de saúde')
        ->and(mb_strtolower(json_encode($p, JSON_UNESCAPED_UNICODE)))->not->toContain('cobertura');
    $fonte = mb_strtolower((string) file_get_contents(base_path('Modules/Associacoes/Resources/js/Pages/Associacoes/Public/DaAssociacao.tsx')));
    expect($fonte)->not->toContain('plano de saúde');
});

it('UC-AMB-61 · exame que o SUS faz mostra também o caminho pelo SUS', function () {
    $token = extrasEntrar($this, $this->a98);
    // SUPERADMIN: fixture direto no banco.
    ParceiroExame::withoutGlobalScopes()->create(['business_id' => $this->b98, 'associacao_id' => (int) $this->a98->associacao_id, 'parceiro' => 'Lab A', 'exame' => 'Glicemia', 'sus_cobre' => true]);
    // SUPERADMIN: idem.
    ParceiroExame::withoutGlobalScopes()->create(['business_id' => $this->b98, 'associacao_id' => (int) $this->a98->associacao_id, 'parceiro' => 'Lab B', 'exame' => 'Ressonância', 'sus_cobre' => false]);
    $p = extrasTela($this, '/associacoes/m/'.$token.'/descontos');
    $porExame = collect($p['descontos'])->keyBy('exame');
    expect($porExame['Glicemia']['pelo_sus'])->toContain('UBS')
        ->and($porExame['Ressonância']['pelo_sus'])->toBeNull();
});

it('UC-AMB-62 · pesquisa: responder é opcional, a pessoa vê o que respondeu e pode retirar', function () {
    // SUPERADMIN: fixture direto no banco.
    $pesq = Pesquisa::withoutGlobalScopes()->create(['business_id' => $this->b98, 'associacao_id' => (int) $this->a98->associacao_id, 'pergunta' => 'Melhor horário?', 'opcoes' => ['Manhã', 'Tarde']]);
    $token = extrasEntrar($this, $this->a98);
    $p = extrasTela($this, '/associacoes/m/'.$token.'/pesquisas');
    expect($p['pesquisas'][0]['minha'])->toBeNull();
    // Pular não grava nada.
    // SUPERADMIN: leitura de conferência.
    expect(PesquisaResposta::withoutGlobalScopes()->where('pesquisa_id', $pesq->id)->count())->toBe(0);

    $r = $this->postJson('/associacoes/m/'.$token.'/pesquisas/'.$pesq->id, ['opcao' => 1])->assertOk();
    expect($r->json('pesquisas.0.minha'))->toBe(1);
    $this->postJson('/associacoes/m/'.$token.'/pesquisas/'.$pesq->id, ['opcao' => 7])->assertStatus(422);
    $r = $this->deleteJson('/associacoes/m/'.$token.'/pesquisas/'.$pesq->id)->assertOk();
    expect($r->json('pesquisas.0.minha'))->toBeNull();
    // SUPERADMIN: leitura de conferência.
    expect(PesquisaResposta::withoutGlobalScopes()->where('pesquisa_id', $pesq->id)->count())->toBe(0);
});

it('UC-AMB-63 · aulas em grupo: só no Premium, 1ª aula só depois da avaliação, turma de até 6, sem ver os outros', function () {
    $token = extrasEntrar($this, $this->a98);
    // Sem Premium: a tela não existe (sem cadeado, sem "assine").
    $this->get('/associacoes/m/'.$token.'/aulas')->assertNotFound();

    extrasPremium($this->a98);
    $aula = extrasAula($this->a98);
    $p = extrasTela($this, '/associacoes/m/'.$token.'/aulas');
    expect($p['aulas']['avaliada'])->toBeFalse()->and($p['aulas']['aulas'][0]['vagas_livres'])->toBe(6);
    // Sem avaliação: não entra.
    $this->postJson('/associacoes/m/'.$token.'/aulas/'.$aula->id.'/inscricao')->assertStatus(422)->assertJsonPath('ok', false);

    // Turma cheia com 6 avaliados; o 7º recebe "Turma cheia" e a próxima data.
    $proxima = extrasAula($this->a98);
    Aula::withoutGlobalScopes()->whereKey($proxima->id)->update(['inicio' => now()->addDays(9)]); // SUPERADMIN: fixture.
    foreach (range(1, 6) as $i) {
        $outra = extrasAssociada($this->b98, (int) $this->u98->id, (int) $this->a98->associacao_id);
        extrasAvaliar($outra);
        expect(app(AulasEmGrupo::class)->inscrever($outra, (int) $aula->id)['ok'])->toBeTrue();
    }
    extrasAvaliar($this->a98);
    $cheia = $this->postJson('/associacoes/m/'.$token.'/aulas/'.$aula->id.'/inscricao')->assertStatus(422);
    expect($cheia->json('recado'))->toBe('Turma cheia.')->and($cheia->json('proxima'))->not->toBeNull();

    // Os outros inscritos não aparecem: só o número de vagas e se ELE está inscrito.
    $p = extrasTela($this, '/associacoes/m/'.$token.'/aulas');
    expect(array_keys($p['aulas']['aulas'][0]))->toBe(['id', 'titulo', 'quando', 'profissional', 'vagas_livres', 'inscrito'])
        ->and(AulasEmGrupo::REGRA_CAMERA['camera_do_associado_visivel_para'])->toBe(['fisioterapeuta'])
        ->and(AulasEmGrupo::REGRA_CAMERA['associados_se_veem'])->toBeFalse();

    // Na próxima aula entra, e sai quando quiser.
    $this->postJson('/associacoes/m/'.$token.'/aulas/'.$proxima->id.'/inscricao')->assertOk()->assertJsonPath('ok', true);
    $this->deleteJson('/associacoes/m/'.$token.'/aulas/'.$proxima->id.'/inscricao')->assertOk();
    // SUPERADMIN: leitura de conferência.
    expect(AulaInscricao::withoutGlobalScopes()->where('aula_id', $proxima->id)->count())->toBe(0);
});

it('UC-AMB-64 · mensalidade em aberto não tira a vaga, e o app nunca oferece compra', function () {
    extrasPremium($this->a98);
    $aula = extrasAula($this->a98);
    extrasAvaliar($this->a98);
    // A inscrição não lê mensalidade: o serviço das aulas não conhece a classe da mensalidade.
    $fonte = (string) file_get_contents(base_path('Modules/Associacoes/Services/AulasEmGrupo.php'));
    expect($fonte)->not->toContain('MensalidadesDaAssociada')->and($fonte)->not->toContain('fin_titulos');

    $token = extrasEntrar($this, $this->a98);
    $this->postJson('/associacoes/m/'.$token.'/aulas/'.$aula->id.'/inscricao')->assertOk()->assertJsonPath('ok', true);
    $p = extrasTela($this, '/associacoes/m/'.$token.'/aulas');
    $texto = mb_strtolower(json_encode($p, JSON_UNESCAPED_UNICODE));
    expect($p['aulas']['incluida'])->toBe(AulasEmGrupo::INCLUIDA)
        ->and($texto)->not->toContain('comprar')->and($texto)->not->toContain('assine')->and($texto)->not->toContain('r$');
});

it('UC-AMEXT-01 · sem PIN, nada: as telas voltam para o PIN e as ações dão 403', function () {
    extrasPremium($this->a98);
    $aula = extrasAula($this->a98);
    // SUPERADMIN: fixture direto no banco.
    $pesq = Pesquisa::withoutGlobalScopes()->create(['business_id' => $this->b98, 'associacao_id' => (int) $this->a98->associacao_id, 'pergunta' => 'P?', 'opcoes' => ['A', 'B']]);
    $g = $this->servico->emitir($this->a98);
    foreach (['descontos', 'pesquisas', 'aulas'] as $tela) {
        $this->get('/associacoes/m/'.$g['token'].'/'.$tela)->assertRedirect('/associacoes/m/'.$g['token']);
    }
    $this->postJson('/associacoes/m/'.$g['token'].'/pesquisas/'.$pesq->id, ['opcao' => 0])->assertStatus(403);
    $this->postJson('/associacoes/m/'.$g['token'].'/aulas/'.$aula->id.'/inscricao')->assertStatus(403);
    // SUPERADMIN: leitura de conferência.
    expect(PesquisaResposta::withoutGlobalScopes()->where('pesquisa_id', $pesq->id)->exists())->toBeFalse();
});

it('UC-AMEXT-02 · o associado da 99 não responde a pesquisa nem entra na aula da 98', function () {
    extrasPremium($this->a98);
    $aula = extrasAula($this->a98);
    // SUPERADMIN: fixture direto no banco.
    $pesq = Pesquisa::withoutGlobalScopes()->create(['business_id' => $this->b98, 'associacao_id' => (int) $this->a98->associacao_id, 'pergunta' => 'P?', 'opcoes' => ['A', 'B']]);
    $token99 = extrasEntrar($this, $this->a99);
    $this->postJson('/associacoes/m/'.$token99.'/pesquisas/'.$pesq->id, ['opcao' => 0])->assertNotFound();
    $this->postJson('/associacoes/m/'.$token99.'/aulas/'.$aula->id.'/inscricao')->assertNotFound();
    $p = extrasTela($this, '/associacoes/m/'.$token99.'/pesquisas');
    expect($p['pesquisas'])->toBe([]);
    // SUPERADMIN: leitura de conferência.
    expect(PesquisaResposta::withoutGlobalScopes()->where('pesquisa_id', $pesq->id)->exists())->toBeFalse()
        ->and(AulaInscricao::withoutGlobalScopes()->where('aula_id', $aula->id)->exists())->toBeFalse();
});

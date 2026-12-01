<?php

declare(strict_types=1);
// @covers-us US-EF-001
// @covers-us US-EF-002
// @covers-us US-EF-003
// Cobre UC-EF-00..01 (resources/js/Pages/EducacaoFisica/Index.casos.md) e UC-EFA-01..06 (Acompanhamento.casos.md).

use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Modules\EducacaoFisica\Entities\AjusteDose;
use Modules\EducacaoFisica\Entities\Passagem;
use Modules\EducacaoFisica\Entities\PlanoIndividual;
use Modules\EducacaoFisica\Http\Controllers\DataController;
use Modules\EducacaoFisica\Services\EducacaoFisicaAcesso as EF;
use Modules\Fisio\Entities\Checkin;
use Modules\Fisio\Entities\Record;
use Modules\Fisio\Tests\Support\FisioFixtures as F;
use Modules\LinhaCuidado\Entities\Linha;
use Modules\LinhaCuidado\Entities\Membro;
use Modules\LinhaCuidado\Entities\Plano;
use Modules\LinhaCuidado\Services\LinhaCuidadoAcesso as LC;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Passagem da fisio, plano individual assinado e ajuste de dose (US-EF-001/002/003 · ADR 0461 · Res. CONFEF 542/2024).
 * Alcance nos dois eixos: entre empresas (98 × 99, ADR 0358) e dentro da equipe (só educador físico e o fisio do
 * pilates abrem; nutricionista e carteira do LinhaCuidado, não). Só quem tem o conselho completo grava.
 * ⚠️ SKIP em SQLite: leia assertions.
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('ef_passagens') || ! Schema::hasTable('lc_planos') || ! Schema::hasTable('fisio_patients')) {
        $this->markTestSkipped('Exige MySQL com as migrations do EducacaoFisica, do LinhaCuidado e do Fisio (ADR 0358).');
    }
    Carbon::setTestNow('2026-12-01 09:00:00');
    Storage::fake((string) config('educacaofisica.encaminhamento.disco'));
    $this->b98 = (int) $this->seededTenant()->id;
    $this->b99 = (int) $this->seededSupportClientTenant()->id;
    efPacotes($this, [EF::PACOTE, LC::PACOTE]);

    $this->edf = $this->usuarioComPermissoes([EF::PERMISSAO], $this->seededTenant());
    $this->semCref = $this->usuarioComPermissoes([EF::PERMISSAO], $this->seededTenant());
    $this->fisio = $this->usuarioComPermissoes([EF::PERMISSAO], $this->seededTenant());
    $this->nutri = $this->usuarioComPermissoes([EF::PERMISSAO, LC::PERMISSAO], $this->seededTenant());
    $this->carteira = $this->usuarioComPermissoes([EF::PERMISSAO, LC::PERMISSAO, LC::PERMISSAO_CARTEIRA, LC::PERMISSAO_EDITAR], $this->seededTenant());
    $this->edf99 = $this->usuarioComPermissoes([EF::PERMISSAO], $this->seededSupportClientTenant());

    $this->pac = F::paciente($this->b98, (int) $this->edf->id);
    $this->pac2 = F::paciente($this->b98, (int) $this->edf->id);
    $this->pac99 = F::paciente($this->b99, (int) $this->edf99->id);
    $this->plano = efPlano($this->b98, (int) $this->pac->id);
    $this->planoB = efPlano($this->b98, (int) $this->pac2->id);
    $this->plano99 = efPlano($this->b99, (int) $this->pac99->id);

    efMembro($this->plano, $this->edf, 'educador_fisico', 'CREF', '012345-G', 'SC');
    efMembro($this->plano, $this->semCref, 'educador_fisico', 'CREF', null, null);
    efMembro($this->plano, $this->fisio, 'fisioterapeuta', 'CREFITO', '1234-F', 'SC');
    efMembro($this->plano, $this->nutri, 'nutricionista', 'CRN', '12345', 'SC');
    efMembro($this->planoB, $this->nutri, 'nutricionista', 'CRN', '12345', 'SC');
    efMembro($this->plano99, $this->edf99, 'educador_fisico', 'CREF', '999-G', 'PR');
});

afterEach(fn () => Carbon::setTestNow());

/** Empresas 98 e 99 com os pacotes dados; nenhuma outra. */
function efPacotes($t, array $pacotes): void
{
    $fake = Mockery::mock(ModuleUtil::class)->makePartial();
    $fake->shouldReceive('hasThePermissionInSubscription')
        ->andReturnUsing(fn ($biz, $perm) => in_array($perm, $pacotes, true) && in_array((int) $biz, [$t->b98, $t->b99], true));
    app()->instance(ModuleUtil::class, $fake);
}

function efComo($t, $user): void
{
    $t->actingAs($user);
    session(['user.business_id' => (int) $user->business_id]);
}

function efPlano(int $biz, int $pacienteId): Plano
{
    // SUPERADMIN: fixture grava na empresa do teste; o alcance é provado nos asserts.
    $linha = Linha::withoutGlobalScopes()->firstOrCreate(['business_id' => $biz, 'codigo' => 'fibromialgia'], ['nome' => 'Fibromialgia']);

    // SUPERADMIN: idem.
    return Plano::withoutGlobalScopes()->create([
        'business_id' => $biz, 'fhir_id' => (string) Str::uuid(), 'linha_id' => $linha->id, 'paciente_id' => $pacienteId,
        'titulo' => 'Plano Fixture', 'situacao' => 'ativo', 'inicio' => now()->subWeeks(8)->toDateString(),
    ]);
}

function efMembro(Plano $plano, $user, string $papel, string $conselho, ?string $registro, ?string $uf): Membro
{
    // SUPERADMIN: idem.
    return Membro::withoutGlobalScopes()->create([
        'business_id' => $plano->business_id, 'plano_id' => $plano->id, 'tipo' => 'profissional', 'papel' => $papel,
        'user_id' => $user->id, 'conselho' => $conselho, 'registro' => $registro, 'uf' => $uf, 'entrou_em' => now()->toDateString(),
    ]);
}

/** @return list<int> planos da lista /educacao-fisica. */
function efPlanosDaLista($t): array
{
    $ids = null;
    $t->get('/educacao-fisica')->assertOk()->assertInertia(function (AssertableInertia $p) use (&$ids) {
        $p->component('EducacaoFisica/Index');
        $ids = array_map(fn ($l) => (int) $l['plano_id'], $p->toArray()['props']['pacientes']);
    });

    return $ids;
}

function efPassagem($t, Plano $plano, array $extra = [])
{
    return $t->from("/educacao-fisica/planos/{$plano->id}")->post("/educacao-fisica/planos/{$plano->id}/passagens", $extra + [
        'resumo_alta' => 'Alta da fisio: tolera 20 minutos de caminhada sem piora.',
        'restricoes' => ['Sem impacto', 'Evitar carga acima da cabeça'],
        'encaminhamento' => UploadedFile::fake()->create('encaminhamento.pdf', 120, 'application/pdf'),
    ]);
}

function efPlanoIndividual(array $extra = []): array
{
    return $extra + [
        'modalidade' => 'caminhada', 'objetivo' => 'Caminhar 30 minutos sem piora da dor', 'frequencia_semanal' => 3,
        'volume_min' => 20, 'nivel' => 1, 'borg_alvo_min' => 3, 'borg_alvo_max' => 5, 'dor_base' => 4,
        'a_distancia' => false, 'termo_aceito' => true, 'termo_canal' => 'presencial',
    ];
}

it('UC-EF-00 · o menu Educação física aparece no grupo SAÚDE com pacote e permissão; sem um deles, 403', function () {
    efComo($this, $this->edf);
    \Menu::create('admin-sidebar-menu', fn ($menu) => $menu);
    (new DataController())->modifyAdminMenu();
    $item = collect((new \App\Services\LegacyMenuAdapter())->build())->firstWhere('label', 'Educação física');
    $this->assertNotNull($item, 'o item Educação física deveria estar na sidebar');
    expect(parse_url((string) $item['href'], PHP_URL_PATH))->toBe('/educacao-fisica');
    $this->get('/educacao-fisica')->assertOk();

    // Controle negativo 1: mesma empresa, sem educacaofisica.access → sem menu e 403.
    $sem = $this->usuarioComPermissoes([], $this->seededTenant());
    efComo($this, $sem);
    \Menu::create('admin-sidebar-menu', fn ($menu) => $menu);
    (new DataController())->modifyAdminMenu();
    expect(array_column((new \App\Services\LegacyMenuAdapter())->build(), 'label'))->not->toContain('Educação física');
    $this->get('/educacao-fisica')->assertForbidden();

    // Controle negativo 2: sem o pacote do módulo → 403. Controle negativo 3: sem o do LinhaCuidado → 403.
    efComo($this, $this->edf);
    efPacotes($this, [LC::PACOTE]);
    $this->get('/educacao-fisica')->assertForbidden();
    efPacotes($this, [EF::PACOTE]);
    $this->get('/educacao-fisica')->assertForbidden();
});

it('UC-EF-01 · a lista traz só os planos em que o usuário é educador físico ou fisio do pilates; a 99 nunca', function () {
    efComo($this, $this->edf);
    expect(efPlanosDaLista($this))->toBe([(int) $this->plano->id]);
    efComo($this, $this->fisio);
    expect(efPlanosDaLista($this))->toBe([(int) $this->plano->id]);

    // Nutricionista das duas equipes e carteira do LinhaCuidado: nenhum.
    efComo($this, $this->nutri);
    expect(efPlanosDaLista($this))->toBe([]);
    efComo($this, $this->carteira);
    expect(efPlanosDaLista($this))->toBe([]);

    efComo($this, $this->edf99);
    expect(efPlanosDaLista($this))->toBe([(int) $this->plano99->id]);
});

it('UC-EFA-01 · só o profissional do plano abre; nutricionista, carteira e 99 → 404, inclusive ao gravar', function () {
    efComo($this, $this->edf);
    $this->get("/educacao-fisica/planos/{$this->plano->id}")->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
        ->component('EducacaoFisica/Acompanhamento')
        ->where('plano.id', (int) $this->plano->id)
        ->where('perfil.pode_prescrever', true)
        ->where('perfil.registro', '012345-G'));

    foreach ([$this->nutri, $this->carteira, $this->edf99] as $u) {
        efComo($this, $u);
        $this->get("/educacao-fisica/planos/{$this->plano->id}")->assertNotFound();
        efPassagem($this, $this->plano)->assertNotFound();
        $this->post("/educacao-fisica/planos/{$this->plano->id}/prescricoes", efPlanoIndividual())->assertNotFound();
    }
    expect(Passagem::withoutGlobalScopes()->where('plano_id', $this->plano->id)->count())->toBe(0); // SUPERADMIN: nada gravou.
});

it('UC-EFA-02 · passagem guarda resumo de alta, restrições e o encaminhamento; resumo da fisio vem pré-preenchido', function () {
    // Avaliação assinada da fisio (lida pelo Model do dono, Record::secaoDoLaudo).
    // SUPERADMIN: o teste semeia um registro assinado do Fisio sem passar pela rota dele.
    Record::withoutGlobalScopes()->create([
        'business_id' => $this->b98, 'patient_id' => $this->pac->id, 'kind' => 'avaliacao',
        'body' => ['diagnostico_cinesiologico' => 'Baixa tolerância ao exercício', 'prognostico_cinesiologico' => 'Favorável'],
        'signed_by' => $this->fisio->id, 'signed_crefito' => '1234-F', 'signed_at' => '2026-11-20 10:00:00',
    ]);
    efComo($this, $this->edf);
    $this->get("/educacao-fisica/planos/{$this->plano->id}")->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
        ->where('resumo_fisio.texto', fn ($t) => str_contains((string) $t, 'Baixa tolerância ao exercício') && str_contains((string) $t, 'CREFITO 1234-F')));

    // Sem o anexo → recusado.
    efPassagem($this, $this->plano, ['encaminhamento' => null])->assertSessionHasErrors('encaminhamento');
    efPassagem($this, $this->plano)->assertRedirect()->assertSessionHasNoErrors();

    $p = Passagem::query()->where('plano_id', $this->plano->id)->firstOrFail();
    expect($p->restricoes)->toBe(['Sem impacto', 'Evitar carga acima da cabeça'])
        ->and((int) $p->business_id)->toBe($this->b98)
        ->and((int) $p->paciente_id)->toBe((int) $this->pac->id)
        ->and($p->fisio_assinado_em?->toDateString())->toBe('2026-11-20')
        ->and(strlen($p->encaminhamento_sha256))->toBe(64);
    Storage::disk((string) config('educacaofisica.encaminhamento.disco'))->assertExists($p->encaminhamento_path);

    // O arquivo abre para quem acompanha o plano; para a 99, 404.
    $this->get("/educacao-fisica/planos/{$this->plano->id}/passagens/{$p->id}/encaminhamento")->assertOk()->assertHeader('Content-Type', 'application/pdf');
    efComo($this, $this->edf99);
    $this->get("/educacao-fisica/planos/{$this->plano->id}/passagens/{$p->id}/encaminhamento")->assertNotFound();
    $this->get("/educacao-fisica/planos/{$this->plano99->id}/passagens/{$p->id}/encaminhamento")->assertNotFound();
});

it('UC-EFA-03 · sem passagem não há prescrição; plano assinado com CREF e termo; a distância vale 30 dias', function () {
    efComo($this, $this->edf);
    $url = "/educacao-fisica/planos/{$this->plano->id}/prescricoes";
    $this->from("/educacao-fisica/planos/{$this->plano->id}")->post($url, efPlanoIndividual())->assertSessionHasErrors('passagem');
    expect(PlanoIndividual::query()->where('plano_id', $this->plano->id)->count())->toBe(0);

    efPassagem($this, $this->plano)->assertSessionHasNoErrors();
    // Termo não aceito → recusado.
    $this->from("/educacao-fisica/planos/{$this->plano->id}")->post($url, efPlanoIndividual(['termo_aceito' => false]))->assertSessionHasErrors('termo_aceito');
    // Borg máximo abaixo do mínimo → recusado.
    $this->from("/educacao-fisica/planos/{$this->plano->id}")->post($url, efPlanoIndividual(['borg_alvo_min' => 6, 'borg_alvo_max' => 4]))->assertSessionHasErrors('borg_alvo_max');

    $this->post($url, efPlanoIndividual())->assertRedirect()->assertSessionHasNoErrors();
    $this->post($url, efPlanoIndividual(['a_distancia' => true, 'termo_canal' => 'app']))->assertRedirect()->assertSessionHasNoErrors();

    $planos = PlanoIndividual::query()->where('plano_id', $this->plano->id)->orderBy('id')->get();
    expect($planos)->toHaveCount(2)
        ->and($planos[0]->conselho)->toBe('CREF')->and($planos[0]->registro)->toBe('012345-G')->and($planos[0]->uf)->toBe('SC')
        ->and($planos[0]->valido_ate)->toBeNull()
        ->and($planos[0]->termo_versao)->toBe(config('educacaofisica.termo.versao'))
        ->and($planos[0]->assinaturaConfere())->toBeTrue()
        ->and((int) $planos[1]->substitui_id)->toBe((int) $planos[0]->id)
        ->and($planos[1]->valido_ate?->toDateString())->toBe('2026-12-31')
        ->and($planos[1]->termo_canal)->toBe('app');
    Carbon::setTestNow('2027-01-01 09:00:00');
    expect($planos[1]->vencido())->toBeTrue();
});

it('UC-EFA-04 · CREFITO só prescreve pilates; sem registro no conselho lê, mas não grava (403)', function () {
    efComo($this, $this->edf);
    efPassagem($this, $this->plano)->assertSessionHasNoErrors();
    $url = "/educacao-fisica/planos/{$this->plano->id}/prescricoes";

    efComo($this, $this->fisio);
    $this->get("/educacao-fisica/planos/{$this->plano->id}")->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->where('perfil.modalidades', ['pilates']));
    $this->from("/educacao-fisica/planos/{$this->plano->id}")->post($url, efPlanoIndividual())->assertSessionHasErrors('modalidade');
    $this->post($url, efPlanoIndividual(['modalidade' => 'pilates']))->assertRedirect()->assertSessionHasNoErrors();
    expect(PlanoIndividual::query()->where('plano_id', $this->plano->id)->pluck('conselho')->all())->toBe(['CREFITO']);

    efComo($this, $this->semCref);
    $this->get("/educacao-fisica/planos/{$this->plano->id}")->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->where('perfil.pode_prescrever', false));
    $this->post($url, efPlanoIndividual())->assertForbidden();
    efPassagem($this, $this->plano)->assertForbidden();
    $this->post("/educacao-fisica/planos/{$this->plano->id}/ajustes", ['dor_24h' => 4, 'borg' => 4, 'decisao' => 'aprovada'])->assertForbidden();
    expect(PlanoIndividual::query()->where('plano_id', $this->plano->id)->count())->toBe(1);
});

it('UC-EFA-05 · motor de dose: prévia, aprovar sobe 10%, piorou volta um nível; a decisão fica gravada', function () {
    efComo($this, $this->edf);
    efPassagem($this, $this->plano)->assertSessionHasNoErrors();
    $this->post("/educacao-fisica/planos/{$this->plano->id}/prescricoes", efPlanoIndividual())->assertSessionHasNoErrors();
    $show = "/educacao-fisica/planos/{$this->plano->id}";
    $url = "{$show}/ajustes";

    // Prévia (só leitura): dor 24 h 5 (base 4 + 2 = 6) e Borg 4 no alvo 3–5.
    $this->get("{$show}?dor_24h=5&borg=4")->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
        ->where('sugestao.regra', 'subir_volume')->where('sugestao.volume_para', 22)->where('dose.volume_min', 20));
    expect(AjusteDose::query()->count())->toBe(0);

    $this->post($url, ['dor_24h' => 5, 'borg' => 4, 'decisao' => 'aprovada'])->assertRedirect()->assertSessionHasNoErrors();
    $this->get($show)->assertInertia(fn (AssertableInertia $p) => $p->where('dose.volume_min', 22)->where('dose.nivel', 2));

    // Recusar não muda a dose, mas fica registrado.
    $this->post($url, ['dor_24h' => 5, 'borg' => 4, 'decisao' => 'recusada', 'nota' => 'Semana de provas'])->assertSessionHasNoErrors();
    $this->get($show)->assertInertia(fn (AssertableInertia $p) => $p->where('dose.volume_min', 22));

    // Piorou (dor 24 h 8 > 6) → volta um nível.
    $this->post($url, ['dor_24h' => 8, 'borg' => 4, 'decisao' => 'aprovada'])->assertSessionHasNoErrors();
    $a = AjusteDose::query()->where('plano_id', $this->plano->id)->orderBy('id')->get();
    expect($a->pluck('regra')->all())->toBe(['subir_volume', 'subir_volume', 'voltar_nivel'])
        ->and($a->pluck('decisao')->all())->toBe(['aprovada', 'recusada', 'aprovada'])
        ->and($a[2]->volume_de)->toBe(22)->and($a[2]->volume_para)->toBe(20)->and($a[2]->nivel_para)->toBe(1)
        ->and($a[2]->versao)->toBe('dose-ef-v1')->and($a[2]->conselho)->toBe('CREF')
        ->and($a[1]->nota)->toBe('Semana de provas');
    $this->get($show)->assertInertia(fn (AssertableInertia $p) => $p->where('dose.volume_min', 20)->where('dose.nivel', 1));
});

it('UC-EFA-06 · a dor do app do Fisio (check-in de hoje ou ontem) é sugerida como dor de 24 h', function () {
    efComo($this, $this->edf);
    $this->get("/educacao-fisica/planos/{$this->plano->id}")->assertInertia(fn (AssertableInertia $p) => $p->where('dor_app', null));

    // SUPERADMIN: o teste semeia o check-in do app do Fisio sem passar pelo portal.
    Checkin::withoutGlobalScopes()->create(['business_id' => $this->b98, 'patient_id' => $this->pac->id, 'date' => '2026-11-25', 'pain' => 2]);
    $this->get("/educacao-fisica/planos/{$this->plano->id}")->assertInertia(fn (AssertableInertia $p) => $p->where('dor_app', null)); // velho demais
    // SUPERADMIN: idem.
    Checkin::withoutGlobalScopes()->create(['business_id' => $this->b98, 'patient_id' => $this->pac->id, 'date' => '2026-11-30', 'pain' => 6]);
    $this->get("/educacao-fisica/planos/{$this->plano->id}")->assertInertia(fn (AssertableInertia $p) => $p
        ->where('dor_app.dor', 6)->where('dor_app.data', '2026-11-30'));
});

<?php

declare(strict_types=1);
// @covers-us US-JURIDICO-013
// @covers-us US-JURIDICO-014
// @covers-us US-JURIDICO-016
// @covers-us US-JURIDICO-017
// Cobre UC-ESCRIT-00..04 (resources/js/Pages/Juridico/Escritorio.casos.md)
// e UC-ESCAS-00..08 (resources/js/Pages/Juridico/EscritorioCaso.casos.md).

use App\Contact;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;
use Modules\Juridico\Entities\Caso;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Modules\Juridico\Entities\Acesso;
use Modules\Juridico\Entities\Dossie;
use Modules\Juridico\Entities\EventoFuncional;
use Modules\Juridico\Entities\Prazo;
use Modules\Juridico\Entities\ProvaQuesito;
use Modules\Juridico\Entities\Prova;
use Modules\Juridico\Entities\Quesito;
use Modules\Juridico\Http\Controllers\DataController;
use Modules\Juridico\Services\JuridicoAcesso as JUR;
use Modules\Juridico\Tests\Support\JuridicoFixtures as J;
use Modules\LinhaCuidado\Services\LinhaCuidadoAcesso as LC;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Fundação do modo escritório (AdvPerícia · US-JURIDICO-013/014 · ADR 0468): pacote próprio, grupo JURÍDICO no
 * menu, caixa e caso do escritório isolados por empresa (98 × 99, ADR 0358) e sem misturar com o caso da
 * associação (J1), que segue igual. Tabelas só-inclusão da matriz e do dossiê.
 * ⚠️ SKIP em SQLite: leia assertions.
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('jr_provas') || ! Schema::hasColumn('jr_casos', 'origem')) {
        $this->markTestSkipped('Exige MySQL com as migrations do Juridico, incluindo a do lote J2 (ADR 0358).');
    }
    // Este arquivo prova o envio e o download; a leitura por OCR (ligada em produção) tem o próprio teste com IA falsa.
    config(['juridico.ocr.ligado' => false]);
    $this->b98 = (int) $this->seededTenant()->id;
    $this->b99 = (int) $this->seededSupportClientTenant()->id;
    J::pacotes([$this->b98, $this->b99], [JUR::PACOTE_ESCRITORIO]);

    $this->adv = $this->usuarioComPermissoes([JUR::PERMISSAO], $this->seededTenant());
    $this->adv99 = $this->usuarioComPermissoes([JUR::PERMISSAO], $this->seededSupportClientTenant());
    $this->perfil = J::advogado($this->adv, '30001');
    $this->perfil99 = J::advogado($this->adv99, '30002');

    $this->caso = jrEscCaso($this->b98, $this->perfil->id, (int) $this->adv->id, 'Cliente Fixture 98');
    $this->caso99 = jrEscCaso($this->b99, $this->perfil99->id, (int) $this->adv99->id, 'Cliente Fixture 99');
});

/** Caso do escritório com um cliente inventado (contacts) na empresa dada. */
function jrEscCaso(int $biz, int $advogadoId, int $userId, string $nome): Caso
{
    $cliente = new Contact();
    $cliente->business_id = $biz;
    $cliente->type = 'customer';
    $cliente->name = $nome;
    $cliente->contact_status = 'active';
    $cliente->created_by = $userId;
    $cliente->save();

    // SUPERADMIN: fixture grava em duas empresas; o escopo é provado nos asserts.
    return Caso::withoutGlobalScopes()->create([
        'business_id' => $biz, 'origem' => Caso::ORIGEM_ESCRITORIO, 'advogado_id' => $advogadoId, 'contact_id' => (int) $cliente->id,
        'tipo' => 'aposentadoria_pcd', 'beneficio_alvo' => 'aposentadoria_pcd', 'situacao' => 'novo',
    ]);
}

/** Cliente inventado (contacts) na empresa dada. */
function jrEscCliente(int $biz, int $userId, string $nome): Contact
{
    $c = new Contact();
    $c->business_id = $biz;
    $c->type = 'customer';
    $c->name = $nome;
    $c->contact_status = 'active';
    $c->created_by = $userId;
    $c->save();

    return $c;
}

/** Caso da associação (J1) na empresa dada, sem passar pela tela de autorização. */
function jrEscCasoDaAssociacao(int $biz, int $advogadoId, int $userId): Caso
{
    // SUPERADMIN: fixture grava a autorização e o caso do modo associação para provar que o escritório não os vê.
    $aut = \Modules\Juridico\Entities\Autorizacao::withoutGlobalScopes()->create([
        'business_id' => $biz, 'plano_id' => 810000 + $biz, 'paciente_id' => 910000 + $biz, 'advogado_id' => $advogadoId,
        'escopo' => ['cnis'], 'finalidade' => 'Fixture', 'meio' => 'termo_assinado', 'concedida_em' => now(), 'registrada_por' => $userId,
    ]);

    // SUPERADMIN: idem.
    return Caso::withoutGlobalScopes()->create([
        'business_id' => $biz, 'autorizacao_id' => $aut->id, 'advogado_id' => $advogadoId,
        'plano_id' => 810000 + $biz, 'paciente_id' => 910000 + $biz, 'tipo' => 'bpc', 'situacao' => 'novo',
    ]);
}

/** Itens que o modifyAdminMenu publicou, com o grupo. */
function jrEscMenu(): array
{
    \Menu::create('admin-sidebar-menu', fn ($menu) => $menu);
    (new DataController())->modifyAdminMenu();

    return collect((new \App\Services\LegacyMenuAdapter())->build())
        ->filter(fn ($i) => ($i['group'] ?? null) === 'juridico' || ($i['label'] ?? null) === 'Jurídico')
        ->values()->all();
}

it('UC-ESCRIT-00 · com o pacote do escritório e a permissão, "Casos" no grupo JURÍDICO; sem eles, nada', function () {
    J::como($this, $this->adv);
    $itens = jrEscMenu();
    // Cada onda do J2 acrescenta o seu item quando a rota existe: Quesitos (US-JURIDICO-017), Gestão e Prazos (US-JURIDICO-030).
    expect(array_column($itens, 'label'))->toBe(['Casos', 'Gestão', 'Quesitos', 'Prazos'])
        ->and(array_unique(array_column($itens, 'group')))->toBe(['juridico'])
        ->and(parse_url((string) $itens[0]['href'], PHP_URL_PATH))->toBe('/juridico/escritorio');

    $sem = $this->usuarioComPermissoes([], $this->seededTenant());
    J::como($this, $sem);
    expect(jrEscMenu())->toBe([]);

    // Só o pacote da associação: o item segue no grupo REDE, como no J1 (sem o grupo JURÍDICO).
    J::pacotes([$this->b98, $this->b99], [JUR::PACOTE, LC::PACOTE]);
    J::como($this, $this->adv);
    $itens = jrEscMenu();
    expect($itens)->toHaveCount(1)
        ->and($itens[0]['label'])->toBe('Jurídico')
        ->and($itens[0]['group'])->toBe('rede');
});

it('UC-ESCRIT-01 · a caixa do escritório mostra só os casos do escritório da empresa', function () {
    $daAssociacao = jrEscCasoDaAssociacao($this->b98, $this->perfil->id, (int) $this->adv->id);
    J::como($this, $this->adv);

    $this->get('/juridico/escritorio')->assertOk()->assertInertia(function (AssertableInertia $p) use ($daAssociacao) {
        $p->component('Juridico/Escritorio');
        $casos = $p->toArray()['props']['casos'];
        $ids = array_map(fn ($c) => (int) $c['id'], $casos);
        expect($ids)->toBe([(int) $this->caso->id])
            ->and($ids)->not->toContain((int) $this->caso99->id)
            ->and($ids)->not->toContain((int) $daAssociacao->id)
            ->and($casos[0]['cliente'])->toBe('Cliente Fixture 98')
            ->and($casos[0]['beneficio'])->toBe('Aposentadoria da pessoa com deficiência (LC 142)');
    });
});

it('UC-ESCRIT-02 · sem o pacote do escritório, 403; a caixa da associação segue', function () {
    J::pacotes([$this->b98, $this->b99], [JUR::PACOTE, LC::PACOTE]);
    J::como($this, $this->adv);
    $this->get('/juridico/escritorio')->assertForbidden();
    $this->get('/juridico/escritorio/casos/'.$this->caso->id)->assertForbidden();
    $this->get('/juridico')->assertOk();
});

it('UC-ESCRIT-03 · abrir caso: cliente da própria empresa, advogado da sessão como responsável; cliente de outra empresa é recusado', function () {
    $cliente = jrEscCliente($this->b98, (int) $this->adv->id, 'Cliente Novo 98');
    $deOutra = jrEscCliente($this->b99, (int) $this->adv99->id, 'Cliente Novo 99');
    J::como($this, $this->adv);

    $antes = Caso::query()->count();
    $this->post('/juridico/escritorio/casos', ['contact_id' => $deOutra->id, 'beneficio_alvo' => 'bpc'])->assertSessionHasErrors('contact_id');
    $this->post('/juridico/escritorio/casos', ['contact_id' => $cliente->id, 'beneficio_alvo' => 'inventado'])->assertSessionHasErrors('beneficio_alvo');
    expect(Caso::query()->count())->toBe($antes);

    $resp = $this->post('/juridico/escritorio/casos', ['contact_id' => $cliente->id, 'beneficio_alvo' => 'auxilio_incapacidade']);
    $novo = Caso::query()->where('contact_id', $cliente->id)->firstOrFail();
    $resp->assertRedirect('/juridico/escritorio/casos/'.$novo->id);
    expect($novo->origem)->toBe(Caso::ORIGEM_ESCRITORIO)
        ->and((int) $novo->business_id)->toBe($this->b98)
        ->and($novo->advogado_id)->toBe($this->perfil->id)
        ->and($novo->tipo)->toBe('beneficio_incapacidade')
        ->and($novo->situacao)->toBe('novo')
        ->and($novo->autorizacao_id)->toBeNull();

    // Sem perfil OAB ativo, não abre caso.
    $semOab = $this->usuarioComPermissoes([JUR::PERMISSAO], $this->seededTenant());
    J::como($this, $semOab);
    $this->post('/juridico/escritorio/casos', ['contact_id' => $cliente->id, 'beneficio_alvo' => 'bpc'])->assertSessionHasErrors('contact_id');
    expect(Caso::query()->where('contact_id', $cliente->id)->count())->toBe(1);
});

it('UC-ESCRIT-04 · a caixa mostra o próximo prazo aberto do caso e marca o que vence nos próximos dias', function () {
    J::como($this, $this->adv);
    Prazo::query()->create([
        'business_id' => $this->b98, 'caso_id' => $this->caso->id, 'tipo' => 'administrativo', 'descricao' => 'Prazo longe',
        'inicio' => now()->toDateString(), 'dias' => 60, 'contagem' => 'corridos', 'vence_em' => now()->addDays(60)->toDateString(), 'created_by' => (int) $this->adv->id,
    ]);
    Prazo::query()->create([
        'business_id' => $this->b98, 'caso_id' => $this->caso->id, 'tipo' => 'administrativo', 'descricao' => 'Prazo perto',
        'inicio' => now()->toDateString(), 'dias' => 2, 'contagem' => 'corridos', 'vence_em' => now()->addDays(2)->toDateString(), 'created_by' => (int) $this->adv->id,
    ]);

    $this->get('/juridico/escritorio')->assertOk()->assertInertia(function (AssertableInertia $p) {
        $caso = $p->toArray()['props']['casos'][0];
        expect($caso['proximo_prazo'])->toBe(now()->addDays(2)->toDateString())
            ->and($caso['prazo_alerta'])->toBeTrue();
    });
});

it('UC-ESCAS-00 · o caso abre com as seis abas; aba pedida abre, aba desconhecida cai na visão geral', function () {
    J::como($this, $this->adv);
    $url = '/juridico/escritorio/casos/'.$this->caso->id;

    $this->get($url)->assertOk()->assertInertia(function (AssertableInertia $p) {
        $p->component('Juridico/EscritorioCaso')->where('caso.cliente', 'Cliente Fixture 98')->where('aba', 'visao');
        $abas = array_map(fn ($a) => $a['rotulo'], $p->toArray()['props']['abas']);
        expect($abas)->toBe(['Visão geral', 'Provas', 'Matriz', 'Lacunas', 'Linha do tempo', 'Dossiê']);
    });
    $this->get($url.'?aba=matriz')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->where('aba', 'matriz'));
    $this->get($url.'?aba=nada')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->where('aba', 'visao'));
});

it('UC-ESCAS-01 · caso de outra empresa ou da associação não abre (404)', function () {
    $daAssociacao = jrEscCasoDaAssociacao($this->b98, $this->perfil->id, (int) $this->adv->id);
    J::como($this, $this->adv);
    $this->get('/juridico/escritorio/casos/'.$this->caso99->id)->assertNotFound();
    $this->get('/juridico/escritorio/casos/'.$daAssociacao->id)->assertNotFound();
});

it('UC-ESCAS-02 · caso do escritório pede o cliente e não usa autorização; o da associação pede autorização, plano e paciente', function () {
    // SUPERADMIN: grava direto na 98 para provar a regra do model, sem tela.
    expect(fn () => Caso::withoutGlobalScopes()->create([
        'business_id' => $this->b98, 'origem' => Caso::ORIGEM_ESCRITORIO, 'advogado_id' => $this->perfil->id,
        'tipo' => 'bpc', 'situacao' => 'novo',
    ]))->toThrow(InvalidArgumentException::class);

    // SUPERADMIN: idem.
    expect(fn () => Caso::withoutGlobalScopes()->create([
        'business_id' => $this->b98, 'origem' => Caso::ORIGEM_ASSOCIACAO, 'advogado_id' => $this->perfil->id,
        'tipo' => 'bpc', 'situacao' => 'novo',
    ]))->toThrow(InvalidArgumentException::class);

    // SUPERADMIN: idem.
    expect(fn () => Caso::withoutGlobalScopes()->create([
        'business_id' => $this->b98, 'origem' => Caso::ORIGEM_ESCRITORIO, 'advogado_id' => $this->perfil->id,
        'contact_id' => (int) $this->caso->contact_id, 'tipo' => 'bpc', 'beneficio_alvo' => 'inventado', 'situacao' => 'novo',
    ]))->toThrow(InvalidArgumentException::class);
});

it('UC-ESCAS-03 · o painel conta provas e calcula a completude só com a última ligação forte de cada quesito do benefício', function () {
    config(['juridico.quesitos_por_beneficio.aposentadoria_pcd' => ['fixture_painel']]);
    J::como($this, $this->adv);
    $url = '/juridico/escritorio/casos/'.$this->caso->id;

    // Sem prova e sem quesito: vazio (nada inventado).
    $this->get($url)->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->loadDeferredProps(fn (AssertableInertia $r) => $r
        ->where('painel.provas', 0)->where('painel.completude', null)->where('painel.lacunas', null)));

    $q1 = Quesito::query()->create(['modelo' => 'fixture_painel', 'codigo' => 'P1', 'texto' => 'Quesito 1', 'origem' => 'cnj', 'ordem' => 1]);
    $q2 = Quesito::query()->create(['modelo' => 'fixture_painel', 'codigo' => 'P2', 'texto' => 'Quesito 2', 'origem' => 'cnj', 'ordem' => 2]);
    $prova = Prova::query()->create(['business_id' => $this->b98, 'caso_id' => $this->caso->id, 'tipo' => 'laudo', 'titulo' => 'Laudo fixture', 'origem' => 'escritorio']);
    $ligar = fn (Quesito $q, string $forca) => ProvaQuesito::query()->create([
        'business_id' => $this->b98, 'prova_id' => $prova->id, 'quesito_id' => $q->id, 'forca' => $forca, 'registrado_por' => (int) $this->adv->id,
    ]);
    $ligar($q1, 'forte');
    $ligar($q2, 'forte');
    $ligar($q2, 'parcial'); // a última ligação do par vale: Q2 deixa de ser forte

    $this->get($url)->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->loadDeferredProps(fn (AssertableInertia $r) => $r
        ->where('painel.provas', 1)->where('painel.provas_pendentes', 1)
        ->where('painel.quesitos', 2)->where('painel.quesitos_fortes', 1)
        ->where('painel.completude', 50)->where('painel.lacunas', 1)));
});

it('UC-ESCAS-04 · prazos e procuração do J1 trabalham no caso do escritório; caso de outra empresa dá 404', function () {
    J::como($this, $this->adv);
    $base = '/juridico/casos/'.$this->caso->id;

    $this->post($base.'/prazos', ['tipo' => 'administrativo', 'descricao' => 'Recurso ao CRPS', 'inicio' => now()->toDateString(), 'dias' => 30])
        ->assertSessionHasNoErrors();
    $this->post($base.'/documentos', ['modelo' => 'procuracao', 'campos' => [
        'outorgante_nome' => 'Cliente Fixture 98', 'outorgante_qualificacao' => 'brasileiro, fixture', 'poderes' => '', 'cidade' => 'Tubarão',
    ]])->assertSessionHasNoErrors();

    expect(Prazo::query()->where('caso_id', $this->caso->id)->pluck('descricao')->all())->toBe(['Recurso ao CRPS'])
        ->and(\Modules\Juridico\Entities\Documento::query()->where('caso_id', $this->caso->id)->count())->toBe(1);

    $this->get('/juridico/escritorio/casos/'.$this->caso->id)->assertOk()->assertInertia(function (AssertableInertia $p) {
        $props = $p->toArray()['props'];
        expect(array_column($props['prazos'], 'descricao'))->toBe(['Recurso ao CRPS'])
            ->and($props['documentos'])->toHaveCount(1)
            ->and($props['cnis']['disponivel'])->toBeTrue()
            ->and($props['cnis']['itens'])->toBe([]);
    });

    // O mesmo caminho do J1 não abre o caso do escritório da 99.
    $this->post('/juridico/casos/'.$this->caso99->id.'/prazos', ['tipo' => 'administrativo', 'descricao' => 'Não pode', 'inicio' => now()->toDateString(), 'dias' => 5])
        ->assertNotFound();
    // SUPERADMIN: confere na 99 que nada foi gravado pela 98.
    expect(Prazo::withoutGlobalScopes()->where('caso_id', $this->caso99->id)->count())->toBe(0);
});

it('UC-ESCAS-05 · o catálogo de quesitos-guia vem da migration e não se edita; cada benefício tem os seus', function () {
    $painel = app(\Modules\Juridico\Services\PainelDoCaso::class);
    $pcd = $painel->quesitosDoBeneficio('aposentadoria_pcd');
    $incap = $painel->quesitosDoBeneficio('auxilio_incapacidade');
    $bpc = $painel->quesitosDoBeneficio('bpc');

    expect($pcd->pluck('codigo')->all())->toBe(['D01', 'D02', 'D03', 'D04', 'D05', 'D06', 'D07', 'D08', 'D09', 'D10'])
        ->and($pcd->pluck('origem')->unique()->all())->toBe(['guia'])
        ->and($incap->count())->toBe(12)
        ->and($bpc->count())->toBe(12)
        ->and($painel->quesitosDoBeneficio('inventado')->count())->toBe(0);

    $q = $pcd->first();
    expect(fn () => $q->update(['texto' => 'mudado']))->toThrow(LogicException::class)
        ->and(fn () => $q->delete())->toThrow(LogicException::class);
});

it('UC-ESCAS-06 · ligar prova ao quesito: só prova do caso e quesito do benefício; a última ligação vale', function () {
    J::como($this, $this->adv);
    $url = '/juridico/escritorio/casos/'.$this->caso->id;
    $quesitos = app(\Modules\Juridico\Services\PainelDoCaso::class)->quesitosDoBeneficio('aposentadoria_pcd');
    $q = $quesitos->firstWhere('codigo', 'D06');
    $deOutroBeneficio = app(\Modules\Juridico\Services\PainelDoCaso::class)->quesitosDoBeneficio('auxilio_incapacidade')->first();
    $prova = Prova::query()->create(['business_id' => $this->b98, 'caso_id' => $this->caso->id, 'tipo' => 'laudo', 'titulo' => 'Laudo mobilidade', 'origem' => 'escritorio']);
    // SUPERADMIN: prova do caso da 99 para provar que a 98 não a liga.
    $alheia = Prova::withoutGlobalScopes()->create(['business_id' => $this->b99, 'caso_id' => $this->caso99->id, 'tipo' => 'laudo', 'titulo' => 'Laudo 99', 'origem' => 'escritorio']);

    $this->post($url.'/matriz', ['prova_id' => $alheia->id, 'quesito_id' => $q->id, 'forca' => 'forte'])->assertSessionHasErrors('prova_id');
    $this->post($url.'/matriz', ['prova_id' => $prova->id, 'quesito_id' => $deOutroBeneficio->id, 'forca' => 'forte'])->assertSessionHasErrors('quesito_id');
    $this->post($url.'/matriz', ['prova_id' => $prova->id, 'quesito_id' => $q->id, 'forca' => 'inventada'])->assertSessionHasErrors('forca');
    expect(ProvaQuesito::query()->where('prova_id', $prova->id)->count())->toBe(0);

    $this->post($url.'/matriz', ['prova_id' => $prova->id, 'quesito_id' => $q->id, 'forca' => 'parcial'])->assertSessionHasNoErrors();
    $this->post($url.'/matriz', ['prova_id' => $prova->id, 'quesito_id' => $q->id, 'forca' => 'forte'])->assertSessionHasNoErrors();
    $linhas = ProvaQuesito::query()->where('prova_id', $prova->id)->orderBy('id')->get();
    expect($linhas->pluck('forca')->all())->toBe(['parcial', 'forte'])
        ->and($linhas->last()->registrado_por)->toBe((int) $this->adv->id);

    $this->get($url.'?aba=matriz')->assertOk()->assertInertia(function (AssertableInertia $p) use ($prova) {
        $matriz = collect($p->toArray()['props']['matriz'])->keyBy('codigo');
        expect($matriz)->toHaveCount(10)
            ->and($matriz['D06']['situacao'])->toBe('forte')
            ->and($matriz['D06']['provas'][0]['prova_id'])->toBe((int) $prova->id)
            ->and($matriz['D01']['situacao'])->toBe('lacuna')
            ->and(array_column($p->toArray()['props']['provas'], 'id'))->toBe([(int) $prova->id]);
    });

    // "Sem prova" desfaz a ligação sem apagar a linha.
    $this->post($url.'/matriz', ['prova_id' => $prova->id, 'quesito_id' => $q->id, 'forca' => 'falta'])->assertSessionHasNoErrors();
    $this->get($url.'?aba=lacunas')->assertOk()->assertInertia(function (AssertableInertia $p) {
        $matriz = collect($p->toArray()['props']['matriz'])->keyBy('codigo');
        expect($matriz['D06']['situacao'])->toBe('lacuna')->and($matriz['D06']['provas'])->toBe([]);
    });
    expect(ProvaQuesito::query()->where('prova_id', $prova->id)->count())->toBe(3);
});

it('UC-ESCAS-07 · enviar prova: arquivo em disco privado com sha256, registro de acesso no envio e no download', function () {
    Storage::fake((string) config('juridico.disco'));
    J::como($this, $this->adv);
    $url = '/juridico/escritorio/casos/'.$this->caso->id.'/provas';

    $this->post($url, ['arquivo' => UploadedFile::fake()->create('nota.txt', 5, 'text/plain'), 'tipo' => 'laudo', 'titulo' => 'Errado'])->assertSessionHasErrors('arquivo');
    $this->post($url, ['arquivo' => UploadedFile::fake()->create('laudo.pdf', 50, 'application/pdf'), 'tipo' => 'inventado', 'titulo' => 'Errado'])->assertSessionHasErrors('tipo');
    expect(Prova::query()->where('caso_id', $this->caso->id)->count())->toBe(0);

    $arquivo = UploadedFile::fake()->create('laudo.pdf', 50, 'application/pdf');
    $esperado = hash_file('sha256', $arquivo->getRealPath());
    $this->post($url, ['arquivo' => $arquivo, 'tipo' => 'laudo', 'titulo' => 'Laudo reumatologia', 'data_documento' => '2025-03-10'])->assertSessionHasNoErrors();

    $prova = Prova::query()->where('caso_id', $this->caso->id)->firstOrFail();
    expect($prova->sha256)->toBe($esperado)
        ->and($prova->leitura)->toBe('pendente')
        ->and($prova->origem)->toBe('escritorio')
        ->and(str_starts_with((string) $prova->arquivo, config('juridico.pasta_provas').'/'.$this->b98.'/'.$this->caso->id.'/'))->toBeTrue();
    Storage::disk((string) config('juridico.disco'))->assertExists((string) $prova->arquivo);

    $this->get($url.'/'.$prova->id.'/arquivo')->assertOk();
    expect(Acesso::query()->where('caso_id', $this->caso->id)->whereIn('acao', ['prova_enviada', 'prova_baixada'])->pluck('acao')->sort()->values()->all())
        ->toBe(['prova_baixada', 'prova_enviada']);

    // Prova da 98 não abre pelo caso da 99, nem o caso da 99 recebe envio da 98.
    J::como($this, $this->adv99);
    $this->get('/juridico/escritorio/casos/'.$this->caso->id.'/provas/'.$prova->id.'/arquivo')->assertNotFound();
    J::como($this, $this->adv);
    $this->post('/juridico/escritorio/casos/'.$this->caso99->id.'/provas', ['arquivo' => UploadedFile::fake()->create('x.pdf', 5, 'application/pdf'), 'tipo' => 'laudo', 'titulo' => 'X'])->assertNotFound();
});

it('UC-ESCAS-08 · linha do tempo única por data: eventos do cliente e provas do escritório; sem data, no fim', function () {
    J::como($this, $this->adv);
    Prova::query()->create(['business_id' => $this->b98, 'caso_id' => $this->caso->id, 'tipo' => 'receita', 'titulo' => 'Receita sem data', 'origem' => 'escritorio']);
    Prova::query()->create(['business_id' => $this->b98, 'caso_id' => $this->caso->id, 'tipo' => 'laudo', 'titulo' => 'Laudo 2025', 'origem' => 'escritorio', 'data_documento' => '2025-01-15']);
    EventoFuncional::query()->create(['business_id' => $this->b98, 'caso_id' => $this->caso->id, 'data' => '2024-06-01', 'tipo' => 'clinico', 'descricao' => 'Início das dores', 'marco' => true]);

    $url = '/juridico/escritorio/casos/'.$this->caso->id;
    $this->get($url.'?aba=tempo')->assertOk()->assertInertia(function (AssertableInertia $p) {
        $itens = $p->toArray()['props']['linha_do_tempo'];
        expect(array_column($itens, 'titulo'))->toBe(['Início das dores', 'Laudo 2025', 'Receita sem data'])
            ->and($itens[0]['marco'])->toBeTrue();
    });

    $this->get($url.'?aba=provas')->assertOk()->assertInertia(function (AssertableInertia $p) {
        expect(array_column($p->toArray()['props']['provas_do_caso'], 'titulo'))->toBe(['Laudo 2025', 'Receita sem data']);
    });
    expect(Acesso::query()->where('caso_id', $this->caso->id)->where('acao', 'provas_vistas')->count())->toBe(1);
});

it('US-JURIDICO-013 · matriz e dossiê são só inclusão; o texto de saúde fica cifrado no banco', function () {
    J::como($this, $this->adv);
    $quesito = Quesito::query()->create(['modelo' => 'fixture_j2', 'codigo' => 'Q1', 'texto' => 'Quesito fixture', 'origem' => 'cnj']);
    $prova = Prova::query()->create([
        'business_id' => $this->b98, 'caso_id' => $this->caso->id, 'tipo' => 'laudo', 'titulo' => 'Laudo fixture',
        'origem' => 'escritorio', 'texto_lido' => 'texto de saude fixture',
    ]);
    $ligacao = ProvaQuesito::query()->create([
        'business_id' => $this->b98, 'prova_id' => $prova->id, 'quesito_id' => $quesito->id, 'forca' => 'forte', 'registrado_por' => (int) $this->adv->id,
    ]);
    $dossie = Dossie::query()->create([
        'business_id' => $this->b98, 'caso_id' => $this->caso->id, 'versao' => 1, 'paginas' => 3, 'hash' => str_repeat('a', 64), 'gerado_por' => (int) $this->adv->id,
    ]);

    expect(fn () => $ligacao->update(['forca' => 'parcial']))->toThrow(LogicException::class)
        ->and(fn () => $dossie->delete())->toThrow(LogicException::class)
        ->and(fn () => DB::table('jr_prova_quesito')->where('id', $ligacao->id)->update(['forca' => 'parcial']))->toThrow(\Illuminate\Database\QueryException::class)
        ->and(fn () => DB::table('jr_dossies')->where('id', $dossie->id)->delete())->toThrow(\Illuminate\Database\QueryException::class);

    $cru = (string) DB::table('jr_provas')->where('id', $prova->id)->value('texto_lido');
    expect($cru)->not->toBe('')
        ->and(str_contains($cru, 'texto de saude fixture'))->toBeFalse()
        ->and($prova->fresh()->texto_lido)->toBe('texto de saude fixture');

    // Escopo de empresa: a prova da 98 não aparece para a 99.
    J::como($this, $this->adv99);
    expect(Prova::query()->whereKey($prova->id)->exists())->toBeFalse();
});

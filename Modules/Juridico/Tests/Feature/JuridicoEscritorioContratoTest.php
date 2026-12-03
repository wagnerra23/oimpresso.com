<?php

declare(strict_types=1);
// @covers-us US-JURIDICO-013
// @covers-us US-JURIDICO-014
// Cobre UC-ESCRIT-00..02 (resources/js/Pages/Juridico/Escritorio.casos.md)
// e UC-ESCAS-00..02 (resources/js/Pages/Juridico/EscritorioCaso.casos.md).

use App\Contact;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;
use Modules\Juridico\Entities\Caso;
use Modules\Juridico\Entities\Dossie;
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
    expect($itens)->toHaveCount(1)
        ->and($itens[0]['label'])->toBe('Casos')
        ->and($itens[0]['group'])->toBe('juridico')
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

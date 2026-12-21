<?php

declare(strict_types=1);
// @covers-us US-JURIDICO-020
// @covers-us US-JURIDICO-021
// Cobre UC-ESCPLA-00..03 (EscritorioPlano.casos.md), UC-ESCEQP-00..02 (EscritorioEquipe.casos.md)
// e UC-ESCAUD-00..03 (EscritorioAuditoria.casos.md).

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;
use Modules\Juridico\Entities\Acesso;
use Modules\Juridico\Entities\Caso;
use Modules\Juridico\Http\Controllers\DataController;
use Modules\Juridico\Services\JuridicoAcesso as JUR;
use Modules\Juridico\Tests\Support\JuridicoFixtures as J;
use Modules\Superadmin\Entities\Package;
use Modules\Superadmin\Entities\Subscription;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Gestão do escritório no AdvPerícia (US-JURIDICO-020/021 · ADR 0468): o plano MOSTRA o pacote e a assinatura do
 * Superadmin e ENCAMINHA para a tela de assinatura (nenhuma cobrança nova); a equipe são os usuários e papéis da
 * própria empresa; a auditoria é o jr_acessos do escritório. Sempre só a empresa da sessão (98 × 99, ADR 0358).
 * ⚠️ SKIP em SQLite: leia assertions.
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('jr_dossies') || ! Schema::hasTable('subscriptions')) {
        $this->markTestSkipped('Exige MySQL com as migrations do Juridico do lote J2 e do Superadmin (ADR 0358).');
    }
    $this->b98 = (int) $this->seededTenant()->id;
    $this->b99 = (int) $this->seededSupportClientTenant()->id;
    J::pacotes([$this->b98, $this->b99], [JUR::PACOTE_ESCRITORIO]);

    $this->gestor = $this->usuarioComPermissoes([JUR::PERMISSAO, 'user.view', 'superadmin.access_package_subscriptions'], $this->seededTenant());
    $this->adv = $this->usuarioComPermissoes([JUR::PERMISSAO], $this->seededTenant());
    $this->adv99 = $this->usuarioComPermissoes([JUR::PERMISSAO, 'user.view'], $this->seededSupportClientTenant());
    $this->perfil = J::advogado($this->adv, '50001');
    $this->perfil99 = J::advogado($this->adv99, '50002');
});

/** Pacote do Superadmin inventado; com ou sem o AdvPerícia. */
function jrGesPacote(string $nome, bool $advPericia): Package
{
    return Package::create([
        'name' => $nome, 'description' => 'Fixture', 'location_count' => 1, 'user_count' => 3, 'product_count' => 0, 'invoice_count' => 0,
        'interval' => 'months', 'interval_count' => 1, 'trial_days' => 30, 'price' => 0, 'created_by' => 1, 'sort_order' => 900,
        'is_active' => 1, 'is_private' => 0, 'custom_permissions' => $advPericia ? [JUR::PACOTE_ESCRITORIO => '1'] : ['outro_modulo' => '1'],
    ]);
}

/** Assinatura aprovada e vigente da empresa dada no pacote dado. */
function jrGesAssinatura(int $biz, Package $p): Subscription
{
    return Subscription::create([
        'business_id' => $biz, 'package_id' => $p->id, 'paid_via' => 'offline', 'payment_transaction_id' => 'FIXTURE-JR-GESTAO',
        'start_date' => now()->toDateString(), 'end_date' => now()->addDays(30)->toDateString(), 'trial_end_date' => null,
        'status' => 'approved', 'package_price' => 0, 'created_id' => 1,
        'package_details' => ['name' => $p->name, 'user_count' => 3, JUR::PACOTE_ESCRITORIO => '1'],
    ]);
}

/** Itens do grupo SISTEMA que o modifyAdminMenu do Juridico publicou. */
function jrGesMenu(): array
{
    \Menu::create('admin-sidebar-menu', fn ($menu) => $menu);
    (new DataController())->modifyAdminMenu();

    return collect((new \App\Services\LegacyMenuAdapter())->build())->where('group', 'sistema')->pluck('label')->values()->all();
}

it('UC-ESCPLA-00 · o plano mostra a assinatura e os planos do AdvPerícia da empresa da sessão e encaminha para a assinatura', function () {
    $com = jrGesPacote('Plano fixture AdvPericia', true);
    $sem = jrGesPacote('Plano fixture sem Juridico', false);
    $minha = jrGesAssinatura($this->b98, $com);
    $alheia = jrGesAssinatura($this->b99, $com);
    J::como($this, $this->gestor);

    $this->get('/juridico/escritorio/plano')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
        ->component('Juridico/EscritorioPlano')
        ->where('urls.assinatura', '/subscription')
        ->loadDeferredProps(function (AssertableInertia $r) use ($com, $sem, $minha, $alheia) {
            $plano = $r->toArray()['props']['plano'];
            $ids = array_column($plano['pacotes'], 'id');
            $historico = array_column($plano['historico'], 'id');
            $atual = collect($plano['pacotes'])->firstWhere('id', (int) $com->id);

            expect($ids)->toContain((int) $com->id)
                ->and($ids)->not->toContain((int) $sem->id)
                ->and($atual['atual'])->toBeTrue()
                ->and($atual['pagar'])->toBe('/subscription/'.$com->id.'/pay')
                ->and($plano['ativa']['pacote'])->toBe('Plano fixture AdvPericia')
                ->and($plano['ativa']['tem_juridico'])->toBeTrue()
                ->and($plano['uso']['usuarios_limite'])->toBe(3)
                ->and($historico)->toContain((int) $minha->id)
                ->and($historico)->not->toContain((int) $alheia->id);
        }));
});

it('UC-ESCPLA-01 · sem a permissão da assinatura, 403; sem o pacote do escritório, 403', function () {
    J::como($this, $this->adv);
    $this->get('/juridico/escritorio/plano')->assertForbidden();

    J::pacotes([$this->b98, $this->b99], [JUR::PACOTE]);
    J::como($this, $this->gestor);
    $this->get('/juridico/escritorio/plano')->assertForbidden();
    $this->get('/juridico/escritorio/equipe')->assertForbidden();
    $this->get('/juridico/escritorio/auditoria')->assertForbidden();
});

it('UC-ESCPLA-02 · o menu mostra Plano, Equipe e Auditoria no grupo Sistema só para quem tem a permissão de cada tela', function () {
    J::como($this, $this->gestor);
    expect(jrGesMenu())->toContain('Plano e cobrança', 'Equipe e acessos', 'Auditoria do escritório');

    J::como($this, $this->adv);
    expect(jrGesMenu())->not->toContain('Plano e cobrança')
        ->and(jrGesMenu())->not->toContain('Equipe e acessos')
        ->and(jrGesMenu())->not->toContain('Auditoria do escritório');
});

it('UC-ESCPLA-03 · fim da assinatura do escritório: lê e não grava; sem assinatura anterior, nem lê', function () {
    // Nenhum pacote ativo nas duas empresas; a 98 teve o AdvPerícia e a assinatura acabou ontem.
    J::pacotes([$this->b98, $this->b99], []);
    $pacote = jrGesPacote('Plano fixture AdvPericia vencido', true);
    Subscription::create([
        'business_id' => $this->b98, 'package_id' => $pacote->id, 'paid_via' => 'offline', 'payment_transaction_id' => 'FIXTURE-JR-VENCIDA',
        'start_date' => now()->subDays(31)->toDateString(), 'end_date' => now()->subDay()->toDateString(), 'trial_end_date' => null,
        'status' => 'approved', 'package_price' => 0, 'created_id' => 1,
        'package_details' => ['name' => $pacote->name, 'user_count' => 3, JUR::PACOTE_ESCRITORIO => '1'],
    ]);
    $acesso = app(JUR::class);
    expect($acesso->escritorioSomenteLeitura($this->b98))->toBeTrue()
        ->and($acesso->escritorioSomenteLeitura($this->b99))->toBeFalse();

    $antes = Caso::withoutGlobalScopes()->where('business_id', $this->b98)->count(); // SUPERADMIN: contagem do fixture.
    J::como($this, $this->adv);
    $this->get('/juridico/escritorio')->assertOk();
    // Escrita volta 403 com o aviso (com o pacote ativo, o mesmo POST vazio daria erro de validação, não 403).
    $this->postJson('/juridico/escritorio/casos', [])->assertForbidden()->assertJson(['message' => JUR::AVISO_SOMENTE_LEITURA]);
    $this->post('/juridico/escritorio/casos', [], ['X-Inertia' => 'true'])
        ->assertStatus(303)
        ->assertSessionHas('status', fn ($st) => $st['success'] === 0 && $st['msg'] === JUR::AVISO_SOMENTE_LEITURA);
    expect(Caso::withoutGlobalScopes()->where('business_id', $this->b98)->count())->toBe($antes); // SUPERADMIN: nada gravado.

    // A 99 nunca teve o AdvPerícia: nem lê.
    J::como($this, $this->adv99);
    $this->get('/juridico/escritorio')->assertForbidden();

    // Com o pacote da associação ativo a empresa mudou de modo: o escritório não volta a abrir.
    J::pacotes([$this->b98], [JUR::PACOTE]);
    expect(app(JUR::class)->escritorioSomenteLeitura($this->b98))->toBeFalse();
});

it('UC-ESCEQP-00 · a equipe lista as pessoas da empresa com papel, acesso ao Jurídico e OAB; a 99 não aparece', function () {
    J::como($this, $this->gestor);

    $this->get('/juridico/escritorio/equipe')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
        ->component('Juridico/EscritorioEquipe')
        ->where('pode.convidar', false)
        ->loadDeferredProps(function (AssertableInertia $r) {
            $pessoas = collect($r->toArray()['props']['pessoas'])->keyBy('id');
            $adv = $pessoas->get((int) $this->adv->id);

            expect($pessoas->keys()->all())->not->toContain((int) $this->adv99->id)
                ->and($adv['juridico'])->toBeTrue()
                ->and($adv['oab'])->toContain('50001')
                ->and($adv['papel'])->not->toContain('#')
                ->and($pessoas->get((int) $this->gestor->id)['voce'])->toBeTrue();
        }));
});

it('UC-ESCEQP-01 · quem não tem o Jurídico aparece sem acesso aos casos', function () {
    $semJuridico = $this->usuarioComPermissoes(['user.view'], $this->seededTenant());
    J::como($this, $this->gestor);

    $this->get('/juridico/escritorio/equipe')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
        ->loadDeferredProps(function (AssertableInertia $r) use ($semJuridico) {
            $linha = collect($r->toArray()['props']['pessoas'])->firstWhere('id', (int) $semJuridico->id);
            expect($linha['juridico'])->toBeFalse()->and($linha['casos'])->toBe(0);
        }));
});

it('UC-ESCEQP-02 · sem user.view, a equipe e a auditoria dão 403', function () {
    J::como($this, $this->adv);
    $this->get('/juridico/escritorio/equipe')->assertForbidden();
    $this->get('/juridico/escritorio/auditoria')->assertForbidden();
    $this->get('/juridico/escritorio/auditoria/exportar')->assertForbidden();
});

/** Caso do escritório com um cliente inventado (contacts) na empresa dada. */
function jrGesCaso(int $biz, int $advogadoId, int $userId): Caso
{
    $cliente = new \App\Contact();
    $cliente->business_id = $biz;
    $cliente->type = 'customer';
    $cliente->name = 'Cliente Gestao '.$biz;
    $cliente->contact_status = 'active';
    $cliente->created_by = $userId;
    $cliente->save();

    // SUPERADMIN: fixture grava em duas empresas; o escopo é provado nos asserts.
    return Caso::withoutGlobalScopes()->create([
        'business_id' => $biz, 'origem' => Caso::ORIGEM_ESCRITORIO, 'advogado_id' => $advogadoId, 'contact_id' => (int) $cliente->id,
        'tipo' => 'bpc', 'beneficio_alvo' => 'bpc', 'situacao' => 'novo',
    ]);
}

it('UC-ESCAUD-00 · a auditoria lista o registro do escritório da empresa e nunca o da 99', function () {
    $caso = jrGesCaso($this->b98, $this->perfil->id, (int) $this->adv->id);
    $caso99 = jrGesCaso($this->b99, $this->perfil99->id, (int) $this->adv99->id);
    J::como($this, $this->gestor);
    $nosso = Acesso::query()->create(['business_id' => $this->b98, 'caso_id' => $caso->id, 'user_id' => (int) $this->adv->id, 'acao' => 'prova_baixada', 'detalhes' => ['prova_id' => 7]]);
    // SUPERADMIN: registro da 99 para provar que a 98 não o vê.
    $alheio = Acesso::withoutGlobalScopes()->create(['business_id' => $this->b99, 'caso_id' => $caso99->id, 'user_id' => (int) $this->adv99->id, 'acao' => 'prova_baixada']);

    $this->get('/juridico/escritorio/auditoria')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
        ->component('Juridico/EscritorioAuditoria')
        ->where('filtro', 'tudo')
        ->loadDeferredProps(function (AssertableInertia $r) use ($nosso, $alheio) {
            $linhas = collect($r->toArray()['props']['registros'])->keyBy('id');
            expect($linhas->keys()->all())->toContain((int) $nosso->id)
                ->and($linhas->keys()->all())->not->toContain((int) $alheio->id)
                ->and($linhas->get((int) $nosso->id)['acao'])->toBe('Abriu a prova')
                ->and($linhas->get((int) $nosso->id)['detalhe'])->toBe('Prova #7');
        }));
});

it('UC-ESCAUD-01 · o filtro Exportações mostra só exportações e downloads', function () {
    $caso = jrGesCaso($this->b98, $this->perfil->id, (int) $this->adv->id);
    J::como($this, $this->gestor);
    $exportou = Acesso::query()->create(['business_id' => $this->b98, 'caso_id' => $caso->id, 'user_id' => (int) $this->adv->id, 'acao' => 'exportado', 'detalhes' => ['formato' => 'dossie_pdf', 'versao' => 2, 'paginas' => 16]]);
    $viu = Acesso::query()->create(['business_id' => $this->b98, 'caso_id' => $caso->id, 'user_id' => (int) $this->adv->id, 'acao' => 'caso_visto']);

    $this->get('/juridico/escritorio/auditoria?filtro=exportacoes')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
        ->where('filtro', 'exportacoes')
        ->loadDeferredProps(function (AssertableInertia $r) use ($exportou, $viu) {
            $linhas = collect($r->toArray()['props']['registros'])->keyBy('id');
            expect($linhas->keys()->all())->toContain((int) $exportou->id)
                ->and($linhas->keys()->all())->not->toContain((int) $viu->id)
                ->and($linhas->get((int) $exportou->id)['detalhe'])->toBe('Dossiê em PDF · Versão 2 · 16 páginas');
        }));
});

it('UC-ESCAUD-02 · exportar o registro entrega o CSV da empresa e a exportação também fica registrada', function () {
    $caso = jrGesCaso($this->b98, $this->perfil->id, (int) $this->adv->id);
    J::como($this, $this->gestor);
    Acesso::query()->create(['business_id' => $this->b98, 'caso_id' => $caso->id, 'user_id' => (int) $this->adv->id, 'acao' => 'caso_visto']);

    $csv = $this->get('/juridico/escritorio/auditoria/exportar')->assertOk()->streamedContent();
    expect($csv)->toContain('Quando;Quem;Ação;Detalhe;Caso')
        ->and($csv)->toContain('Abriu o caso');

    $registro = Acesso::query()->where('acao', 'exportado')->whereNull('caso_id')->latest('id')->firstOrFail();
    expect($registro->detalhes['formato'])->toBe('auditoria_csv')
        ->and($registro->user_id)->toBe((int) $this->gestor->id);
});

it('UC-ESCAUD-03 · o registro da auditoria segue só inclusão', function () {
    J::como($this, $this->gestor);
    $a = Acesso::query()->create(['business_id' => $this->b98, 'user_id' => (int) $this->gestor->id, 'acao' => 'caso_visto']);

    expect(fn () => $a->update(['acao' => 'exportado']))->toThrow(LogicException::class)
        ->and(fn () => $a->delete())->toThrow(LogicException::class);
});

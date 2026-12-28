<?php

declare(strict_types=1);
// @covers-us US-CLIN-002
// @covers-us US-CLIN-003
// @covers-us US-CLIN-007
// @covers-us US-ASSOC-027
// @covers-us US-ASSOC-028
// @covers-us US-SUPER-013
// PR U2 — usabilidade do associado, da clínica e da plataforma (aba "Comercialização" do plano, lista
// fechada U2-01..U2-08). Cada teste cita o id. U2-03, U2-07 e U2-08 são de navegador:
// e2e/u2/usabilidade-u2.spec.ts (o U2-04 também tem o cronômetro lá).

use App\Facades\Menu;
use App\Services\Espaco\EspacoDaEmpresa;
use App\Services\Plataforma\PainelDaPlataforma;
use App\Services\ShellMenuBuilder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use App\Support\Busca\LimiteDeBusca;
use Modules\Associacoes\Services\AssociacoesAcesso;
use Modules\Clinica\Entities\Consulta;
use Modules\Clinica\Http\Controllers\DataController;
use Modules\Clinica\Tests\Support\ClinicaFixtures as F;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Tenant 98 é a associação (com a flag do espaço) e de onde sai o convite; a clínica nasce como
 * empresa NOVA pelo cadastro público, como em produção (ADR 0474). O 99 é o adversário (ADR 0358).
 * Tudo fictício: nomes "Fixture", celulares 48 9xxxx, CPF inventado.
 *
 * ⚠️ SKIP em SQLite: schema UltimatePOS + triggers (LC-13 — leia assertions). Lane: verticais-pest (MySQL).
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('clinica_consultas') || ! Schema::hasTable('subscriptions')) {
        $this->markTestSkipped('Exige MySQL com as migrations do C4 e do U2 (ADR 0358).');
    }
    $this->withoutVite();
    $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
    $this->t98 = $this->seededTenant();
    $this->b98 = (int) $this->t98->id;
    $this->t99 = $this->seededSupportClientTenant();
    $this->b99 = (int) $this->t99->id;
    F::ambiente();
    F::conselhoFalso();
    $this->portal = F::associadoNoPortal($this->b98, (int) DB::table('business')->where('id', $this->b98)->value('owner_id'), 'Maria Fixture U2 da Silva');
    $this->c = F::clinicaIndicada($this, $this->portal['token']);
    $this->rt = $this->c['user'];
    F::sair($this);
});

/** Props da tela Inertia, como o navegador pede. */
function u2Props($t, string $url): array
{
    $versao = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
    $r = $t->get($url, ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest', 'X-Inertia-Version' => (string) $versao]);
    $r->assertOk();

    return (array) $r->json('props');
}

/** Menu como os módulos montam (ERP + o que o DataController da clínica publica), antes do recorte do espaço. */
function u2MenuDaClinica(): void
{
    Menu::create('admin-sidebar-menu', function ($m) {
        $m->url('/home', 'Visão geral');
        $m->url('/sells', 'Vendas');
        $m->url('/products', 'Produtos');
    });
    app(DataController::class)->modifyAdminMenu();
}

/** Mensagens de erro da resposta (JSON 422 ou sessão de um redirect). */
function u2Mensagens($r): array
{
    $erros = $r->headers->get('Content-Type') === 'application/json' || str_contains((string) $r->headers->get('Content-Type'), 'json')
        ? (array) $r->json('errors')
        : (array) session('errors')?->getBag('default')->toArray();

    return array_merge(...array_values(array_map(fn ($l) => (array) $l, $erros)));
}

/** Contato fictício numa empresa (para provar que ele NÃO aparece fora dela). */
function u2Contato(int $biz, string $nome, string $celular): int
{
    return (int) DB::table('contacts')->insertGetId(['business_id' => $biz, 'type' => 'customer', 'name' => $nome,
        'mobile' => $celular, 'contact_status' => 'active', 'created_by' => 1, 'created_at' => now(), 'updated_at' => now()]);
}

/**
 * Sufixo único só com letras: a busca também compara o NOME, e os dígitos do uniqid() às vezes
 * traziam o trecho do celular que o teste espera NÃO achar.
 */
function u2SufixoSemDigito(): string
{
    return strtr(uniqid(), '0123456789', 'ghijklmnop');
}

/** Todo id devolvido é contato da empresa dada. */
function u2SoDaEmpresa(array $ids, int $biz): void
{
    foreach ($ids as $id) {
        expect((int) DB::table('contacts')->where('id', $id)->value('business_id'))->toBe($biz);
    }
}

function u2Assinatura(int $biz, array $detalhes): void
{
    $pacote = DB::table('packages')->insertGetId([
        'name' => 'Pacote U2 '.uniqid(), 'description' => 'fixture U2', 'location_count' => 0, 'user_count' => 0,
        'product_count' => 0, 'invoice_count' => 0, 'interval' => 'years', 'interval_count' => 1, 'trial_days' => 0,
        'price' => 0, 'custom_permissions' => json_encode($detalhes), 'created_by' => 1, 'is_active' => 1, 'is_private' => 1,
        'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('subscriptions')->insert([
        'business_id' => $biz, 'package_id' => $pacote, 'start_date' => now()->toDateString(),
        'end_date' => now()->addYear()->toDateString(), 'package_price' => 0, 'package_details' => json_encode($detalhes),
        'created_id' => 1, 'paid_via' => 'offline', 'status' => 'approved', 'created_at' => now(), 'updated_at' => now(),
    ]);
}

// ─── U2-01 · cada público vê só o seu menu, no máximo 6 itens; cada nível da clínica, o menu certo ───

dataset('u2_menu_por_nivel', [
    'Responsável técnico' => ['responsavel_tecnico', ['Hoje', 'Pacientes', 'Agenda', 'Equipe', 'Gestão']],
    'Gestor' => ['gestor', ['Hoje', 'Pacientes', 'Agenda', 'Gestão']],
    'Profissional' => ['profissional', ['Hoje', 'Pacientes', 'Agenda']],
    'Supervisionado' => ['supervisionado', ['Hoje', 'Pacientes']],
    'Recepção' => ['recepcao', ['Hoje', 'Pacientes', 'Agenda']],
    'Leitura' => ['leitura', ['Hoje', 'Pacientes']],
]);

it('U2-01 · UC-CLIHOJ-05 · cada nível da clínica vê o seu menu (até 6 itens), sem Vendas nem Produtos', function (string $nivel, array $esperado) {
    $biz = $this->c['biz'];
    $pessoa = $nivel === 'responsavel_tecnico' ? $this->rt : F::membro($biz, $nivel);
    F::como($this, $pessoa, $biz);
    u2MenuDaClinica();
    $menu = app(ShellMenuBuilder::class)->build(request()->setUserResolver(fn () => $pessoa));

    expect(array_column($menu, 'label'))->toBe($esperado)
        ->and(count($menu))->toBeLessThanOrEqual(6)
        ->and(array_column($menu, 'href'))->not->toContain('/sells')->not->toContain('/products')->not->toContain('/home')
        ->and($menu[0]['group'])->toBe('landing');
    foreach (array_slice($menu, 1) as $item) {
        expect($item['group'])->toBe('espaco_clinica');
    }
})->with('u2_menu_por_nivel');

it('U2-01 · UC-CLIHOJ-05 · o Hoje só oferece o recurso "em breve" que o nível abre: o Profissional não vê Financeiro nem NFS-e', function () {
    $biz = $this->c['biz'];
    F::como($this, F::membro($biz, 'profissional'), $biz);
    $pode = u2Props($this, '/clinica')['pode'];
    expect($pode['financeiro'])->toBeFalse()->and($pode['agenda'])->toBeTrue();
    $this->get('/clinica/financeiro')->assertForbidden();
    $this->get('/clinica/nfse')->assertForbidden();

    F::como($this, $this->rt, $biz);
    expect(u2Props($this, '/clinica')['pode']['financeiro'])->toBeTrue();

    // A tela filtra cada recurso pela permissão DELE (a mesma do PlanosController::RECURSOS) e, sem
    // nenhum recurso (Supervisionado, Leitura), nem o título do plano pago aparece.
    $fonte = (string) file_get_contents(base_path('Modules/Clinica/Resources/js/Pages/Clinica/Hoje.tsx'));
    expect($fonte)->toContain("financeiro: 'financeiro'")->toContain("nfse: 'financeiro'")->toContain("lembretes: 'agenda'")
        ->toContain('if (recursos.length === 0) return null;');
    expect(\Modules\Clinica\Http\Controllers\PlanosController::RECURSOS)
        ->toBe(['agenda' => 'clinica.agenda', 'lembretes' => 'clinica.agenda', 'financeiro' => 'clinica.financeiro', 'nfse' => 'clinica.financeiro']);
});

it('U2-01 · UC-CLIHOJ-02 · o "· indicado" (de onde a pessoa veio) não aparece para a Recepção; o Responsável técnico vê', function () {
    $biz = $this->c['biz'];
    F::como($this, $this->rt, $biz);
    $doRt = collect(u2Props($this, '/clinica')['pacientes'])->firstWhere('id', $this->c['contato']);
    expect($doRt['indicado'])->toBeTrue();

    F::como($this, F::membro($biz, 'recepcao'), $biz);
    $pacientes = u2Props($this, '/clinica')['pacientes'];
    expect(array_column($pacientes, 'id'))->toContain($this->c['contato'])
        ->and(array_filter(array_column($pacientes, 'indicado')))->toBe([]);
});

it('U2-01 · UC-CLIHOJ-06 · a clínica é um espaço: Vendas, Estoque e Fiscal voltam para o Hoje, também por URL', function () {
    $biz = $this->c['biz'];
    expect(app(EspacoDaEmpresa::class)->chave($biz))->toBe('clinica')
        ->and(app(EspacoDaEmpresa::class)->chave($this->b99))->toBeNull();
    F::como($this, $this->rt, $biz);
    foreach (['/sells', '/products', '/fiscal', '/home'] as $url) {
        expect((string) $this->get($url)->headers->get('Location'))->toEndWith('/clinica');
    }
    $this->getJson('/sells')->assertNotFound();
});

it('U2-01 · UC-INICIO-05 · todo espaço declara no máximo 6 itens de menu (associação e clínica)', function () {
    foreach ((array) config('espacos') as $chave => $espaco) {
        expect(count((array) $espaco['menu']))->toBeLessThanOrEqual(6, "espaço {$chave}");
    }
    expect(array_column((array) config('espacos.associacao.menu'), 'rotulo'))->toBe(['Início', 'Associados', 'Saúde', 'Direitos', 'Captação', 'Associação']);
});

it('U2-01 · UC-PLAHUB-01 · UC-SANEG-17 · a Visão geral do superadmin mostra a plataforma só em agregados; o endereço antigo leva a ela e quem não é superadmin leva 403', function () {
    $wagner = $this->usuarioComPermissoes([], $this->t98);
    config(['constants.administrator_usernames' => $wagner->username]);
    $this->actingAs($wagner);
    session(['user.business_id' => $this->b98]);

    // Os endereços antigos do hub levam à Visão geral e à lista única, com a busca junto.
    $this->get('/plataforma')->assertRedirect('/superadmin');
    $this->get('/plataforma/clientes?busca=abc')->assertRedirect('/superadmin/business?q=abc');

    // A ficha da clínica diz QUANTAS pessoas ela atende, nunca quem.
    $versao = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
    $pedir = fn (string $url, string $prop, string $tela = 'superadmin/Negocios/Index') => $this->get($url, [
        'X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest', 'X-Inertia-Version' => (string) $versao,
        'X-Inertia-Partial-Data' => $prop, 'X-Inertia-Partial-Component' => $tela,
    ])->assertOk()->json('props.'.$prop);
    $resumo = $pedir('/superadmin', 'plataforma', 'superadmin/Dashboard/Index');
    expect($resumo['empresas']['clinicas'])->toBeGreaterThanOrEqual(1)
        ->and(json_encode($resumo))->not->toContain('Maria Fixture U2');
    $ficha = $pedir('/superadmin/business?negocio='.$this->c['biz'], 'detalhe');
    expect($ficha['pessoas']['tipo'])->toBe('clinica')
        ->and($ficha['pessoas']['total'])->toBeInt()->toBeGreaterThanOrEqual(1)
        ->and(json_encode($ficha))->not->toContain('Maria Fixture U2');

    // A empresa operadora não é cliente: fica fora da lista e a ficha dela não oferece o suporte (ADR 0305).
    $achaA98 = fn () => array_column($pedir('/superadmin/business?q='.$this->b98, 'negocios')['linhas'], 'id');
    expect($achaA98())->toContain($this->b98);
    config(['constants.operator_business_id' => $this->b98]);
    expect($achaA98())->not->toContain($this->b98)
        ->and($pedir('/superadmin/business?negocio='.$this->b98, 'detalhe')['suporte'])->toBeFalse();

    F::como($this, $this->rt, $this->c['biz']);
    $this->get('/plataforma')->assertForbidden();
    $this->get('/plataforma/clientes')->assertForbidden();
});

it('U2-01 · UC-PLAHUB-01 · as abas Leis e mapa e Acessos e a tela Suporte abrem (200) para o superadmin, e o "Entrar com registro" de um cliente também', function () {
    $wagner = $this->usuarioComPermissoes([], $this->t98);
    // O superadmin mora na empresa operadora: é ela que o faz agente do Suporte (ADR 0309).
    config(['constants.administrator_usernames' => $wagner->username, 'constants.operator_business_id' => $this->b98]);
    $this->actingAs($wagner);
    session(['user.business_id' => $this->b98]);

    $this->get('/associacoes/leis')->assertOk();
    $this->get('/suporte/log')->assertOk();
    $this->get('/suporte/empresas')->assertOk();
    $this->get('/suporte/empresas/'.$this->c['biz'])->assertOk();
});

it('U2-01 · UC-PLAHUB-04 · cadastro feito na empresa operadora não entra em nenhum número do painel; o dos clientes entra', function () {
    $dono = (int) DB::table('business')->where('id', $this->b98)->value('owner_id');
    $contato = (int) DB::table('assoc_associadas')->where('business_id', $this->b98)->value('contact_id');
    // Um atendimento e uma consulta em cada empresa: a 98 (que vira a operadora) e a clínica (cliente).
    foreach ([[$this->b98, $contato, $dono], [$this->c['biz'], $this->c['contato'], $this->rt->id]] as [$biz, $paciente, $quem]) {
        DB::table('clinica_atendimentos')->insert(['business_id' => $biz, 'contact_id' => $paciente, 'user_id' => $quem,
            'profissao' => 'medicina', 'atendido_em' => now()->toDateString(), 'evolucao' => 'fixture', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('clinica_consultas')->insert(['business_id' => $biz, 'contact_id' => $paciente, 'inicio' => now(),
            'situacao' => 'marcada', 'marcada_por' => $quem, 'created_at' => now(), 'updated_at' => now()]);
    }
    DB::table('business')->where('id', $this->b98)->update(['created_at' => now()]);

    $numeros = function (int $operadora): array {
        config(['constants.operator_business_id' => $operadora]);
        $r = app(PainelDaPlataforma::class)->resumo();

        return ['empresas' => $r['empresas']['total'], 'associados' => $r['associados']['ativos']] + $r['clinicas']
            + ['novas' => end($r['semanas'])['empresas_novas']];
    };
    $todas = $numeros(0); // nenhuma empresa tem id 0: conta todas
    $semOperadora = $numeros($this->b98);

    // O que é da 98, contado direto nas tabelas.
    $da98 = [
        'empresas' => 1,
        'associados' => DB::table('assoc_associadas')->where('business_id', $this->b98)->where('situacao', 'ativa')->count(),
        'atendimentos_30d' => DB::table('clinica_atendimentos')->where('business_id', $this->b98)->where('atendido_em', '>=', now()->subDays(30)->toDateString())->count(),
        'consultas_30d' => DB::table('clinica_consultas')->where('business_id', $this->b98)->where('situacao', 'marcada')->where('inicio', '>=', now()->subDays(30))->count(),
        'convites_aceitos' => DB::table('np_convites_profissional')->where('business_id', $this->b98)->whereNotNull('usado_em')->count(),
        'novas' => 1,
    ];
    foreach ($da98 as $numero => $quantos) {
        expect($quantos)->toBeGreaterThan(0, "a fixture precisa de {$numero} na 98")
            ->and($semOperadora[$numero])->toBe($todas[$numero] - $quantos, $numero);
    }
    // O uso da clínica cliente continua contado.
    expect($semOperadora['atendimentos_30d'])->toBeGreaterThan(0)
        ->and($semOperadora['consultas_30d'])->toBeGreaterThan(0);
});

it('U2-01 · UC-PLAHUB-02 · o painel da plataforma só conta: nenhuma coluna de pessoa, contato ou dado clínico no código', function () {
    $fonte = (string) file_get_contents(base_path('app/Services/Plataforma/PainelDaPlataforma.php'));
    foreach (['mobile', 'tax_number', 'email', 'evolucao', 'nota_privada', 'contacts.name', "'first_name'", 'dob'] as $coluna) {
        expect($fonte)->not->toContain($coluna);
    }
});

// ─── U2-02 · busca global por nome, CPF ou telefone, só dentro do que o usuário pode ver ───

it('U2-02 · UC-BUSCA-01 · na clínica acha o paciente por nome, CPF ou telefone e leva à ficha', function () {
    $biz = $this->c['biz'];
    DB::table('contacts')->where('id', $this->c['contato'])->update(['tax_number' => '000.111.222-33', 'mobile' => '(48) 9 9123-4567']); // número fictício de teste # pii-allowlist
    F::como($this, $this->rt, $biz);

    foreach (['Maria Fixture U2', '00011122233', '000.111.222-33', '4567', '(48) 9 9123-4567', '48991234567'] as $q) { // CPF fictício de teste # pii-allowlist
        $r = $this->getJson('/busca/pessoas?q='.rawurlencode($q))->assertOk();
        expect($r->json('disponivel'))->toBeTrue()
            ->and(array_column((array) $r->json('resultados'), 'id'))->toContain($this->c['contato']); // busca "$q" (Pest: todo argumento de toContain é agulha — sem mensagem)
    }
    $um = $this->getJson('/busca/pessoas?q=Maria+Fixture+U2')->json('resultados.0');
    expect($um['href'])->toBe('/clinica/pacientes/'.$this->c['contato'])
        // Só o final do número, nunca o número inteiro.
        ->and($um['detalhe'])->toContain('4567')->not->toContain('99123')->not->toContain('000111');

    // Só compara: os 4 últimos do celular (exatamente 4), o celular completo ou o CPF completo. Tamanho
    // intermediário (5 a 9 dígitos), final de 5 ("X4567" = 34567) ou CPF pela metade não acham ninguém.
    foreach (['111.222', '000111222', '567', '22233', '34567', '91234567', '(48) 99123'] as $q) {
        $ids = array_column((array) $this->getJson('/busca/pessoas?q='.rawurlencode($q))->assertOk()->json('resultados'), 'id');
        expect($ids)->not->toContain($this->c['contato']); // busca "$q"
    }
});

it('U2-02 · UC-BUSCA-01 · busca por número tem limite por minuto (busca global e lista dividem o limite); por nome, não', function () {
    $biz = $this->c['biz'];
    F::como($this, $this->rt, $biz);
    RateLimiter::clear(LimiteDeBusca::chave($this->rt));
    $max = (int) config('busca.por_minuto_com_numero');
    expect($max)->toBeGreaterThan(0)->toBeLessThanOrEqual(30);
    for ($i = 0; $i < $max; $i++) {
        $this->getJson('/busca/pessoas?q='.(4100 + $i))->assertOk();
    }
    expect($this->getJson('/busca/pessoas?q=4999')->assertStatus(429)->json('message'))->toBe(LimiteDeBusca::MENSAGEM);
    $this->get('/clinica/pacientes?busca=4999')->assertStatus(429);
    // Nome não conta: segue achando.
    expect(array_column((array) $this->getJson('/busca/pessoas?q=Maria+Fixture+U2')->assertOk()->json('resultados'), 'id'))->toContain($this->c['contato']);
    RateLimiter::clear(LimiteDeBusca::chave($this->rt));
});

it('U2-02 · UC-BUSCA-02 · a recepção acha o paciente, mas vai para a agenda — nunca para a ficha clínica', function () {
    $biz = $this->c['biz'];
    $recepcao = F::membro($biz, 'recepcao');
    F::como($this, $recepcao, $biz);
    $um = $this->getJson('/busca/pessoas?q=Maria+Fixture+U2')->assertOk()->json('resultados.0');
    expect($um['href'])->toBe('/clinica/consultas?paciente='.$this->c['contato']);
    $this->get($um['href'])->assertOk();
    $this->get('/clinica/pacientes/'.$this->c['contato'])->assertForbidden();
});

it('U2-02 · UC-BUSCA-02 · sem o pacote da clínica a busca não acha paciente (o mesmo portão das telas, ClinicaLiberada)', function () {
    $biz = $this->c['biz'];
    F::como($this, $this->rt, $biz);
    expect(array_column((array) $this->getJson('/busca/pessoas?q=Maria+Fixture+U2')->json('resultados'), 'id'))->toContain($this->c['contato']);

    // Pacote da clínica desligado para esta empresa (idioma do AssociacoesAcessoContratoTest: Mockery
    // partial no container — na lane o Superadmin pode não estar instalado, e aí todo pacote "vale").
    $fake = Mockery::mock(\App\Utils\ModuleUtil::class)->makePartial();
    $fake->shouldReceive('hasThePermissionInSubscription')
        ->andReturnUsing(fn ($b, $perm) => ! ($perm === \Modules\Clinica\Services\CriarClinica::PACOTE && (int) $b === $biz));
    app()->instance(\App\Utils\ModuleUtil::class, $fake);
    $this->get('/clinica/pacientes')->assertForbidden();
    $r = $this->getJson('/busca/pessoas?q=Maria+Fixture+U2')->assertOk();
    expect($r->json('resultados'))->toBe([]);
});

it('U2-02 · UC-BUSCA-03 · a busca não atravessa empresa: pessoa da 98 ou da 99 não aparece na clínica, nem o inverso', function () {
    $biz = $this->c['biz'];
    // Nomes PRÓPRIOS para as pessoas de fora (a 98 tem a associada com o mesmo nome do paciente da
    // clínica — comparar por nome não provaria nada). A prova é pelo id e pela empresa de cada id.
    $de99 = u2Contato($this->b99, 'Fixture Isolamento Noventa e Nove', '48900001111');
    $de98 = u2Contato($this->b98, 'Fixture Isolamento Noventa e Oito', '48900001199');
    F::como($this, $this->rt, $biz);
    foreach (['Fixture Isolamento', 'Noventa', '48900001111', '1199', 'Maria Fixture U2'] as $q) {
        $ids = array_column((array) $this->getJson('/busca/pessoas?q='.rawurlencode($q))->assertOk()->json('resultados'), 'id');
        expect($ids)->not->toContain($de99)->not->toContain($de98); // busca "$q"
        u2SoDaEmpresa($ids, $biz);
    }
    // Controle: a mesma busca acha o paciente da própria clínica.
    expect(array_column((array) $this->getJson('/busca/pessoas?q=Maria+Fixture+U2')->json('resultados'), 'id'))->toContain($this->c['contato']);

    // Empresa fora de espaço (99, ERP): não há busca de pessoas.
    $u99 = $this->usuarioComPermissoes([], $this->t99);
    $this->actingAs($u99);
    session(['user.business_id' => $this->b99]);
    $r = $this->getJson('/busca/pessoas?q=Maria')->assertOk();
    expect($r->json('disponivel'))->toBeFalse()->and($r->json('resultados'))->toBe([]);
});

it('U2-02 · UC-BUSCA-02 · as listas de contatos do ERP (/contacts, /cliente…) ficam fora dos espaços: 404 na clínica e na associação, também por XHR', function () {
    $urls = ['/contacts/customers?q=Maria', '/contacts?type=customer', '/cliente', '/customer-group', '/get-contact-due/'.$this->c['contato']];
    $xhr = ['X-Requested-With' => 'XMLHttpRequest'];

    // Clínica: a Recepção (e qualquer nível) não chega ao celular inteiro nem ao endereço pelo ERP.
    $biz = $this->c['biz'];
    F::como($this, F::membro($biz, 'recepcao'), $biz);
    foreach ($urls as $url) {
        $this->getJson($url, $xhr)->assertNotFound();
    }
    // Seguimento r3: o "celular já cadastrado?" do ERP devolvia nomes por sufixo do número.
    $this->postJson('/check-mobile', ['mobile_number' => '4567'], $xhr)->assertNotFound();

    // Associação: o mesmo recorte.
    u2Assinatura($this->b98, [AssociacoesAcesso::PACOTE => '1', 'espaco_associacao' => '1']);
    $diretoria = $this->usuarioComPermissoes([AssociacoesAcesso::PERMISSAO], $this->t98);
    $this->actingAs($diretoria);
    session(['user.business_id' => $this->b98]);
    expect(app(EspacoDaEmpresa::class)->chave($this->b98))->toBe('associacao');
    foreach ($urls as $url) {
        $this->getJson($url, $xhr)->assertNotFound();
    }
    $this->postJson('/check-mobile', ['mobile_number' => '4567'], $xhr)->assertNotFound();

    // Controle: fora de espaço (ERP 99) a rota existe — o 404 é do espaço, não da rota.
    $u99 = $this->usuarioComPermissoes([], $this->t99);
    $this->actingAs($u99);
    session(['user.business_id' => $this->b99]);
    expect($this->getJson('/contacts/customers?q=Maria', $xhr)->status())->not->toBe(404);
});

it('U2-02 · UC-BUSCA-02 · /contacts/customers (todo o ERP) só para quem vê ou vende para cliente: representante só com associacoes.access leva 403; customer.view_own vê só os dele; customer.view acha todos', function () {
    $xhr = ['X-Requested-With' => 'XMLHttpRequest'];
    $alheio = u2Contato($this->b99, 'Fixture Erp Busca Alheio', '48900006666');
    $entrar = function ($u) {
        $this->actingAs($u);
        session(['user.business_id' => $this->b99, 'user.id' => $u->id]);
    };

    // Representante de associação (só associacoes.access) numa empresa fora de espaço: 403.
    $entrar($this->usuarioComPermissoes([AssociacoesAcesso::PERMISSAO], $this->t99));
    $this->getJson('/contacts/customers?q=Fixture+Erp+Busca', $xhr)->assertForbidden();

    // customer.view_own: só os que ele cadastrou.
    $dono = $this->usuarioComPermissoes(['customer.view_own'], $this->t99);
    $meu = (int) DB::table('contacts')->insertGetId(['business_id' => $this->b99, 'type' => 'customer', 'name' => 'Fixture Erp Busca Meu',
        'mobile' => '48900007777', 'contact_status' => 'active', 'created_by' => $dono->id, 'created_at' => now(), 'updated_at' => now()]);
    $entrar($dono);
    $ids = collect($this->getJson('/contacts/customers?q=Fixture+Erp+Busca', $xhr)->assertOk()->json())->pluck('id')->map(fn ($i) => (int) $i)->all();
    expect($ids)->toContain($meu)->not->toContain($alheio);

    // customer.view (o ERP de sempre): continua achando todos da empresa.
    $entrar($this->usuarioComPermissoes(['customer.view'], $this->t99));
    $ids = collect($this->getJson('/contacts/customers?q=Fixture+Erp+Busca', $xhr)->assertOk()->json())->pluck('id')->map(fn ($i) => (int) $i)->all();
    expect($ids)->toContain($meu)->toContain($alheio);
});

it('U2-02 · UC-BUSCA-02 · /check-mobile (todo o ERP): só quem cadastra contato; só o celular completo acha; nomes só para quem vê contatos', function () {
    $xhr = ['X-Requested-With' => 'XMLHttpRequest'];
    $celular = '489'.str_pad((string) random_int(0, 99999999), 8, '0', STR_PAD_LEFT); // número fictício de teste # pii-allowlist
    $nome = 'Fixture Erp Celular '.u2SufixoSemDigito();
    $id = u2Contato($this->b99, $nome, $celular);
    $entrar = function ($u) {
        $this->actingAs($u);
        session(['user.business_id' => $this->b99, 'user.id' => $u->id]);
        RateLimiter::clear(LimiteDeBusca::chave($u));
    };

    // Representante de associação (só associacoes.access) numa empresa fora de espaço: 403, sem nome.
    $entrar($this->usuarioComPermissoes([AssociacoesAcesso::PERMISSAO], $this->t99));
    $negado = $this->postJson('/check-mobile', ['mobile_number' => $celular], $xhr)->assertForbidden();
    expect((string) $negado->getContent())->not->toContain($nome);

    // Quem cadastra contato, sem ver contatos: sufixo curto (ou trecho) não acha; o número completo acha, sem nomes.
    $entrar($this->usuarioComPermissoes(['customer.create'], $this->t99));
    foreach ([substr($celular, -4), substr($celular, -7), substr($celular, 0, 6)] as $trecho) {
        $r = $this->postJson('/check-mobile', ['mobile_number' => $trecho], $xhr)->assertOk();
        expect($r->json('is_mobile_exists'))->toBeFalse()->and((string) $r->getContent())->not->toContain($nome);
    }
    $formatado = '('.substr($celular, 0, 2).') '.substr($celular, 2, 5).'-'.substr($celular, 7);
    foreach ([$celular, $formatado] as $numero) {
        $r = $this->postJson('/check-mobile', ['mobile_number' => $numero], $xhr)->assertOk();
        expect($r->json('is_mobile_exists'))->toBeTrue()->and((string) $r->json('msg'))->not->toContain($nome);
    }
    // O próprio contato (edição) não conta como repetido.
    expect($this->postJson('/check-mobile', ['mobile_number' => $celular, 'contact_id' => $id], $xhr)->assertOk()->json('is_mobile_exists'))->toBeFalse();

    // Quem cadastra e vê contatos (o ERP de sempre): o aviso diz para quem — também com o DDI 55.
    $entrar($this->usuarioComPermissoes(['customer.create', 'customer.view'], $this->t99));
    foreach ([$celular, '+55 '.$formatado] as $numero) {
        $r = $this->postJson('/check-mobile', ['mobile_number' => $numero], $xhr)->assertOk();
        expect($r->json('is_mobile_exists'))->toBeTrue()->and((string) $r->json('msg'))->toContain($nome);
    }
    // Contato gravado COM o DDI ainda é achado pelo número nacional (seguimento r1).
    $comDdi = u2Contato($this->b99, $nome.' DDI', '+55 '.substr($celular, 0, 2).' 8'.substr($celular, 3));
    $nacional = substr($celular, 0, 2).'8'.substr($celular, 3);
    expect((string) $this->postJson('/check-mobile', ['mobile_number' => $nacional], $xhr)->assertOk()->json('msg'))->toContain($nome.' DDI');
    DB::table('contacts')->where('id', $comDdi)->delete();

    // Seguimento r1: quem só vê os próprios (customer.view_own) também cadastra — 200, sem nomes (a tela não trava).
    $entrar($this->usuarioComPermissoes(['customer.view_own'], $this->t99));
    $r = $this->postJson('/check-mobile', ['mobile_number' => $celular], $xhr)->assertOk();
    expect($r->json('is_mobile_exists'))->toBeTrue()->and((string) $r->json('msg'))->not->toContain($nome);

    // Fornecedor: supplier.create acha sem nomes; com supplier.view, com nomes.
    $entrar($this->usuarioComPermissoes(['supplier.create'], $this->t99));
    $r = $this->postJson('/check-mobile', ['mobile_number' => $celular], $xhr)->assertOk();
    expect($r->json('is_mobile_exists'))->toBeTrue()->and((string) $r->json('msg'))->not->toContain($nome);
    $entrar($this->usuarioComPermissoes(['supplier.create', 'supplier.view'], $this->t99));
    expect((string) $this->postJson('/check-mobile', ['mobile_number' => $celular], $xhr)->assertOk()->json('msg'))->toContain($nome);

    // Limite por minuto: a 3ª conferência por número completo no minuto leva 429 (a tela segue o envio).
    config(['busca.por_minuto_com_numero' => 2]);
    $u = $this->usuarioComPermissoes(['customer.create'], $this->t99);
    $entrar($u);
    $this->postJson('/check-mobile', ['mobile_number' => $celular], $xhr)->assertOk();
    $this->postJson('/check-mobile', ['mobile_number' => $celular], $xhr)->assertOk();
    $this->postJson('/check-mobile', ['mobile_number' => $celular], $xhr)->assertStatus(429);
    RateLimiter::clear(LimiteDeBusca::chave($u));

    // A tela trata erro (403/429/rede) como aviso: reabilita o botão e segue o envio.
    foreach (['public/js/app.js', 'public/js/pos.js', 'public/js/purchase.js'] as $js) {
        $fonte = (string) file_get_contents(base_path($js));
        expect($fonte)->toContain("url: base_path + '/check-mobile',")
            ->toContain('error: function() {')
            ->toContain('$(form).find(\'button[type="submit"]\').removeAttr(\'disabled\');');
        expect((bool) preg_match('#error: function\(\) \{\s*\$\(form\)[^\n]*\n\s*submit\w+\(form\);#', $fonte))->toBeTrue();
    }
});

it('U2-02 · UC-BUSCA-01 · as buscas de contato da cobrança, do WhatsApp e do Financeiro só acham por 4 finais ou número inteiro e mascaram para quem não vê clientes', function () {
    // Tudo fictício (# pii-allowlist): celular 48 9…, CPF começando em 000, fixo 48 3…, código 111….
    $celular = '489'.str_pad((string) random_int(0, 99999999), 8, '0', STR_PAD_LEFT); // # pii-allowlist
    $cpf = '000'.str_pad((string) random_int(0, 99999999), 8, '0', STR_PAD_LEFT); // # pii-allowlist
    $fixo = '483'.str_pad((string) random_int(0, 9999999), 7, '0', STR_PAD_LEFT); // # pii-allowlist
    $codigo = '111'.str_pad((string) random_int(0, 99999999), 8, '0', STR_PAD_LEFT); // # pii-allowlist
    $email = 'fixture.u2.'.uniqid().'@exemplo.test';
    $nome = 'Fixture Busca Modulos '.u2SufixoSemDigito();
    $id = u2Contato($this->b99, $nome, $celular);
    DB::table('contacts')->where('id', $id)->update(['tax_number' => $cpf, 'landline' => $fixo, 'email' => $email, 'contact_id' => $codigo]);

    $chamar = function ($u, string $q, string $qual, bool $limpar = true): array {
        $this->actingAs($u);
        session(['user.business_id' => $this->b99, 'user.id' => $u->id]);
        if ($limpar) {
            RateLimiter::clear(LimiteDeBusca::chave($u));
        }
        $req = \Illuminate\Http\Request::create('/busca-fixture', 'GET', ['q' => $q]);
        $req->setUserResolver(fn () => $u);
        $resp = match ($qual) {
            'cobranca' => app(\Modules\RecurringBilling\Http\Controllers\RecurringBillingController::class)->searchContacts($req),
            'whatsapp' => app(\Modules\Whatsapp\Http\Controllers\Admin\InboxController::class)->searchContacts($req),
            'financeiro' => app(\Modules\Financeiro\Http\Controllers\UnificadoController::class)->buscarCliente($req),
        };

        return (array) $resp->getData(true)['contacts'];
    };
    $semVer = $this->usuarioComPermissoes(['recurringbilling.subscriptions.manage'], $this->t99);
    $comVer = $this->usuarioComPermissoes(['recurringbilling.subscriptions.manage', 'customer.view'], $this->t99);

    foreach (['cobranca', 'whatsapp', 'financeiro'] as $qual) {
        foreach ([substr($celular, -4), $celular, '+55 '.$celular] as $q) {
            $achou = collect($chamar($semVer, $q, $qual))->firstWhere('id', $id);
            expect($achou)->not->toBeNull() // $qual acha "$q"
                ->and((string) $achou['mobile'])->toBe('final '.substr($celular, -4))
                ->and($achou['name'])->toBe($nome); // achado pelo celular: o nome vem
        }
        foreach ([substr($celular, -7), substr($celular, 2, 5), substr($celular, -3)] as $q) {
            expect(array_column($chamar($semVer, $q, $qual), 'id'))->not->toContain($id); // $qual não acha trecho "$q"
        }
        // Quem vê os clientes recebe o número inteiro.
        expect((string) collect($chamar($comVer, $celular, $qual))->firstWhere('id', $id)['mobile'])->toBe($celular);
    }

    // Os outros campos, sem e com customer.view (documento: "final NN", 2 dígitos — menos identificável).
    $sem = fn (string $qual) => collect($chamar($semVer, $celular, $qual))->firstWhere('id', $id);
    $com = fn (string $qual) => collect($chamar($comVer, $celular, $qual))->firstWhere('id', $id);
    expect($sem('cobranca'))->toMatchArray(['tax_number' => 'final '.substr($cpf, -2), 'email' => null])
        ->and($com('cobranca'))->toMatchArray(['tax_number' => $cpf, 'email' => $email]);
    expect($sem('whatsapp'))->toMatchArray(['landline' => 'final '.substr($fixo, -4), 'email' => null])
        ->and($com('whatsapp'))->toMatchArray(['landline' => $fixo, 'email' => $email]);
    expect($sem('financeiro'))->toMatchArray(['doc' => 'final '.substr($codigo, -2)])
        ->and($com('financeiro'))->toMatchArray(['doc' => $codigo]);

    // Achado pelo DOCUMENTO ou pelo E-MAIL: sem customer.view, só confirma que existe (sem nome); com, o nome vem.
    $porDoc = ['cobranca' => [$cpf, $email], 'whatsapp' => [$cpf, $email], 'financeiro' => [$cpf, $codigo, $email]];
    foreach ($porDoc as $qual => $buscas) {
        foreach ($buscas as $q) {
            $achou = collect($chamar($semVer, $q, $qual))->firstWhere('id', $id);
            expect($achou)->not->toBeNull()->and($achou['name'])->toBeNull(); // $qual por "$q" sem customer.view
            expect(collect($chamar($comVer, $q, $qual))->firstWhere('id', $id)['name'])->toBe($nome);
        }
    }

    // Limite por minuto: 2 por minuto; a 3ª busca por número completo (ou por e-mail) leva 429 em cada rota.
    config(['busca.por_minuto_com_numero' => 2]);
    foreach (['cobranca', 'whatsapp', 'financeiro'] as $qual) {
        foreach ([$celular, $email] as $q) {
            RateLimiter::clear(LimiteDeBusca::chave($semVer));
            $chamar($semVer, $q, $qual, false);
            $chamar($semVer, $q, $qual, false);
            try {
                $chamar($semVer, $q, $qual, false);
                $this->fail("{$qual}: a 3ª busca por \"{$q}\" no minuto devia levar 429");
            } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
                expect($e->getStatusCode())->toBe(429)->and($e->getMessage())->toBe(LimiteDeBusca::MENSAGEM);
            }
        }
    }
    RateLimiter::clear(LimiteDeBusca::chave($semVer));
    RateLimiter::clear(LimiteDeBusca::chave($comVer));
});

it('U2-02 · UC-BUSCA-01 · as buscas de contato dos cadastros (associado) comparam como a busca global e mascaram o celular', function () {
    u2Assinatura($this->b98, [AssociacoesAcesso::PACOTE => '1', 'espaco_associacao' => '1']);
    $editor = $this->usuarioComPermissoes([AssociacoesAcesso::PERMISSAO, AssociacoesAcesso::PERMISSAO_EDITAR], $this->t98);
    $this->actingAs($editor);
    session(['user.business_id' => $this->b98]);
    RateLimiter::clear(LimiteDeBusca::chave($editor));
    $celular = '489'.str_pad((string) random_int(0, 99999999), 8, '0', STR_PAD_LEFT); // número fictício de teste # pii-allowlist
    $id = u2Contato($this->b98, 'Fixture Cadastro Celular '.u2SufixoSemDigito(), $celular);

    $busca = fn (string $q) => (array) $this->getJson('/associacoes/associadas/contatos?q='.rawurlencode($q))->assertOk()->json('contatos');
    foreach ([substr($celular, -4), $celular] as $q) {
        expect(array_column($busca($q), 'id'))->toContain($id); // busca "$q"
    }
    foreach ([substr($celular, -7), substr($celular, 2, 5), substr($celular, -3)] as $q) {
        expect(array_column($busca($q), 'id'))->not->toContain($id); // busca "$q"
    }
    $um = collect($busca($celular))->firstWhere('id', $id);
    expect((string) $um['telefone'])->not->toContain(substr($celular, 2, 7));

    // Limite por minuto: a 3ª busca por número completo no minuto leva 429, com a mensagem do LimiteDeBusca.
    RateLimiter::clear(LimiteDeBusca::chave($editor));
    config(['busca.por_minuto_com_numero' => 2]);
    $this->getJson('/associacoes/associadas/contatos?q='.$celular)->assertOk();
    $this->getJson('/associacoes/associadas/contatos?q='.$celular)->assertOk();
    expect($this->getJson('/associacoes/associadas/contatos?q='.$celular)->assertStatus(429)->json('message'))->toBe(LimiteDeBusca::MENSAGEM);
    RateLimiter::clear(LimiteDeBusca::chave($editor));
});

it('U2-02 · UC-BUSCA-04 · na associação acha o associado e leva à ficha única; quem não tem acesso não acha ninguém', function () {
    u2Assinatura($this->b98, [AssociacoesAcesso::PACOTE => '1', 'espaco_associacao' => '1']);
    $diretoria = $this->usuarioComPermissoes([AssociacoesAcesso::PERMISSAO], $this->t98);
    $this->actingAs($diretoria);
    session(['user.business_id' => $this->b98]);
    $um = $this->getJson('/busca/pessoas?q=Maria+Fixture+U2')->assertOk()->json('resultados.0');
    expect($um['href'])->toBe('/associacoes/associados/'.$this->portal['associada']->id)
        ->and($um['detalhe'])->toStartWith('Associado');

    $semAcesso = $this->usuarioComPermissoes([], $this->t98);
    $this->actingAs($semAcesso);
    session(['user.business_id' => $this->b98]);
    expect($semAcesso->can(AssociacoesAcesso::PERMISSAO))->toBeFalse()
        ->and($this->getJson('/busca/pessoas?q=Maria+Fixture+U2')->json('resultados'))->toBe([]);
});

// ─── U2-04 · recepção marca uma consulta (o cronômetro de 30 s é o E2E) ───

it('U2-04 · UC-CLICON-01 · a recepção marca consulta para um paciente novo (só nome e celular) e ela entra no dia', function () {
    $biz = $this->c['biz'];
    $prof = F::membro($biz, 'profissional', 'fisio');
    $recepcao = F::membro($biz, 'recepcao');
    F::como($this, $recepcao, $biz);
    $amanha = now()->addDay()->toDateString();

    $r = $this->postJson('/clinica/consultas', ['paciente_nome' => 'João Fixture Novo', 'paciente_celular' => '48900002222',
        'profissional_user_id' => $prof->id, 'dia' => $amanha, 'hora' => '14:30'])->assertCreated();
    expect(collect($r->json('consultas'))->firstWhere('hora', '14:30'))->toMatchArray(['paciente' => 'João Fixture Novo', 'situacao' => 'marcada']);
    // O paciente novo nasce NA clínica (não na associação nem em outra empresa).
    expect((int) DB::table('contacts')->where('name', 'João Fixture Novo')->value('business_id'))->toBe($biz);

    // Mesmo horário para a mesma pessoa: erro de gente, sem nome de campo.
    $choque = $this->postJson('/clinica/consultas', ['paciente_id' => $this->c['contato'], 'profissional_user_id' => $prof->id, 'dia' => $amanha, 'hora' => '15:00'])
        ->assertUnprocessable();
    expect(u2Mensagens($choque))->toContain('Escolha outro horário: esse já está ocupado para essa pessoa.');
});

it('U2-04 · UC-CLICON-02 · cancelar não pergunta: tem Desfazer, e a consulta volta', function () {
    $biz = $this->c['biz'];
    F::como($this, $this->rt, $biz);
    $id = $this->postJson('/clinica/consultas', ['paciente_id' => $this->c['contato'], 'dia' => now()->addDay()->toDateString(), 'hora' => '09:00'])
        ->assertCreated()->json('id');
    $this->postJson("/clinica/consultas/{$id}/cancelar")->assertOk();
    expect(Consulta::query()->find($id)->situacao)->toBe('cancelada');
    $this->postJson("/clinica/consultas/{$id}/desfazer")->assertOk();
    expect(Consulta::query()->find($id)->situacao)->toBe('marcada');
});

it('U2-04 · UC-CLICON-03 · a agenda não aceita quem atende nem paciente de outra empresa; supervisionado e leitura não marcam', function () {
    $biz = $this->c['biz'];
    F::como($this, $this->rt, $biz);
    $u99 = $this->usuarioComPermissoes([], $this->t99);
    $contato99 = DB::table('contacts')->insertGetId(['business_id' => $this->b99, 'type' => 'customer', 'name' => 'Fixture 99',
        'mobile' => '48900003333', 'contact_status' => 'active', 'created_by' => 1, 'created_at' => now(), 'updated_at' => now()]);
    $dia = now()->addDay()->toDateString();
    $this->postJson('/clinica/consultas', ['paciente_id' => $this->c['contato'], 'profissional_user_id' => $u99->id, 'dia' => $dia, 'hora' => '10:00'])->assertUnprocessable();
    $this->postJson('/clinica/consultas', ['paciente_id' => $contato99, 'dia' => $dia, 'hora' => '10:00'])->assertUnprocessable();
    $this->postJson("/clinica/consultas/{$this->c['contato']}/cancelar")->assertNotFound();

    foreach (['supervisionado', 'leitura'] as $nivel) {
        F::como($this, F::membro($biz, $nivel), $biz);
        $this->get('/clinica/consultas')->assertForbidden();
        $this->postJson('/clinica/consultas', ['paciente_id' => $this->c['contato'], 'dia' => $dia, 'hora' => '11:00'])->assertForbidden();
    }
});

// ─── U2-05 · profissional registra em até 3 telas, com rascunho salvo se fechar no meio ───

it('U2-05 · UC-CLIPAC-07 · o rascunho fica salvo sozinho, cifrado, volta ao abrir a ficha e só o autor lê', function () {
    $biz = $this->c['biz'];
    F::como($this, $this->rt, $biz);
    $this->putJson("/clinica/pacientes/{$this->c['contato']}/rascunho", ['evolucao' => 'RASCUNHO FIXTURE PELA METADE'])->assertOk();

    expect(DB::table('clinica_rascunhos')->where('business_id', $biz)->value('evolucao'))->not->toContain('RASCUNHO FIXTURE');
    expect(u2Props($this, "/clinica/pacientes/{$this->c['contato']}")['rascunho']['evolucao'])->toBe('RASCUNHO FIXTURE PELA METADE');
    // O Hoje lembra o que ficou pela metade (sem o texto).
    $hoje = u2Props($this, '/clinica');
    expect(array_column($hoje['rascunhos'], 'contact_id'))->toContain($this->c['contato'])
        ->and(json_encode($hoje))->not->toContain('RASCUNHO FIXTURE');

    // Outro profissional da mesma clínica não vê o rascunho de ninguém.
    $outro = F::membro($biz, 'profissional');
    F::como($this, $outro, $biz);
    expect(u2Props($this, "/clinica/pacientes/{$this->c['contato']}")['rascunho'])->toBeNull();
});

it('U2-05 · UC-CLIPAC-08 · registrar em até 3 telas (Hoje → paciente → registrar) apaga o rascunho', function () {
    $biz = $this->c['biz'];
    F::como($this, $this->rt, $biz);
    // Tela 1: o Hoje lista o paciente com link para a ficha.
    expect(array_column(u2Props($this, '/clinica')['pacientes'], 'id'))->toContain($this->c['contato']);
    // Tela 2: a ficha, com o formulário de registro na própria tela.
    expect(u2Props($this, "/clinica/pacientes/{$this->c['contato']}")['escrita']['pode'])->toBeTrue();
    $this->putJson("/clinica/pacientes/{$this->c['contato']}/rascunho", ['evolucao' => 'Quase pronto'])->assertOk();
    // Registrar não troca de tela (JSON) e some com o rascunho.
    $this->postJson("/clinica/pacientes/{$this->c['contato']}/atendimentos", ['evolucao' => 'Atendimento fixture U2'])->assertCreated();
    expect(DB::table('clinica_rascunhos')->where('business_id', $biz)->count())->toBe(0);
});

it('U2-05 · UC-CLIPAC-07 · quem não escreve no prontuário não guarda rascunho (recepção e leitura: 403)', function () {
    $biz = $this->c['biz'];
    foreach (['recepcao', 'leitura'] as $nivel) {
        F::como($this, F::membro($biz, $nivel), $biz);
        $this->putJson("/clinica/pacientes/{$this->c['contato']}/rascunho", ['evolucao' => 'x'])->assertForbidden();
    }
});

it('U2-05 · UC-CLIPAC-07 · quem está bloqueado para escrever (sem profissão ou com o conselho não conferido) também não grava rascunho', function () {
    $biz = $this->c['biz'];
    $semProfissao = F::membro($biz, 'profissional', null);
    $naoConferido = F::membro($biz, 'profissional', 'fisio');
    $GLOBALS['clinica_nao_conferidos'] = [(int) $naoConferido->id];
    try {
        foreach ([$semProfissao, $naoConferido] as $pessoa) {
            F::como($this, $pessoa, $biz);
            expect($this->putJson("/clinica/pacientes/{$this->c['contato']}/rascunho", ['evolucao' => 'RASCUNHO BLOQUEADO U2'])
                ->assertForbidden()->json('erro'))->toBeString()->not->toBe('');
            expect(DB::table('clinica_rascunhos')->where('business_id', $biz)->where('user_id', $pessoa->id)->exists())->toBeFalse();
        }
        // Controle: o mesmo profissional, com o conselho conferido, grava.
        $GLOBALS['clinica_nao_conferidos'] = [];
        $this->putJson("/clinica/pacientes/{$this->c['contato']}/rascunho", ['evolucao' => 'RASCUNHO LIBERADO U2'])->assertOk();
    } finally {
        unset($GLOBALS['clinica_nao_conferidos']);
    }
});

// ─── U2-06 · nenhuma mensagem de erro com nome técnico de campo; toda tela vazia com próximo passo ───

it('U2-06 · UC-CLICON-04 · as mensagens de erro dos três públicos falam a língua de gente, sem nome de campo', function () {
    $biz = $this->c['biz'];
    $mensagens = [];

    F::como($this, $this->rt, $biz);
    $mensagens[] = u2Mensagens($this->postJson('/clinica/consultas', ['dia' => 'ontem', 'hora' => '25h', 'duracao_min' => 9999])->assertUnprocessable());
    $mensagens[] = u2Mensagens($this->postJson("/clinica/pacientes/{$this->c['contato']}/atendimentos", ['atendido_em' => '2999-01-01'])->assertUnprocessable());
    $mensagens[] = u2Mensagens($this->postJson('/clinica/equipe', ['nivel' => 'supervisionado', 'uf_conselho' => 'SCX', 'email' => 'x'])->assertUnprocessable());
    // Usuário repetido: a mensagem começa pelo que fazer.
    $repetido = u2Mensagens($this->postJson('/clinica/equipe', ['nome' => 'Fixture Repetido', 'usuario' => $this->rt->username])->assertUnprocessable());
    expect($repetido)->toContain('Escolha outro usuário: este já existe.');
    $mensagens[] = $repetido;
    $mensagens[] = u2Mensagens($this->postJson('/clinica/interesse', [])->assertUnprocessable());
    $mensagens[] = u2Mensagens($this->putJson("/clinica/pacientes/{$this->c['contato']}/rascunho", ['evolucao' => str_repeat('a', 20001)])->assertUnprocessable());

    F::sair($this);
    $mensagens[] = u2Mensagens($this->postJson('/cadastro/profissional', ['uf' => 'S1', 'uf_conselho' => 'X', 'usuario' => 'a b'])->assertUnprocessable());
    // Portal do associado: entra pelo link do app com o PIN do app (ADR 0488), como o associado faz.
    $this->postJson('/paciente/'.$this->portal['token'].'/pin', ['pin' => $this->portal['pin']])->assertOk();
    $mensagens[] = u2Mensagens($this->postJson("/associacoes/m/{$this->portal['token']}/profissionais/convites", ['canal' => 'pombo'])->assertUnprocessable());

    $todas = array_merge(...$mensagens);
    expect(count($todas))->toBeGreaterThan(15);
    // O nome técnico de cada campo (com sublinhado, ou como o Laravel o "humaniza": `uf conselho`).
    $tecnicos = ['_', 'uf conselho', 'supervisor user id', 'paciente id', 'paciente nome', 'duracao min', 'atendido em', 'evolucao', 'profissional user id', 'validation.', 'the ', 'field'];
    foreach ($todas as $m) {
        foreach ($tecnicos as $t) {
            expect(mb_strtolower($m))->not->toContain($t);
        }
        expect($m)->toMatch('/^[A-ZÁÉÍÓÚÂÊÔÃÕÇ"]/u', "mensagem sem maiúscula: \"{$m}\"")->toMatch('/[.!]$/u', "mensagem sem ponto final: \"{$m}\"");
    }
});

it('U2-06 · UC-CLIHOJ-07 · UC-CLILIS-01 · toda tela nova da clínica e do app do associado tem estado vazio com próximo passo', function () {
    $telas = [
        'Modules/Clinica/Resources/js/Pages/Clinica/Hoje.tsx' => ['pacientes-vazio', 'Marcar a primeira consulta'],
        'Modules/Clinica/Resources/js/Pages/Clinica/Pacientes.tsx' => ['pacientes-vazio', 'Limpar a busca', 'Marcar a primeira consulta'],
        'Modules/Clinica/Resources/js/Pages/Clinica/Consultas.tsx' => ['agenda-vazia', 'Marcar consulta'],
        'Modules/Associacoes/Resources/js/Pages/Associacoes/Public/Membro.tsx' => ['assoc-membro-laudo-vazio', 'assoc-membro-documentos-vazio', 'assoc-membro-direitos-vazio', 'assoc-membro-carteirinha-vazia'],
        'resources/js/Components/shared/BuscaPessoas.tsx' => ['Ninguém encontrado', 'Digite pelo menos 2 letras'],
    ];
    foreach ($telas as $arquivo => $marcas) {
        $fonte = (string) file_get_contents(base_path($arquivo));
        foreach ($marcas as $marca) {
            expect($fonte)->toContain($marca);
        }
    }
    // E as listas vazias de verdade vêm do servidor vazias, não com erro.
    F::como($this, $this->rt, $this->c['biz']);
    expect(u2Props($this, '/clinica/pacientes?busca=ninguem-com-esse-nome-u2')['pacientes'])->toBe([])
        ->and(u2Props($this, '/clinica/consultas?dia=2030-01-01')['consultas'])->toBe([]);

    // UC-CLILIS-01 "só desta clínica": a lista SEM busca não traz contato de outra empresa.
    $de99 = u2Contato($this->b99, 'Fixture Lista Noventa e Nove', '48900004444');
    $de98 = u2Contato($this->b98, 'Fixture Lista Noventa e Oito', '48900005555');
    $lista = u2Props($this, '/clinica/pacientes')['pacientes'];
    $ids = array_column($lista, 'id');
    expect($ids)->toContain($this->c['contato'])->not->toContain($de99)->not->toContain($de98);
    u2SoDaEmpresa($ids, $this->c['biz']);
    // E só o que a tela mostra: o final do CPF não vai nas props da lista.
    expect(array_key_exists('cpf_final', $lista[0]))->toBeFalse();
});

// Navegação SAÚDE: fora de uma clínica (ex.: a plataforma com o pacote ligado), os itens da Clinica
// caíam no grupo SAÚDE e duplicavam "Pacientes" ao lado do Pacientes do Fisio.
it('U2-01 · fora de uma clínica (pacote ligado, sem a ficha), a Clinica não publica Hoje nem Pacientes no menu', function () {
    $biz = $this->c['biz'];
    F::como($this, $this->rt, $biz);
    app()->instance(\Modules\Clinica\Services\ClinicaAcesso::class, new class {
        public function ehClinica(int $businessId): bool
        {
            return false;
        }
    });
    Menu::create('admin-sidebar-menu', fn ($m) => $m);
    app(DataController::class)->modifyAdminMenu();

    $hrefs = array_column((new \App\Services\LegacyMenuAdapter())->build(), 'href');
    expect(array_values(array_filter($hrefs, fn ($h) => str_contains((string) $h, '/clinica'))))->toBe([]);
});

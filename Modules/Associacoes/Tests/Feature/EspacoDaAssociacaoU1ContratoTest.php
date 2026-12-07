<?php

declare(strict_types=1);
// @covers-us US-ASSOC-028
// PR U1 — experiência da associação (ADR 0475). Cada teste cita o id da lista fechada U1-01..U1-10
// (aba "Comercialização" do plano). U1-05, U1-08, U1-09 e U1-10 são de navegador:
// e2e/associacao/espaco-associacao.spec.ts.

use App\Services\Espaco\EspacoDaEmpresa;
use App\Services\ShellMenuBuilder;
use App\Facades\Menu;
use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;
use Modules\Associacoes\Entities\Associacao;
use Modules\Associacoes\Entities\Associada;
use Modules\Associacoes\Services\AssociacoesAcesso;
use Modules\Associacoes\Services\Consentimentos;
use Modules\Associacoes\Services\ImportarAssociados;
use Modules\Associacoes\Services\PedidoDeCarteirinha;
use Modules\Associacoes\Services\LinkDoAppDaAssociada;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Espaço da associação (U1-01), Início (U1-02), primeiro uso (U1-03), importar (U1-04), ficha única
 * (U1-06) e telas vazias com próximo passo (U1-07). Tenant 98 é a associação (pacote com a flag
 * `espaco_associacao`); o 99 tem o pacote Associações sem a flag e segue com o sistema inteiro.
 * Celulares e nomes são fictícios e gerados por chamada (nenhum dado real).
 *
 * ⚠️ SKIP em SQLite: schema UltimatePOS + trigger do consentimento (LC-13 — leia assertions).
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('assoc_consentimentos') || ! Schema::hasTable('subscriptions')) {
        $this->markTestSkipped('Exige MySQL com as migrations do Modules/Associacoes e do Superadmin (ADR 0358).');
    }
    $this->t98 = $this->seededTenant();
    $this->t99 = $this->seededSupportClientTenant();
    $this->b98 = (int) $this->t98->id;
    $this->b99 = (int) $this->t99->id;

    $fake = Mockery::mock(ModuleUtil::class)->makePartial();
    $fake->shouldReceive('hasThePermissionInSubscription')
        ->andReturnUsing(fn ($biz, $perm) => $perm === AssociacoesAcesso::PACOTE && in_array((int) $biz, [$this->b98, $this->b99], true));
    app()->instance(ModuleUtil::class, $fake);

    // A configuração que põe a 98 no espaço: a flag no pacote da assinatura ativa.
    u1Assinatura($this->b98, [AssociacoesAcesso::PACOTE => '1', 'espaco_associacao' => '1']);
    u1Assinatura($this->b99, [AssociacoesAcesso::PACOTE => '1']);

    $this->diretoria = $this->usuarioComPermissoes([AssociacoesAcesso::PERMISSAO, AssociacoesAcesso::PERMISSAO_EDITAR], $this->t98);
    $this->u99 = $this->usuarioComPermissoes([AssociacoesAcesso::PERMISSAO, AssociacoesAcesso::PERMISSAO_EDITAR], $this->t99);
    // SUPERADMIN: fixture — a ficha da própria associação dentro da empresa dela.
    $this->ficha = Associacao::withoutGlobalScopes()->create(['business_id' => $this->b98, 'nome' => 'Associação Fictícia U1 '.uniqid(), 'cidade' => 'Cidade Fictícia']);
});

/** Pacote + assinatura ativa com os `package_details` dados (o que o Superadmin grava). */
function u1Assinatura(int $biz, array $detalhes): void
{
    $pacote = DB::table('packages')->insertGetId([
        'name' => 'Pacote U1 '.uniqid(), 'description' => 'fixture U1', 'location_count' => 0, 'user_count' => 0,
        'product_count' => 0, 'invoice_count' => 0, 'interval' => 'years', 'interval_count' => 1, 'trial_days' => 0,
        'price' => 0, 'custom_permissions' => json_encode($detalhes), 'created_by' => 1, 'is_active' => 1, 'is_private' => 1,
        'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('subscriptions')->insert([
        // Começa hoje: com o id maior, é a assinatura ativa que vale (active_subscription ordena por início e id).
        'business_id' => $biz, 'package_id' => $pacote, 'start_date' => now()->toDateString(),
        'end_date' => now()->addYear()->toDateString(), 'package_price' => 0, 'package_details' => json_encode($detalhes),
        'created_id' => 1, 'paid_via' => 'offline', 'status' => 'approved', 'created_at' => now(), 'updated_at' => now(),
    ]);
}

function u1Como($t, $user): void
{
    $t->actingAs($user);
    session(['user.business_id' => (int) $user->business_id]);
}

function u1Celular(): string
{
    return '4890'.str_pad((string) random_int(0, 9999999), 7, '0', STR_PAD_LEFT);
}

function u1Associado(int $biz, int $associacaoId, string $situacao = 'ativa', ?int $contato = null): Associada
{
    $contato ??= (int) DB::table('contacts')->insertGetId([
        'business_id' => $biz, 'type' => 'customer', 'name' => 'Pessoa Fictícia '.uniqid(), 'mobile' => u1Celular(),
        'contact_status' => 'active', 'created_by' => 1, 'created_at' => now(), 'updated_at' => now(),
    ]);

    // SUPERADMIN: fixture direto no banco, sem passar pela rota.
    return Associada::withoutGlobalScopes()->create([
        'business_id' => $biz, 'associacao_id' => $associacaoId, 'contact_id' => $contato,
        'entrou_em' => now()->subMonth()->toDateString(), 'situacao' => $situacao,
    ]);
}

/** Props deferidas, como o cliente Inertia pede (partial reload). */
function u1Deferidas($t, string $url, string $componente, string $props): array
{
    $versao = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
    $r = $t->withHeaders([
        'X-Inertia' => 'true', 'X-Inertia-Version' => (string) $versao, 'X-Requested-With' => 'XMLHttpRequest',
        'X-Inertia-Partial-Component' => $componente, 'X-Inertia-Partial-Data' => $props,
    ])->get($url);
    $r->assertOk();

    return (array) $r->json('props');
}

/** Menu legado como os módulos montam, antes do recorte do espaço. */
function u1MenuDoErp(): void
{
    Menu::create('admin-sidebar-menu', function ($m) {
        $m->url('/home', 'Visão geral');
        $m->url('/sells', 'Vendas');
        $m->url('/products', 'Produtos');
        $m->url('/nfe', 'Notas fiscais');
        $m->url('/producao', 'Produção');
        $m->url('/associacoes', 'Associação', ['ghosts' => [['key' => 'painel', 'label' => 'Painel', 'href' => '/associacoes']]]);
        $m->url('/captacao/projetos', 'Captação');
    });
}

it('U1-01 · UC-INICIO-05 · empresa de associação vê só o menu do espaço: sem Vendas, Fiscal, Estoque nem Produção', function () {
    u1Como($this, $this->diretoria);
    u1MenuDoErp();
    $menu = app(ShellMenuBuilder::class)->build(request()->setUserResolver(fn () => $this->diretoria));

    $visiveis = array_values(array_filter($menu, fn ($i) => ($i['group'] ?? '') !== 'oculto'));
    // PR U2 (padrão de navegação, até 6 itens): Documentos e Financeiro moram em "Associação" (as abas).
    expect(array_column($visiveis, 'label'))->toBe(['Início', 'Associados', 'Captação', 'Associação'])
        ->and(array_column($visiveis, 'href'))->not->toContain('/sells')->not->toContain('/products')->not->toContain('/nfe')->not->toContain('/producao')->not->toContain('/home');
    // Início vai para o topo (landing); o resto, no grupo do espaço.
    expect($visiveis[0]['group'])->toBe('landing')->and($visiveis[1]['group'])->toBe('espaco');
    // As abas das telas da associação continuam no shell, escondidas do sidebar.
    $oculto = array_values(array_filter($menu, fn ($i) => ($i['group'] ?? '') === 'oculto'));
    expect($oculto)->toHaveCount(1)->and($oculto[0]['label'])->toBe('Associação');
});

it('U1-01 · UC-INICIO-05 · empresa sem a flag do espaço segue com o menu inteiro (controle negativo)', function () {
    u1Como($this, $this->u99);
    u1MenuDoErp();
    $menu = app(ShellMenuBuilder::class)->build(request()->setUserResolver(fn () => $this->u99));

    expect(array_column($menu, 'href'))->toContain('/sells')->toContain('/products');
    expect(app(EspacoDaEmpresa::class)->chave($this->b99))->toBeNull()
        ->and(app(EspacoDaEmpresa::class)->chave($this->b98))->toBe('associacao');
});

it('U1-01 · UC-INICIO-06 · nem pelo endereço: Vendas, Fiscal, Estoque e Produção voltam para o Início da associação', function () {
    u1Como($this, $this->diretoria);
    foreach (['/sells', '/pos/create', '/products', '/purchases', '/stock-adjustments', '/fiscal', '/nfe-brasil/tributacao', '/producao/apontamento', '/reports/profit-loss'] as $url) {
        $r = $this->get($url);
        expect($r->status())->toBe(302, "{$url} deveria voltar ao início")
            ->and((string) $r->headers->get('Location'))->toEndWith('/associacoes/inicio');
    }
    // A tela inicial do ERP (/home, visão geral de vendas) leva direto ao Início.
    expect((string) $this->get('/home')->headers->get('Location'))->toEndWith('/associacoes/inicio');
    // Pedido JSON (DataTables, autocomplete) não recebe tela: 404.
    $this->getJson('/sells')->assertNotFound();

    // Controle negativo: a 99 (sem a flag) não é desviada.
    u1Como($this, $this->u99);
    expect((string) $this->get('/sells')->headers->get('Location'))->not->toContain('/associacoes/inicio');
});

it('U1-02 · UC-INICIO-01 · Início abre com os 5 blocos e cada número leva à lista já filtrada', function () {
    u1Como($this, $this->diretoria);
    $comAceite = u1Associado($this->b98, (int) $this->ficha->id);
    $semAceite = u1Associado($this->b98, (int) $this->ficha->id);
    u1Associado($this->b98, (int) $this->ficha->id, 'desligada');
    app(Consentimentos::class)->conceder($comAceite, Consentimentos::ASSOCIADA, 'cadastro');
    app(PedidoDeCarteirinha::class)->registrar($this->b98, (int) $comAceite->id, 2, null);

    $this->get('/associacoes/inicio')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->component('Associacoes/Inicio'));
    $b = u1Deferidas($this, '/associacoes/inicio', 'Associacoes/Inicio', 'blocos')['blocos'];

    expect(array_keys($b))->toBe(['associados', 'laudos', 'prazos', 'pendencias', 'encontros'])
        ->and($b['associados']['ativos'])->toBe(2)
        ->and($b['associados']['aceite_pendente'])->toBe(1)
        ->and($b['associados']['href'])->toBe('/associacoes/associadas?situacao=ativa')
        ->and($b['laudos']['em_andamento'])->toBe(1)
        ->and(collect($b['laudos']['etapas'])->firstWhere('n', 2)['total'])->toBe(1)
        ->and(collect($b['laudos']['etapas'])->firstWhere('n', 2)['href'])->toBe('/associacoes/associadas?carteirinha=2')
        ->and(collect($b['pendencias']['itens'])->firstWhere('chave', 'aceite')['href'])->toBe('/associacoes/associadas?aceite=pendente')
        ->and($b['encontros']['href'])->toBe('/associacoes/assembleias');

    // O número leva à lista filtrada: etapa 2 → só quem está nela; aceite pendente → só quem falta.
    $etapa2 = u1Deferidas($this, '/associacoes/associadas?carteirinha=2', 'Associacoes/Associadas', 'associadas')['associadas'];
    expect(array_column($etapa2, 'id'))->toBe([(int) $comAceite->id]);
    $pendentes = u1Deferidas($this, '/associacoes/associadas?aceite=pendente', 'Associacoes/Associadas', 'associadas')['associadas'];
    expect(array_column($pendentes, 'id'))->toBe([(int) $semAceite->id]);
    $ativos = u1Deferidas($this, '/associacoes/associadas?situacao=ativa', 'Associacoes/Associadas', 'associadas')['associadas'];
    expect($ativos)->toHaveCount(2);
});

it('U1-02 · UC-INICIO-04 · Início só conta a própria empresa (98 não vê a 99)', function () {
    // SUPERADMIN: fixture na 99 para o controle de isolamento.
    $ficha99 = Associacao::withoutGlobalScopes()->create(['business_id' => $this->b99, 'nome' => 'Outra Fictícia '.uniqid(), 'cidade' => 'X']);
    u1Associado($this->b99, (int) $ficha99->id);
    u1Como($this, $this->diretoria);
    $b = u1Deferidas($this, '/associacoes/inicio', 'Associacoes/Inicio', 'blocos')['blocos'];
    expect($b['associados']['total'])->toBe(0);
});

it('U1-03 · UC-INICIO-02 · primeiro uso: os 4 passos marcam sozinhos ao serem cumpridos', function () {
    u1Como($this, $this->diretoria);
    $passos = fn () => collect(u1Deferidas($this, '/associacoes/inicio', 'Associacoes/Inicio', 'passos')['passos'])->pluck('feito', 'chave')->all();

    $inicio = $passos();
    expect(array_keys($inicio))->toBe(['diretoria', 'associados', 'profissionais', 'portal'])
        ->and($inicio['diretoria'])->toBeFalse()
        ->and($inicio['associados'])->toBeFalse()
        ->and($inicio['portal'])->toBeFalse();

    // 1 · diretoria e estatuto
    $this->ficha->forceFill(['diretoria' => [['cargo' => 'Presidente', 'nome' => 'Pessoa Fictícia']]])->save();
    expect($passos()['diretoria'])->toBeFalse(); // falta o estatuto
    DB::table('assoc_documentos')->insert([
        'business_id' => $this->b98, 'associacao_id' => $this->ficha->id, 'tipo' => 'estatuto',
        'enviado_em' => now(), 'created_at' => now(), 'updated_at' => now(),
    ]);
    expect($passos()['diretoria'])->toBeTrue();

    // 2 · associados
    $a = u1Associado($this->b98, (int) $this->ficha->id);
    expect($passos()['associados'])->toBeTrue();

    // 3 · profissional convidado (alguém além do dono e de quem está usando)
    $this->usuarioComPermissoes([], $this->t98);
    expect($passos()['profissionais'])->toBeTrue();

    // 4 · link do portal enviado (o link do app do paciente, o único desde 2026-12-05 · ADR 0488)
    app(LinkDoAppDaAssociada::class)->emitir($a);
    expect($passos())->toBe(['diretoria' => true, 'associados' => true, 'profissionais' => true, 'portal' => true]);
});

it('U1-04 · UC-IMPORT-01 · importa 200 associados de planilha em menos de 1 minuto, com os duplicados apontados antes de gravar', function () {
    u1Como($this, $this->diretoria);
    $existenteContato = (int) DB::table('contacts')->insertGetId([
        'business_id' => $this->b98, 'type' => 'customer', 'name' => 'Contato Fictício Já Existe', 'mobile' => '(48) 90000-0001',
        'contact_status' => 'active', 'created_by' => 1, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $jaAssociado = u1Associado($this->b98, (int) $this->ficha->id, 'ativa', (int) DB::table('contacts')->insertGetId([
        'business_id' => $this->b98, 'type' => 'customer', 'name' => 'Já Associado Fictício', 'mobile' => '48900000002',
        'contact_status' => 'active', 'created_by' => 1, 'created_at' => now(), 'updated_at' => now(),
    ]));

    $linhas = ["Nome;Celular (WhatsApp);Cidade;Data de entrada"];
    for ($i = 0; $i < 196; $i++) {
        $linhas[] = sprintf('Pessoa Fictícia %03d;(48) 9%04d-%04d;Cidade Fictícia;01/03/2025', $i, 1000 + $i, 5000 + $i);
    }
    $linhas[] = 'Contato Que Já Existe;+55 48 90000-0001;;';         // contato existente → entra sem duplicar
    $linhas[] = 'Já Associado;48 90000-0002;;';                       // já é associado → fica de fora
    $linhas[] = 'Repetida da Linha 1;(48) 91000-5000;;';              // mesmo celular da linha 1 → repetido
    $linhas[] = 'Sem Celular;;;';                                     // inválido
    $csv = UploadedFile::fake()->createWithContent('associados.csv', implode("\n", $linhas));

    $antes = Associada::query()->where('business_id', $this->b98)->count();
    $inicio = microtime(true);

    $r = $this->post('/associacoes/associados/importar/previa', ['origem' => 'planilha', 'arquivo' => $csv], ['Accept' => 'application/json'])->assertOk();
    $previa = $r->json('previa');
    expect(count($previa['linhas']))->toBe(200)
        ->and($previa['resumo']['novo'])->toBe(196)
        ->and($previa['resumo']['contato_existente'])->toBe(1)
        ->and($previa['resumo']['ja_associado'])->toBe(1)
        ->and($previa['resumo']['repetido'])->toBe(1)
        ->and($previa['resumo']['invalido'])->toBe(1)
        ->and($previa['resumo']['entram'])->toBe(197);
    // Apontados ANTES de gravar: a prévia não grava nada.
    expect(Associada::query()->where('business_id', $this->b98)->count())->toBe($antes);

    $this->post('/associacoes/associados/importar', ['linhas' => $previa['linhas']])
        ->assertSessionHasNoErrors()->assertRedirect('/associacoes/associadas?aceite=pendente');
    $segundos = microtime(true) - $inicio;

    expect($segundos)->toBeLessThan(60.0);
    expect(Associada::query()->where('business_id', $this->b98)->count())->toBe($antes + 197);
    // O contato que já existia virou associado sem duplicar.
    expect(DB::table('contacts')->where('business_id', $this->b98)->where('name', 'Contato Que Já Existe')->exists())->toBeFalse()
        ->and(Associada::query()->where('contact_id', $existenteContato)->exists())->toBeTrue();
    // Aceite pendente: ninguém importado tem o aceite de fazer parte.
    $importados = Associada::query()->where('business_id', $this->b98)->where('id', '!=', $jaAssociado->id)->pluck('id')->map(fn ($v) => (int) $v)->all();
    expect(app(Consentimentos::class)->comVigente($this->b98, $importados, Consentimentos::ASSOCIADA))->toBe([]);
});

it('U1-04 · UC-IMPORT-02 · lista colada do WhatsApp vira linhas de nome e celular; modelo .xlsx e .csv baixam', function () {
    $linhas = app(ImportarAssociados::class)->lerTexto(implode("\n", [
        'Maria Fictícia - +55 48 90000-1111',
        "\u{200E}+55 48 90000-2222\u{200E} ~João Fictício",
        'Ana Fictícia: (48) 90000-3333',
        '',
    ]));
    expect(array_column($linhas, 'nome'))->toBe(['Maria Fictícia', 'João Fictício', 'Ana Fictícia'])
        ->and(array_map(fn ($l) => ImportarAssociados::celular($l['celular']), $linhas))->toBe(['48900001111', '48900002222', '48900003333']);

    u1Como($this, $this->diretoria);
    $this->get('/associacoes/associados/importar')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->component('Associacoes/Importar')->where('pode_editar', true));
    $this->get('/associacoes/associados/importar/modelo.csv')->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');
    $this->get('/associacoes/associados/importar/modelo.xlsx')->assertOk();

    // Sem `associacoes.editar` não confere nem grava.
    $leitor = $this->usuarioComPermissoes([AssociacoesAcesso::PERMISSAO], $this->t98);
    u1Como($this, $leitor);
    $this->postJson('/associacoes/associados/importar/previa', ['origem' => 'whatsapp', 'texto' => 'X - 48900001111'])->assertForbidden();
    $this->post('/associacoes/associados/importar', ['linhas' => [['nome' => 'X', 'celular' => '48900001111']]])->assertForbidden();
});

it('U1-06 · UC-PAC-05 · a ficha única mostra as 6 abas e cada aba respeita a permissão e a autorização da pessoa', function () {
    u1Como($this, $this->diretoria);
    $a = u1Associado($this->b98, (int) $this->ficha->id);

    $props = null;
    $this->get("/associacoes/associados/{$a->id}")->assertOk()->assertInertia(function (AssertableInertia $p) use (&$props) {
        $p->component('Associacoes/Paciente');
        $props = $p->toArray()['props'];
    });

    expect(array_keys($props['abas']))->toBe(['paciente_id', 'saude', 'documentos', 'direitos', 'juridico'])
        ->and($props['aceite_pendente'])->toBeTrue()          // sem o aceite `associada`
        ->and($props['saude'])->toBeNull()                    // sem `dossie_saude`, nada clínico sai do servidor
        ->and($props['abas']['saude']['liberado'])->toBeFalse()
        ->and($props['abas']['saude']['plano'])->toBeNull()
        ->and($props['abas']['documentos']['itens'])->toBe([])
        ->and($props['autorizacoes'])->toHaveKeys([Consentimentos::ASSOCIADA, Consentimentos::DOSSIE_SAUDE]);
    // Sem o pacote do LinhaCuidado, do Direitos e do Jurídico na empresa: as abas dizem o motivo.
    foreach (['saude', 'direitos', 'juridico', 'documentos'] as $aba) {
        expect($props['abas'][$aba]['motivo'])->toBeIn(['sem_modulo', 'sem_permissao']);
    }

    // Com o aceite, a ficha não marca pendência.
    app(Consentimentos::class)->conceder($a, Consentimentos::ASSOCIADA, 'portal');
    $this->get("/associacoes/associados/{$a->id}")->assertInertia(fn (AssertableInertia $p) => $p->where('aceite_pendente', false));

    // Outra empresa não abre a ficha (404, nem existe para ela).
    u1Como($this, $this->u99);
    $this->get("/associacoes/associados/{$a->id}")->assertNotFound();
});

it('U1-06 · UC-PAC-06 · Pacientes e Linha de cuidado abrem a ficha: o paciente é achado pelo mesmo contato', function () {
    if (! Schema::hasTable('fisio_patients')) {
        $this->markTestSkipped('Exige as migrations do Modules/Fisio.');
    }
    u1Como($this, $this->diretoria);
    $a = u1Associado($this->b98, (int) $this->ficha->id);
    $paciente = \Modules\Fisio\Tests\Support\FisioFixtures::paciente($this->b98, (int) $this->diretoria->id, ['contact_id' => (int) $a->contact_id]);

    $this->get("/associacoes/associados/do-paciente/{$paciente->id}?aba=saude")
        ->assertRedirect("/associacoes/associados/{$a->id}?aba=saude");
    // Paciente que não é associado volta para o dossiê de saúde dele.
    $outro = \Modules\Fisio\Tests\Support\FisioFixtures::paciente($this->b98, (int) $this->diretoria->id);
    $this->get("/associacoes/associados/do-paciente/{$outro->id}")->assertRedirect("/linha-cuidado/pacientes/{$outro->id}");
});

it('U1-07 · UC-INICIO-03 · UC-ASSOCI-20 · nenhuma tela vazia sem próximo passo: Início e Associados vazios trazem texto e botão', function () {
    u1Como($this, $this->diretoria);
    // Fonte das telas: o estado vazio de cada uma tem o texto do próximo passo E o botão que o dá.
    $telas = [
        'Associadas.tsx' => ['Nenhum associado ainda', 'Importar associados', 'Cadastrar um associado', 'Ver todos os associados'],
        'Inicio.tsx' => ['Ninguém cadastrado ainda', 'Importar associados', 'Nenhum encontro marcado', 'Marcar um encontro', 'Ver os pedidos de direitos', 'Ver documentos'],
        'Importar.tsx' => ['Toque para escolher o arquivo', 'Conferir antes de importar', 'Modelo Excel'],
        'Paciente.tsx' => ['Gerar o link do portal', 'Abrir o primeiro pedido', 'Mandar o link do portal', 'Anexar documento'],
    ];
    foreach ($telas as $arquivo => $textos) {
        $fonte = (string) file_get_contents(base_path('Modules/Associacoes/Resources/js/Pages/Associacoes/'.$arquivo));
        foreach ($textos as $texto) {
            expect($fonte)->toContain($texto);
        }
    }
    // Vazio de verdade: Início sem nenhum associado diz o que fazer (passo 2 com o botão de importar).
    $passos = u1Deferidas($this, '/associacoes/inicio', 'Associacoes/Inicio', 'passos')['passos'];
    $importar = collect($passos)->firstWhere('chave', 'associados');
    expect($importar['feito'])->toBeFalse()->and($importar['acao'])->toBe('Importar associados')->and($importar['href'])->toBe('/associacoes/associados/importar');
});

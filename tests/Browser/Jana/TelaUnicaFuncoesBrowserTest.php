<?php

declare(strict_types=1);

/**
 * Pest 4 Browser — as funções da tela única da Jana que o E2E de render não toca
 * (`resources/js/Pages/Jana/TelaUnica.tsx`, /ia/unica).
 *
 * ── O BURACO QUE ISTO FECHA (medido em 2026-12-19) ─────────────────────────────
 * O scorecard de 2026-12-18 (memory/governance/scorecards/screens/jana-telaunica.yaml, nota 87)
 * registrou que o TelaUnicaBrowserTest prova render, axe e o painel de Ajustes, mas: (1) o Esc dele
 * é sintético (`dispatchEvent` de um KeyboardEvent), que não passa pelo caminho de tecla do
 * navegador; (2) nenhuma função nova (Artefatos, Assuntos, atalhos Alt+Shift) abre num navegador
 * de verdade. Os testes de jsdom (tests/js/jana-tela-unica.test.tsx) não têm layout nem foco real.
 *
 * ── O QUE PROVA (tecla real: `keys()` = `locator.press` do Playwright) ─────────
 *   - UC-JUNICA-24: Ajustes abre com o foco no título e a tecla Esc de verdade fecha e devolve o
 *     foco ao botão.
 *   - UC-JUNICA-54: para o dono, Artefatos abre ao lado com a lista (ou o aviso de vazio), no axe;
 *     Esc fecha e o foco volta ao botão Artefatos.
 *   - UC-JUNICA-55: o botão Conversas abre o histórico com o grupo Assuntos e o Tudo; Esc fecha e
 *     o foco volta a Conversas.
 *   - UC-JUNICA-27: Alt+Shift+A abre Ajustes e Alt+Shift+C abre as conversas, pelo teclado do
 *     navegador (Chromium do CI, Linux — não substitui conferir o Edge do Windows).
 *   - UC-JUNICA-84: Ajustes › Quem responde abre, as 6 áreas aparecem travadas em "Você" sem o
 *     Jana Pro (o tenant 98 não tem assinatura com ele) e a seção passa no axe.
 *   - UC-JUNICA-85: com o Jana Pro e o Financeiro passado a uma pessoa da equipe, ela entra na
 *     Jana e vê só a cobrança (não o atraso de OS, nem a tarefa do tenant 99), no axe.
 *   - UC-JUNICA-86: o dono vê a cobrança em Tarefas › Com a equipe; "Decidir eu mesmo" grava
 *     `com_o_dono_em` pelo POST real e a tarefa vai para a conversa dele.
 *
 * Não cobre (precisam de um registro aberto ao lado, que o tenant vazio não tem): abas na barra,
 * tocar a aba à vista e "Esconder o painel". Seguem no vitest (UC-JUNICA-62 e a nota 85).
 *
 * ── DADO ──────────────────────────────────────────────────────────────────────
 * Tenant fictício 98 (VisregEmptyTenantSeeder), usuário 98 com `Admin#98` (dono para o motor),
 * como no TelaUnicaBrowserTest. Cria uma conversa marcada com título próprio e apaga conversa e
 * mensagens no fim. Nada de valor monetário. Prefixo `jtf`: as funções do outro arquivo são `jtu`.
 *
 * ⚠️ Pest Browser não roda local (hook block-test-fora-ct100 + ADR 0108). NASCE ADVISORY no
 * visual-regression.yml; promoção = 2 verdes que EXECUTARAM, flip [W] (ADR 0336).
 */

use Illuminate\Support\Facades\DB;

const JTF_BIZ = 98;
const JTF_ADMIN = 98;
const JTF_TITULO = 'E2E-JTF conversa';

beforeEach(function () {
    config([
        'database.default' => 'mysql',
        'database.connections.mysql.database' => 'oimpresso_test',
    ]);
    DB::purge('mysql');

    if (! DB::table('users')->where('id', JTF_ADMIN)->where('business_id', JTF_BIZ)->exists()) {
        throw new RuntimeException('Admin do tenant 98 ausente: o VisregEmptyTenantSeeder não rodou.');
    }

    app()->instance(\App\Services\FeatureFlagService::class, new class extends \App\Services\FeatureFlagService
    {
        public function __construct() {}

        public function isOn(string $flag, array $attrs = []): bool
        {
            return false; // Artefatos e Assuntos não têm chave desde 2026-12-17; o resto segue desligado.
        }
    });

    jtfLimpar();
    DB::table('jana_conversas')->insert([
        'business_id' => JTF_BIZ, 'user_id' => JTF_ADMIN, 'titulo' => JTF_TITULO, 'status' => 'ativa',
        'iniciada_em' => now()->addMinutes(2), 'created_at' => now(), 'updated_at' => now(),
    ]);
});

afterEach(function () {
    jtfLimpar();
    app()->forgetInstance(\App\Services\FeatureFlagService::class);
});

function jtfLimpar(): void
{
    $ids = DB::table('jana_conversas')->where('business_id', JTF_BIZ)->where('titulo', JTF_TITULO)->pluck('id')->all();
    if ($ids !== []) {
        DB::table('jana_mensagens')->whereIn('conversa_id', $ids)->delete();
        DB::table('jana_conversas')->whereIn('id', $ids)->delete();
    }
}

function jtfAbrir(int $largura = 1280, int $altura = 800)
{
    $page = visit('/_visreg-login/'.JTF_ADMIN.'?to='.urlencode('/ia/unica'))->resize($largura, $altura);

    return jtfEsperar($page, '[data-contract="unica-topo"]', "A tela única não montou a {$largura}px.");
}

/** Espera o seletor aparecer (até 10 s); props adiadas chegam depois da primeira pintura. */
function jtfEsperar($page, string $seletor, string $erro)
{
    $js = '!!document.querySelector('.json_encode($seletor).')';
    for ($i = 0; $i < 40; $i++) {
        if ($page->script($js) === true) {
            return $page;
        }
        $page->wait(0.25);
    }

    throw new RuntimeException($erro);
}

function jtfFoco($page): string
{
    return (string) $page->script('(document.activeElement?.tagName ?? "") + "|" + (document.activeElement?.getAttribute("aria-label") ?? document.activeElement?.textContent ?? "")');
}

function jtfLadoAberto($page): bool
{
    return $page->script('!!document.querySelector(\'[data-contract="unica-lado"]\')') === true;
}

it('UC-JUNICA-24 · Ajustes: a tecla Esc de verdade fecha o painel e devolve o foco ao botão', function () {
    $page = jtfAbrir();
    $page->click('[role="group"][aria-label="Abrir ao lado"] button[aria-label="Ajustes"]');
    jtfEsperar($page, '[data-contract="unica-lado"]', 'Ajustes não abriu.');

    expect($page->script('document.activeElement?.tagName + "|" + document.activeElement?.textContent'))->toBe('H2|Ajustes');

    $page->keys('*:focus', 'Escape');
    $page->wait(0.2);

    expect(jtfLadoAberto($page))->toBeFalse()
        ->and(jtfFoco($page))->toBe('BUTTON|Ajustes');
});

it('UC-JUNICA-54 · Artefatos abre ao lado para o dono, no axe, e Esc devolve o foco ao botão', function () {
    $page = jtfAbrir();
    $page->click('[role="group"][aria-label="Abrir ao lado"] button[aria-label^="Artefatos"]');
    jtfEsperar($page, '[data-contract="jana-artefatos"]', 'A lista de Artefatos não chegou.');

    expect($page->script('document.activeElement?.tagName + "|" + document.activeElement?.textContent'))->toBe('H2|Artefatos');
    $page->assertNoJavaScriptErrors()->assertNoAccessibilityIssues(level: 1);

    $page->keys('*:focus', 'Escape');
    $page->wait(0.2);

    expect(jtfLadoAberto($page))->toBeFalse()
        ->and(jtfFoco($page))->toStartWith('BUTTON|Artefatos');
});

it('UC-JUNICA-90 · Conversas abre a lista por dia, com o estado em cada linha (e UC-JUNICA-93: ao lado, com divisa; fecha no botão)', function () {
    $page = jtfAbrir();
    $page->click('header button[aria-label="Conversas"]');
    jtfEsperar($page, '[data-contract="jana-lista"] [data-linha]', 'A lista de assuntos não apareceu.');
    $page->wait(0.3); // o foco entra no histórico no quadro seguinte (requestAnimationFrame, TelaUnica.tsx)

    expect($page->script('document.querySelector(\'[data-contract="jana-lista"] h2\')?.textContent'))->toBe('Hoje')
        ->and($page->script('[...document.querySelectorAll(\'[data-contract="jana-lista"] [data-linha]\')].every((l) => !!l.querySelector("[data-estado] svg"))'))->toBeTrue()
        ->and($page->script('document.querySelector(\'[data-contract="unica-historico"]\')?.contains(document.activeElement)'))->toBeTrue();
    $page->assertNoJavaScriptErrors()->assertNoAccessibilityIssues(level: 1);

    $page->keys('[data-contract="unica-divisa-da-lista"]', 'ArrowRight');
    $page->keys('*:focus', 'Escape');
    $page->wait(0.2);

    expect($page->script('document.querySelector(\'[data-contract="unica-historico"]\')?.getBoundingClientRect().width'))->toEqual(264)
        ->and($page->script('document.querySelector(\'[data-contract="unica-historico"]\')?.dataset.porCima ?? "ao lado"'))->toBe('ao lado');

    $page->click('header button[aria-label="Conversas"]');
    $page->wait(0.2);

    expect($page->script('!!document.querySelector(\'[data-contract="unica-historico"]\')'))->toBeFalse();
});

it('UC-JUNICA-27 · Alt+Shift+A abre Ajustes e Alt+Shift+C abre as conversas, pelo teclado do navegador', function () {
    $page = jtfAbrir();

    $page->keys('html > body', 'Alt+Shift+KeyA');
    jtfEsperar($page, '[data-contract="unica-lado"]', 'Alt+Shift+A não abriu Ajustes.');
    expect($page->script('document.querySelector(\'#jana-lado\')?.getAttribute("aria-label")'))->toBe('Ajustes');

    $page->keys('html > body', 'Alt+Shift+KeyC');
    jtfEsperar($page, '[data-contract="unica-historico"]', 'Alt+Shift+C não abriu as conversas.');

    $page->assertNoJavaScriptErrors();
});

it('UC-JUNICA-84 · Ajustes › Quem responde abre no navegador, no axe, e sem o Jana Pro fica travada em Você', function () {
    $page = jtfAbrir();
    $page->click('[role="group"][aria-label="Abrir ao lado"] button[aria-label="Ajustes"]');
    jtfEsperar($page, '[data-contract="quem-responde"]', 'A seção Quem responde não chegou em Ajustes.');

    $page->click('[data-contract="quem-responde"] summary');
    $page->wait(0.2);

    // O tenant 98 não tem assinatura com o Jana Pro: as escolhas ficam travadas e a seção diz por quê.
    expect($page->script('document.querySelector(\'[data-contract="quem-responde"]\').open'))->toBeTrue()
        ->and($page->script('document.querySelectorAll(\'[data-contract="quem-responde"] [role="combobox"]\').length'))->toBe(6)
        ->and($page->script('[...document.querySelectorAll(\'[data-contract="quem-responde"] [role="combobox"]\')].every((b) => b.disabled)'))->toBeTrue()
        ->and($page->script('document.querySelector(\'[data-testid="quem-responde-so-no-pro"]\')?.textContent ?? ""'))->toContain('Jana Pro');

    $page->assertNoJavaScriptErrors()->assertNoAccessibilityIssues(level: 1);
});

// ── Quem responde por uma área: a tela do responsável e o "Com a equipe" do dono ──────────────
// ADR 0506 (UC-JUNICA-85 e 86). Os testes de jsdom e o ResponsavelPorAreaTest (sqlite) provam a
// regra; estes abrem a tela de verdade, com o MySQL do CI, o login de cada um e o POST de pegar.
//
// DADO (prefixo `jte`, apagado no fim de cada caso):
//   - o plano do tenant 98 trocado por um com o Jana Pro (delegar é do Pro);
//   - uma pessoa da equipe no tenant 98 (id JTE_EQUIPE), com papel próprio que só tem `jana.access`;
//   - o Financeiro passado para ela; duas tarefas abertas: uma cobrança (Financeiro) e um atraso
//     de OS (Produção, que fica com o dono); e uma cobrança no tenant 99, que ninguém do 98 vê.
// Nada de valor monetário (rs_em_jogo 0).

const JTE_EQUIPE = 9808;
const JTE_PAPEL = 'E2E-JTE#98';
const JTE_COBRANCA = 'E2E-JTE cobrar cliente fictício';
const JTE_ATRASO = 'E2E-JTE OS atrasada fictícia';
const JTE_OUTRA = 'E2E-JTE cobrança da outra empresa';

/** @var array{permissao_criada: bool} */
$GLOBALS['jte'] = ['permissao_criada' => false];

function jteLimpar(): void
{
    DB::table('forja_motor_tarefas')->whereIn('business_id', [JTF_BIZ, 99])->where('chave', 'like', 'e2e-jte:%')->delete();
    DB::table('forja_motor_responsaveis')->where('business_id', JTF_BIZ)->where('user_id', JTE_EQUIPE)->delete();

    $papel = DB::table('roles')->where('name', JTE_PAPEL)->value('id');
    if ($papel) {
        DB::table('model_has_roles')->where('role_id', $papel)->delete();
        DB::table('role_has_permissions')->where('role_id', $papel)->delete();
        DB::table('roles')->where('id', $papel)->delete();
    }
    if ($GLOBALS['jte']['permissao_criada']) {
        DB::table('permissions')->where('name', 'jana.access')->where('guard_name', 'web')->delete();
        $GLOBALS['jte']['permissao_criada'] = false;
    }
    DB::table('users')->where('id', JTE_EQUIPE)->where('business_id', JTF_BIZ)->delete();
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
}

function jteTarefa(string $acao, string $titulo, int $biz = JTF_BIZ): int
{
    return (int) \Modules\Forja\Entities\Motor\Tarefa::query()->create([
        'business_id'  => $biz,
        'ciclo_data'   => now()->toDateString(),
        'objetivo'     => $acao === 'avisar_atraso_os' ? 'entrega' : 'caixa',
        'acao_tipo'    => $acao,
        'acao_chave'   => $acao.':e2e-jte',
        'chave'        => 'e2e-jte:'.$acao.':'.$biz,
        'titulo'       => $titulo,
        'explicacao'   => ['cliente' => 'Cliente Fictício E2E', 'quantidade' => 1],
        'rs_em_jogo'   => 0,
        'chance'       => 0.5,
        'urgencia'     => 1.0,
        'minutos_dono' => 3,
        'risco'        => 0.1,
        'pontuacao'    => 50.0,
        'grupo'        => \Modules\Forja\Entities\Motor\Tarefa::GRUPO_TRATADO,
        'aviso'        => 'lista',
        'status'       => \Modules\Forja\Entities\Motor\Tarefa::PROPOSTA,
    ])->id;
}

/** Monta a equipe e as tarefas; devolve o id da cobrança. */
function jteMontar(): int
{
    jteLimpar();

    app()->instance(\App\Support\Plataforma\PlanoDaJana::class, new class extends \App\Support\Plataforma\PlanoDaJana
    {
        public function __construct() {}

        public function ehPro(int $businessId): bool
        {
            return $businessId === JTF_BIZ;
        }
    });

    DB::table('users')->insert([
        'id' => JTE_EQUIPE, 'user_type' => 'user', 'surname' => 'Sra.', 'first_name' => 'Rafaela', 'last_name' => 'Equipe E2E',
        'username' => 'e2e_jte_equipe', 'email' => 'e2e-jte-equipe@example.test',
        'password' => \Illuminate\Support\Facades\Hash::make('e2e-jte-not-for-prod'),
        'language' => 'pt', 'business_id' => JTF_BIZ, 'status' => 'active', 'allow_login' => 1,
    ]);

    $permissao = DB::table('permissions')->where('name', 'jana.access')->where('guard_name', 'web')->value('id');
    if (! $permissao) {
        $permissao = DB::table('permissions')->insertGetId(['name' => 'jana.access', 'guard_name' => 'web', 'created_at' => now(), 'updated_at' => now()]);
        $GLOBALS['jte']['permissao_criada'] = true;
    }
    $papel = DB::table('roles')->insertGetId([
        'name' => JTE_PAPEL, 'guard_name' => 'web', 'business_id' => JTF_BIZ, 'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('role_has_permissions')->insert(['permission_id' => $permissao, 'role_id' => $papel]);
    DB::table('model_has_roles')->insert(['role_id' => $papel, 'model_type' => \App\User::class, 'model_id' => JTE_EQUIPE]);
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

    app(\Modules\Forja\Services\Motor\ResponsaveisDoMotor::class)->definir(JTF_BIZ, 'financeiro', JTE_EQUIPE, JTF_ADMIN);

    $cobranca = jteTarefa('cobrar_cliente', JTE_COBRANCA);
    jteTarefa('avisar_atraso_os', JTE_ATRASO);
    if (DB::table('business')->where('id', 99)->exists()) {
        jteTarefa('cobrar_cliente', JTE_OUTRA, 99);
    }

    return $cobranca;
}

function jteTexto($page): string
{
    return (string) $page->script('document.body.innerText');
}

it('UC-JUNICA-85 · quem responde pelo Financeiro abre a Jana e vê só a cobrança, no axe; o atraso de OS e a outra empresa ficam de fora', function () {
    jteMontar();

    try {
        $page = visit('/_visreg-login/'.JTE_EQUIPE.'?to='.urlencode('/ia/unica'))->resize(1280, 800);
        jtfEsperar($page, '[data-contract="jana-fala-do-responsavel"]', 'A conversa de quem responde por uma área não chegou.');

        $texto = jteTexto($page);
        // A área vem em minúscula, como no teste jsdom do mesmo UC (jana-tela-unica-responsavel):
        // juntarAreas() baixa a caixa. O "Financeiro" maiúsculo daqui reprovava em todo PR desde o
        // #12907, escondido pelo continue-on-error do step.
        expect($texto)->toContain('Você responde por financeiro')
            ->and($texto)->toContain(JTE_COBRANCA)
            ->and($texto)->not->toContain(JTE_ATRASO)
            ->and($texto)->not->toContain(JTE_OUTRA)
            // Não é o dono: sem os botões do lado (Tarefas, Artefatos, Metas).
            ->and($page->script('!!document.querySelector(\'[role="group"][aria-label="Abrir ao lado"] button[aria-label^="Tarefas"]\')'))->toBeFalse();

        $page->assertNoJavaScriptErrors()->assertNoAccessibilityIssues(level: 1);
    } finally {
        jteLimpar();
        app()->forgetInstance(\App\Support\Plataforma\PlanoDaJana::class);
    }
});

it('UC-JUNICA-86 · o dono vê a cobrança em Tarefas › Com a equipe; "Decidir eu mesmo" grava e a traz para a conversa dele', function () {
    $cobranca = jteMontar();
    // A conversa abre só o cartão de hoje (aviso imediato ou resumo: `ehDeHoje` em DecisaoNaConversa).
    // Com o aviso "lista" do jteTarefa, a cobrança pegada ia para "Com você" e a nota
    // "Você pegou para decidir." nunca aparecia na conversa (CI run 52379884194, linha 364).
    DB::table('forja_motor_tarefas')->where('id', $cobranca)->where('business_id', JTF_BIZ)->update(['aviso' => 'imediato']);

    try {
        $page = jtfAbrir();
        $page->click('[role="group"][aria-label="Abrir ao lado"] button[aria-label^="Tarefas"]');
        jtfEsperar($page, 'section[aria-label="Com a equipe"]', 'A lista Com a equipe não apareceu em Tarefas.');

        $equipe = 'document.querySelector(\'section[aria-label="Com a equipe"]\')';
        expect($page->script($equipe.'.innerText'))->toContain(JTE_COBRANCA)
            // Com o NOME da pessoa (UC-JUNICA-86: "com o nome da pessoa"), não com a área.
            ->and($page->script($equipe.'.innerText'))->toContain('Com Rafaela · volta para você se ficar um dia sem resposta')
            // O atraso de OS não foi passado para ninguém: não está com a equipe.
            ->and($page->script($equipe.'.innerText'))->not->toContain(JTE_ATRASO);
        $page->assertNoJavaScriptErrors()->assertNoAccessibilityIssues(level: 1);

        // A linha abre e mostra o botão.
        $page->click('section[aria-label="Com a equipe"] li > button');
        $page->wait(0.2);
        $page->script('[...document.querySelectorAll(\'section[aria-label="Com a equipe"] button\')].find((b) => b.textContent.trim() === "Decidir eu mesmo").click()');

        jtfEsperar($page, '[data-contract="unica-topo"]', 'A tela sumiu depois de pegar a tarefa.');
        for ($i = 0; $i < 40 && DB::table('forja_motor_tarefas')->where('id', $cobranca)->value('com_o_dono_em') === null; $i++) {
            $page->wait(0.25);
        }

        expect(DB::table('forja_motor_tarefas')->where('id', $cobranca)->where('business_id', JTF_BIZ)->value('com_o_dono_em'))->not->toBeNull()
            ->and($page->script('!!document.querySelector(\'section[aria-label="Com a equipe"]\')'))->toBeFalse()
            ->and(jteTexto($page))->toContain('Você pegou para decidir.');
        $page->assertNoJavaScriptErrors();
    } finally {
        jteLimpar();
        app()->forgetInstance(\App\Support\Plataforma\PlanoDaJana::class);
    }
});

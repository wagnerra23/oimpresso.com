<?php

declare(strict_types=1);

use App\Facades\Menu;
use App\Services\LegacyMenuAdapter;
use App\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\AssetManagement\Http\Controllers\DataController;

uses(Tests\TestCase::class);

/**
 * Contrato do menu do modulo (`DataController::modifyAdminMenu`, chave `ghosts[]`).
 *
 * POR QUE ESTE TESTE EXISTE. O `ghosts[]` e o dono UNICO dos rotulos das abas: o
 * `resources/js/Pages/Patrimonio/_shared/PatrimonioSubNav.tsx` DERIVA dele via
 * `shell.menu` e nao declara lista propria (o docblock dele explica). Dono unico sem
 * teste e dono unico ate alguem editar sem saber: uma troca aqui muda a barra das
 * CINCO telas do modulo de uma vez, e nada mais no repo defendia esses rotulos.
 *
 * O QUE ELE TRAVA, e a data. Em 2026-09-09 [W] decidiu "Bens" e "Manutencoes" para as
 * abas, encerrando a divergencia que o `RUNBOOK-patrimonio-index.md` §6 e a
 * `_saida-07.md` §0 registraram: a aba dizia "Ativos"/"Manutencao" enquanto o
 * `PageHeader` da MESMA tela dizia "Bens"/"Manutencoes" (`Bens.tsx:528`,
 * `Manutencoes.tsx:438`). Se alguem reverter no `DataController`, este teste cai.
 *
 * O QUE ELE NAO FAZ. Nao afirma que as SETE abas do prototipo deveriam existir:
 * Garantias e Auditoria nao tem rota em `Routes/web.php` e sao decisao [W] em aberto
 * (bloqueios D-GARANTIAS / D-AUDITORIA no `Bens.charter.md:81`). O 4o cenario abaixo
 * defende justamente a AUSENCIA delas -- "renderizar aba que nao navega e afordancia
 * falsa". Quando a decisao sair, ela entra pelo `DataController` e este teste muda junto.
 * ATUALIZADO 2026-09-24: D-AUDITORIA saiu (ADR 0414) -- a Auditoria entra como deep-link
 * para o Modules/Auditoria; so a Garantias segue ausente.
 *
 * ADR 0358: tenant canonico de teste e o FICTICIO 98 (`seededTenant()`). Nunca biz=1/biz=4.
 *
 * O gate de `modifyAdminMenu` NAO se neutraliza por mock de container: ele faz
 * `new ModuleUtil()` direto (`DataController:106`), entao `app()->instance()` nao alcanca
 * -- o padrao de `BensContratoTest:110` nao serve aqui. O caminho usado e o real:
 * `superadmin` faz `hasThePermissionInSubscription` devolver `true` na entrada
 * (`ModuleUtil:145-147`), antes de consultar assinatura.
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('SQLite-incompativel: ModuleUtil + Subscription requerem schema MySQL UltimatePOS');
    }
    foreach (['business', 'users', 'roles', 'permissions'] as $tabela) {
        if (! Schema::hasTable($tabela)) {
            $this->markTestSkipped("Tabela {$tabela} ausente -- rode migrate primeiro");
        }
    }

    // Lavary Menu e singleton: sem recriar, um cenario herda os itens do anterior e a
    // contagem mede o acumulado em vez desta chamada.
    Menu::make('admin-sidebar-menu', function ($m) {});
});

/** Usuario que satisfaz o gate por `superadmin` (ver docblock). Some no `finally`. */
function menuGhostsUsuario(int $businessId): User
{
    $user = User::factory()->create([
        'business_id' => $businessId,
        'username' => 'menu_ghosts_'.uniqid(),
        'user_type' => 'user',
        'allow_login' => 1,
    ]);
    // `asset.view`: a aba Alocações só aparece para quem abre a tela (UC-ALOC-10).
    \Spatie\Permission\Models\Permission::findOrCreate('asset.view', 'web');
    $user->givePermissionTo(['superadmin', 'asset.view']);

    return $user;
}

/**
 * Invoca o dono real e devolve os ghosts JA no shape que o React recebe.
 *
 * Pelo `LegacyMenuAdapter`, nao pelo `Menu` direto: o adapter e o consumidor REAL -- e o
 * que o `ShellMenuBuilder` chama pra produzir o `shell.menu` que o React le. Medir a API
 * interna do `Menu` responderia "o item foi registrado"; medir o adapter responde "o
 * rotulo chega ao browser", que e a pergunta deste teste.
 *
 * A entry e procurada pelo MESMO predicado do componente (label do modulo em minusculas,
 * `PatrimonioSubNav.tsx::LABEL_MODULO`): se alguem renomear o modulo sem atualizar o
 * componente, a barra some das cinco telas -- e este teste cai antes.
 */
function menuGhostsDoModulo(User $user, int $businessId): array
{
    return menuEntryDoModulo($user, $businessId)['ghosts'] ?? [];
}

/** A entry inteira do modulo no `shell.menu` (label, primary, ghosts), pelo consumidor real. */
function menuEntryDoModulo(User $user, int $businessId): array
{
    test()->actingAs($user);
    session(['user.business_id' => $businessId, 'business.id' => $businessId]);

    (new DataController())->modifyAdminMenu();

    // Rótulo literal do DataController ('Patrimônio' desde 2026-11-04, como no protótipo) — o
    // mesmo valor de `PatrimonioSubNav.tsx::LABEL_MODULO`. Não vem mais da chave de tradução.
    $rotuloModulo = 'patrimônio';

    $entry = collect((new LegacyMenuAdapter())->build())
        ->first(fn ($item) => mb_strtolower((string) ($item['label'] ?? '')) === $rotuloModulo);

    expect($entry)->not->toBeNull(
        'a entry do modulo nao chegou ao shell.menu -- o gate barrou antes, ou o label do '
        .'modulo mudou sem atualizar LABEL_MODULO no PatrimonioSubNav.tsx'
    );

    return $entry;
}

it('os rotulos das abas sao os que [W] decidiu em 2026-09-09 -- "Bens" e "Manutencoes"', function () {
    $biz = $this->seededTenant();
    $user = menuGhostsUsuario($biz->id);

    try {
        $ghosts = menuGhostsDoModulo($user, $biz->id);
        $porChave = collect($ghosts)->keyBy('key');

        // Os dois que a decisao mudou. Assertados por CHAVE, nao por posicao: reordenar
        // a barra e mudanca legitima e nao deve quebrar o contrato do rotulo.
        expect($porChave['assets']['label'])->toBe('Bens')
            ->and($porChave['asset-maintenance']['label'])->toBe('Manutenções');
    } finally {
        $user->forceDelete();
    }
});

it('os outros rotulos ficaram intactos na mesma troca', function () {
    $biz = $this->seededTenant();
    $user = menuGhostsUsuario($biz->id);

    try {
        $porChave = collect(menuGhostsDoModulo($user, $biz->id))->keyBy('key');

        // `revocation` ("Devoluções") saiu em 2026-09-30 — ver o cenário "Devoluções NÃO aparece".
        expect($porChave['dashboard']['label'])->toBe('Painel')
            ->and($porChave['allocation']['label'])->toBe('Alocações')
            ->and($porChave['settings']['label'])->toBe('Configurações');
    } finally {
        $user->forceDelete();
    }
});

it('todo ghost aponta para uma rota que existe -- aba que nao navega e afordancia falsa', function () {
    $biz = $this->seededTenant();
    $user = menuGhostsUsuario($biz->id);

    try {
        $ghosts = menuGhostsDoModulo($user, $biz->id);
        // 5 do modulo + o deep-link "Auditoria" quando o Modules/Auditoria abre (ADR 0414).
        // Eram 6 até 2026-09-30, quando "Devoluções" saiu.
        expect(count($ghosts))->toBeIn([5, 6]);

        // Resolve o href contra o roteador REAL em vez de comparar com uma lista escrita
        // aqui: uma lista aqui seria um segundo dono do mesmo fato, que e o defeito que o
        // `PatrimonioSubNav` existe para nao cometer.
        foreach ($ghosts as $ghost) {
            $rota = app('router')->getRoutes()->match(
                Illuminate\Http\Request::create($ghost['href'], 'GET')
            );
            expect($rota)->not->toBeNull("ghost '{$ghost['key']}' aponta para {$ghost['href']}, que nao resolve");
        }
    } finally {
        $user->forceDelete();
    }
});

it('Garantias NAO aparece enquanto nao tiver rota (D-GARANTIAS)', function () {
    $biz = $this->seededTenant();
    $user = menuGhostsUsuario($biz->id);

    try {
        $chaves = collect(menuGhostsDoModulo($user, $biz->id))->pluck('key');

        // O prototipo desenha a aba (`patrimonio-page.jsx:839`) e ela nao tem rota:
        // renderiza-la seria afordancia falsa. Cai no dia em que D-GARANTIAS sair.
        expect($chaves)->not->toContain('warranty')
            ->and($chaves)->not->toContain('garantias');
    } finally {
        $user->forceDelete();
    }
});

it('Devoluções NAO aparece: /asset/revocation redireciona para Alocações (thread 16)', function () {
    $biz = $this->seededTenant();
    $user = menuGhostsUsuario($biz->id);

    try {
        $ghosts = collect(menuGhostsDoModulo($user, $biz->id));

        // Controle: a lista não pode passar por estar vazia. Alocações é o destino do
        // redirecionamento e tem de continuar lá.
        expect($ghosts->pluck('key'))->toContain('allocation');

        // [W] 2026-09-30: a aba levava de volta a Alocações. Nem pela chave, nem pelo
        // rótulo, nem pelo href — as três formas de ela voltar.
        expect($ghosts->pluck('key'))->not->toContain('revocation')
            ->and($ghosts->pluck('label'))->not->toContain('Devoluções')
            ->and($ghosts->pluck('href'))->not->toContain('/asset/revocation');
    } finally {
        $user->forceDelete();
    }
});

/*
 * D-AUDITORIA (ADR 0414, [W] 2026-09-24): a aba "Auditoria" NAO e tela deste modulo. E
 * deep-link para o Modules/Auditoria (dono da trilha, ADR 0127) ja filtrado por
 * subject_type=Asset. Os dois cenarios cobrem os dois lados do gate: com o modulo de
 * destino instalado a aba aparece e aponta pro filtro certo; sem ele, some -- aba que
 * da 403 ou 404 seria afordancia falsa.
 */
it('Auditoria aparece como deep-link para /auditoria filtrado em Asset quando o modulo esta instalado', function () {
    if (! Illuminate\Support\Facades\Route::has('auditoria.index')) {
        $this->markTestSkipped('Modules/Auditoria sem rota neste ambiente');
    }
    $biz = $this->seededTenant();
    $user = menuGhostsUsuario($biz->id);
    $tinha = DB::table('system')->where('key', 'auditoria_version')->exists();
    if (! $tinha) {
        DB::table('system')->insert(['key' => 'auditoria_version', 'value' => '1.0']);
    }

    try {
        $auditoria = collect(menuGhostsDoModulo($user, $biz->id))->firstWhere('key', 'auditoria');

        expect($auditoria)->not->toBeNull('com o Modules/Auditoria instalado a aba deveria aparecer');
        expect($auditoria['label'])->toBe('Auditoria');
        expect($auditoria['href'])->toBe(
            '/auditoria?subject_type='.rawurlencode(Modules\AssetManagement\Entities\Asset::class)
        );

        // O filtro do link e o que o AuditEntryService aceita (whitelist + um valor).
        parse_str((string) parse_url($auditoria['href'], PHP_URL_QUERY), $query);
        $filtros = app(Modules\Auditoria\Services\AuditEntryService::class)->normalizeFilters($query);
        expect($filtros)->toBe(['subject_type' => Modules\AssetManagement\Entities\Asset::class]);
    } finally {
        if (! $tinha) {
            DB::table('system')->where('key', 'auditoria_version')->delete();
        }
        $user->forceDelete();
    }
});

it('Auditoria NAO aparece quando o Modules/Auditoria nao esta instalado', function () {
    $biz = $this->seededTenant();
    $user = menuGhostsUsuario($biz->id);
    $antes = DB::table('system')->where('key', 'auditoria_version')->first();
    DB::table('system')->where('key', 'auditoria_version')->delete();

    try {
        $chaves = collect(menuGhostsDoModulo($user, $biz->id))->pluck('key');

        expect($chaves)->not->toContain('auditoria');
    } finally {
        if ($antes) {
            DB::table('system')->insert((array) $antes);
        }
        $user->forceDelete();
    }
});

/*
 * UC-PAT-09 (Pages/Patrimonio/Index.casos.md) -- o 8o link do achado da thread 09 do
 * playbook Prontidao. O primary "+ Novo ativo" apontava pra `/asset/assets/create`, e
 * `AssetController::create` so responde sob `request()->ajax()`: numa navegacao direta
 * devolveu 200 com 0 bytes, e pelo `<Link>` do Inertia abriu o fragmento de modal jQuery
 * cru no dialogo de resposta invalida -- os dois medidos em prod (biz=1, 2026-09-23).
 *
 * O assert NAO fixa "sem primary": fixa que, SE houver primary, ele abre pagina de verdade.
 * Quando o cadastro virar drawer e o primary voltar apontando pra uma rota que renderiza,
 * este teste continua verde sem ninguem mexer nele. Mede pelo GET REAL, sem header ajax --
 * o mesmo pedido que um clique com o botao do meio (nova aba) faz.
 */
it('UC-PAT-09: o primary do menu, se existir, abre pagina -- nao o corpo vazio de um endpoint so-ajax', function () {
    $biz = $this->seededTenant();
    $user = menuGhostsUsuario($biz->id);

    try {
        $entry = menuEntryDoModulo($user, $biz->id);
        $primary = $entry['primary'] ?? null;

        if ($primary === null) {
            // O estado desde 2026-09-23. Assert explicito pra o caso nao sair "sem assertion".
            expect($entry)->not->toHaveKey('primary');

            return;
        }

        $resposta = test()
            ->actingAs($user)
            ->withSession([
                'user.business_id' => $biz->id,
                'user' => ['business_id' => $biz->id, 'id' => $user->id],
            ])
            ->get($primary['href']);

        expect($resposta->getStatusCode())->toBe(200);
        expect(trim((string) $resposta->getContent()))->not->toBe('');
    } finally {
        $user->forceDelete();
    }
});

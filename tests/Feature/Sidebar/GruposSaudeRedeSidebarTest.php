<?php

declare(strict_types=1);

// Tests\TestCase já é aplicado globalmente em tests/Pest.php — não redeclarar.

/**
 * Sidebar — grupos SAÚDE e REDE (lote S1, [W] 2026-12-01 · ADR 0462, emenda à ADR 0180).
 *
 * UC-SB-18 · o grupo só aparece com o pacote do módulo ativo.
 * UC-SB-19 · quem não tem a permissão do módulo não vê o item.
 * UC-SB-20 · o grupo é declarado pelo DataController (`'group' => 'saude' | 'rede'`), não pelo React.
 *
 * Roda o `modifyAdminMenu` de verdade, com a regra de acesso REAL de cada módulo
 * (FisioAcesso, AssociacoesAcesso, CaptacaoAcesso) — só o pacote (ModuleUtil) e o usuário são
 * trocados. O `Menu::modify` é interceptado e a closure roda num construtor falso que anota o que
 * o módulo publicou. Sem banco: lane sqlite.
 */

use App\Facades\Menu;
use App\User;
use App\Utils\ModuleUtil;
use Modules\Associacoes\Http\Controllers\DataController as AssociacoesData;
use Modules\Captacao\Http\Controllers\DataController as CaptacaoData;
use Modules\Fisio\Http\Controllers\DataController as FisioData;

dataset('modulos_saude_rede', [
    // [W] 2026-12-02: o item da clínica se chama "Fisioterapia" (a recepção-só segue "Fisio").
    'Fisioterapia → SAÚDE' => [FisioData::class, 'fisio_module', 'fisio.access', 'Fisioterapia', 'saude'],
    // ADR 0470 D6: o item passou a se chamar "Associação" (link + abas).
    'Associação → REDE'    => [AssociacoesData::class, 'associacoes_module', 'associacoes.access', 'Associação', 'rede'],
    'Captação → REDE'      => [CaptacaoData::class, 'captacao_module', 'captacao.access', 'Captação', 'rede'],
]);

/** Construtor de menu falso: anota título e atributos do que o módulo publica. */
function sbS1MenuFalso(): object
{
    return new class
    {
        public array $itens = [];

        public function url($url, $titulo, $attrs = [])
        {
            $this->itens[] = ['titulo' => $titulo, 'attrs' => is_array($attrs) ? $attrs : []];

            return $this;
        }

        public function dropdown($titulo, $callback, $attrs = [])
        {
            $sub = sbS1MenuFalso();
            $callback($sub);
            $this->itens[] = ['titulo' => $titulo, 'attrs' => is_array($attrs) ? $attrs : [], 'filhos' => $sub->itens];

            return $this;
        }
    };
}

/**
 * Monta o cenário (pacote da empresa + permissões do usuário), roda o modifyAdminMenu do módulo e
 * devolve o que ele publicou no menu ([] quando nem chamou o Menu::modify).
 */
function sbS1Publicado(string $controller, string $pacote, bool $pacoteAtivo, array $permissoes): array
{
    $biz = 98;
    session()->put('user.business_id', $biz);

    $util = Mockery::mock(ModuleUtil::class);
    $util->shouldReceive('hasThePermissionInSubscription')
        ->andReturnUsing(fn ($b, $p) => $pacoteAtivo && (int) $b === $biz && $p === $pacote);
    app()->instance(ModuleUtil::class, $util);

    $user = Mockery::mock(User::class)->makePartial();
    $user->shouldReceive('can')->andReturnUsing(fn ($ab) => in_array($ab, $permissoes, true));
    auth()->setUser($user);

    $menu = sbS1MenuFalso();
    Menu::shouldReceive('modify')->andReturnUsing(function ($nome, $cb) use ($menu) {
        expect($nome)->toBe('admin-sidebar-menu');
        $cb($menu);
    });

    (new $controller())->modifyAdminMenu();

    return $menu->itens;
}

it('UC-SB-18 · UC-SB-20 · com pacote ativo e permissão, o módulo publica o item no grupo declarado', function (string $controller, string $pacote, string $perm, string $rotulo, string $grupo) {
    $itens = sbS1Publicado($controller, $pacote, true, [$perm]);

    $item = collect($itens)->firstWhere('titulo', $rotulo);
    expect($item)->not->toBeNull("{$rotulo} deveria aparecer com o pacote ativo e a permissão");
    expect($item['attrs']['group'] ?? null)->toBe($grupo);
})->with('modulos_saude_rede');

it('UC-SB-18 · sem o pacote do módulo, nada é publicado (o grupo fica sem item e não aparece)', function (string $controller, string $pacote, string $perm) {
    expect(sbS1Publicado($controller, $pacote, false, [$perm]))->toBe([]);
})->with('modulos_saude_rede');

it('UC-SB-19 · profissional sem a permissão do módulo não vê o item, mesmo com o pacote ativo', function (string $controller, string $pacote) {
    // Tem permissão de OUTRO módulo da vertical, não deste.
    expect(sbS1Publicado($controller, $pacote, true, ['outro_modulo.access']))->toBe([]);
})->with('modulos_saude_rede');

it('UC-SB-20 · os grupos saude e rede existem no enum e no SIDEBAR_GROUPS, logo após COMERCIAL', function () {
    expect(\App\Sidebar\SidebarGroup::tryFrom('saude'))->toBe(\App\Sidebar\SidebarGroup::Saude)
        ->and(\App\Sidebar\SidebarGroup::tryFrom('rede'))->toBe(\App\Sidebar\SidebarGroup::Rede);

    $tsx = file_get_contents(__DIR__ . '/../../../resources/js/Components/cockpit/Sidebar.tsx');
    $comercial = strpos($tsx, "key: 'comercial'");
    $saude = strpos($tsx, "key: 'saude'");
    $rede = strpos($tsx, "key: 'rede'");
    $financas = strpos($tsx, "key: 'financas'");
    expect($comercial)->not->toBeFalse()
        ->and($saude)->toBeGreaterThan($comercial)
        ->and($rede)->toBeGreaterThan($saude)
        ->and($financas)->toBeGreaterThan($rede);
});
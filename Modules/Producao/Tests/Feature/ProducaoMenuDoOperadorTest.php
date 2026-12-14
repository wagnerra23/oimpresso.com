<?php

declare(strict_types=1);

// @covers-us US-PCP-007
// Cobre UC-PCAPA-07 (Producao/Apontamento/Index.casos.md) — onda E do gerente, 2026-12-14.

use App\Facades\Menu;
use App\User;
use App\Utils\ModuleUtil;
use Modules\Producao\Http\Controllers\DataController;

uses(Tests\TestCase::class);

/**
 * O celular do operador (`/producao/apontamento`) não tinha caminho no menu: só o endereço digitado ou o QR.
 * Roda o `modifyAdminMenu` de verdade; só o pacote (ModuleUtil) e o usuário são trocados, e o `Menu::modify`
 * cai num construtor falso que anota o que o módulo publicou (forma do GruposSaudeRedeSidebarTest). Sem banco.
 */
function pcmenuPublicado(bool $pacote, array $permissoes): array
{
    session()->put('user.business_id', 98);
    $util = Mockery::mock(ModuleUtil::class);
    $util->shouldReceive('hasThePermissionInSubscription')
        ->andReturnUsing(fn ($b, $p) => $pacote && (int) $b === 98 && $p === 'producao_module');
    app()->instance(ModuleUtil::class, $util);

    $user = Mockery::mock(User::class)->makePartial();
    $user->shouldReceive('can')->andReturnUsing(fn ($ab) => in_array($ab, $permissoes, true));
    auth()->setUser($user);

    $menu = new class
    {
        public array $itens = [];

        public function url($url, $titulo, $attrs = [])
        {
            $this->itens[] = ['url' => (string) $url, 'titulo' => $titulo, 'attrs' => is_array($attrs) ? $attrs : []];

            return $this;
        }
    };
    Menu::shouldReceive('modify')->andReturnUsing(function ($nome, $cb) use ($menu) {
        expect($nome)->toBe('admin-sidebar-menu');
        $cb($menu);
    });

    (new DataController())->modifyAdminMenu();

    return $menu->itens;
}

it('UC-PCAPA-07 · quem tem producao.access vê o Apontamento (celular) entre as abas da Produção no menu', function () {
    $itens = pcmenuPublicado(true, ['producao.access']);

    $painel = collect($itens)->firstWhere('titulo', 'Painel de produção');
    expect($painel)->not->toBeNull('o item da Produção deveria aparecer com o pacote e a permissão');
    $hrefs = array_column($painel['attrs']['ghosts'] ?? [], 'href');
    expect($hrefs)->toContain('/producao/apontamento')
        // Controle: as vistas do PCP seguem lá, e o relatório de custo não aparece para quem não vê custo.
        ->and($hrefs)->toContain('/producao/quadro')
        ->and(collect($itens)->firstWhere('titulo', 'Lucro por OS'))->toBeNull();
});

it('UC-PCAPA-07 · sem o pacote, ou sem producao.access, o menu da Produção não aparece', function () {
    expect(pcmenuPublicado(false, ['producao.access']))->toBe([])
        ->and(pcmenuPublicado(true, ['outro_modulo.access']))->toBe([]);
});

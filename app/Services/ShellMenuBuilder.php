<?php

namespace App\Services;

use App\Services\Espaco\EspacoDaEmpresa;
use App\Services\Menu\MenuPorRamo;
use App\Support\Uniafibro\RecorteDaMarca;
use Illuminate\Http\Request;

/**
 * Constrói o menu do AppShell React.
 *
 * Estratégia: **reusa o mecanismo legado do UltimatePOS** (nwidart/laravel-menus
 * + middleware AdminSidebarMenu + DataController::modifyAdminMenu por módulo).
 * Isso garante que CADA módulo instalado em `Modules/` já aparece no shell sem
 * mexer em nada — a mesma `Menu::modify('admin-sidebar-menu', ...)` que popula
 * a sidebar velha popula a nova também.
 *
 * Como conversão vai de nwidart MenuItem → MenuItem JSON do React, ver
 * LegacyMenuAdapter.
 *
 * IMPORTANTE: este builder deve ser chamado DEPOIS que o middleware
 * `AdminSidebarMenu` rodou. Dentro de share() do HandleInertiaRequests como
 * closure lazy (`fn () => ...`) isso é garantido — o share só é resolvido
 * quando o Inertia renderiza a resposta, bem depois do pipeline de middleware.
 *
 * REQUISITO: rotas Inertia que usam este shell DEVEM ter o middleware
 * `AdminSidebarMenu` no stack (já é o padrão do UltimatePOS). Se uma rota
 * nova não tiver, o menu vem vazio.
 */
class ShellMenuBuilder
{
    /** @var array<int, array<string, mixed>>|null */
    protected ?array $bruto = null;

    public function __construct(protected LegacyMenuAdapter $legacy)
    {
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function build(Request $request): array
    {
        if (!$request->user()) {
            return [];
        }

        $menu = $this->bruto();

        // ADR 0475 (U1-01): empresa num espaço (ex.: associação) vê só o menu do espaço.
        $espaco = app(EspacoDaEmpresa::class)->doUsuario($request->user());
        $menu = $espaco === null ? $menu : $this->menuDoEspaco($espaco, $menu, $request->user());

        // Pedido [W] 2026-12-08: pelo endereço com a marca (app.vivafibro.com.br) só os módulos dela.
        $recorte = RecorteDaMarca::doHost($request->getHost());

        return $recorte === null ? $menu : RecorteDaMarca::filtrarMenu($recorte, $menu);
    }

    /** O que AdminSidebarMenu + módulos publicaram, uma vez por pedido. @return array<int, array<string, mixed>> */
    protected function bruto(): array
    {
        return $this->bruto ??= $this->legacy->build();
    }

    /**
     * O menu do shell (ADR 0511 e 0517). Nulo para quem não é pessoa da empresa: o cliente no portal, que tem o menu dele, e
     * o contador. Pelo endereço com a marca sai o que está fora do recorte, também o que não veio do menu dos módulos.
     *
     * @return array<string, mixed>|null
     */
    public function porRamo(Request $request): ?array
    {
        $pessoa = $request->user();
        // Sem sessão é layout renderizado fora de um pedido (comando, job).
        if (! $pessoa instanceof \App\User || $pessoa->user_type === 'user_customer' || ! $request->hasSession()) {
            return null;
        }
        // No primeiro pedido depois do login a sessão ainda não tem empresa.
        $empresa = (int) ($request->session()->get('user.business_id') ?: $pessoa->business_id);
        if ($empresa <= 0) {
            return null;
        }
        $menu = app(MenuPorRamo::class)->montar($this->bruto(), $this->build($request), $pessoa, $empresa);
        $recorte = RecorteDaMarca::doHost($request->getHost());

        return $menu === null || $recorte === null ? $menu
            : MenuPorRamo::semAsTelas($menu, fn (string $href) => RecorteDaMarca::foraDoEndereco($recorte, $href));
    }

    /**
     * Menu do espaço, na ordem de `config/espacos.php`. Cada item só entra se o menu do módulo
     * dono já tem um endereço com um dos `prefixos` — a mesma prova de pacote + permissão que o
     * módulo faz no `modifyAdminMenu`. Sem `href` fixo, usa o endereço que o módulo publicou
     * (ex.: Direitos e Jurídico mudam a tela de entrada conforme o papel).
     *
     * O item do módulo indicado em `abas_de` segue no shell no grupo `oculto` (o sidebar não
     * desenha): é de onde o ModuleTabs lê as abas das telas da associação.
     *
     * PR U2: um item pode pedir `permissao` (lista; basta UMA) — é assim que o menu da clínica muda
     * pelo nível da pessoa (Recepção sem dado clínico, Equipe só do Responsável técnico). A rota de
     * cada tela confere a mesma permissão: o menu só esconde o que a URL já barra.
     *
     * @param  array<string, mixed>  $espaco
     * @param  array<int, array<string, mixed>>  $menu
     * @return array<int, array<string, mixed>>
     */
    protected function menuDoEspaco(array $espaco, array $menu, ?\Illuminate\Contracts\Auth\Authenticatable $user = null): array
    {
        $enderecos = [];
        $coletar = function (array $itens) use (&$coletar, &$enderecos): void {
            foreach ($itens as $item) {
                if (! empty($item['href'])) {
                    $enderecos[] = (string) $item['href'];
                }
                $coletar((array) ($item['children'] ?? []));
            }
        };
        $coletar($menu);

        $grupo = (string) ($espaco['grupo'] ?? 'espaco');
        $saida = [];
        foreach ((array) ($espaco['menu'] ?? []) as $def) {
            $achado = null;
            foreach ((array) ($def['prefixos'] ?? []) as $prefixo) {
                foreach ($enderecos as $href) {
                    if ($href === $prefixo || str_starts_with($href, rtrim((string) $prefixo, '/').'/')) {
                        $achado = $href;
                        break 2;
                    }
                }
            }
            if ($achado === null) {
                continue;
            }
            $permissoes = (array) ($def['permissao'] ?? []);
            if ($permissoes !== [] && ! $this->podeAlguma($user, $permissoes)) {
                continue;
            }
            $href = (string) ($def['href'] ?? $achado);
            $saida[] = [
                'label' => (string) $def['rotulo'],
                'icon' => (string) ($def['icone'] ?? 'Circle'),
                'href' => $href,
                'inertia' => true,
                'group' => ! empty($def['landing']) ? 'landing' : $grupo,
            ];
        }

        $abasDe = array_map('mb_strtolower', (array) ($espaco['abas_de'] ?? []));
        foreach ($menu as $item) {
            if (in_array(mb_strtolower((string) ($item['label'] ?? '')), $abasDe, true) && ! empty($item['ghosts'])) {
                $saida[] = ['group' => 'oculto'] + $item;
                break;
            }
        }

        return $saida;
    }

    /** @param  list<string>  $permissoes */
    private function podeAlguma(?\Illuminate\Contracts\Auth\Authenticatable $user, array $permissoes): bool
    {
        if (! $user instanceof \Illuminate\Foundation\Auth\User) {
            return false;
        }
        foreach ($permissoes as $p) {
            if ($user->can((string) $p)) {
                return true;
            }
        }

        return false;
    }

    /**
     * TopNavs declarativos por módulo (ADR arq/0011). Fonte independente da
     * sidebar — vem de Modules/<Nome>/Resources/menus/topnav.php.
     *
     * @return array<string, array{label: string, icon: string, items: array}>
     */
    public function buildTopNavs(Request $request): array
    {
        if (!$request->user()) {
            return [];
        }
        return $this->legacy->buildTopNavs();
    }
}

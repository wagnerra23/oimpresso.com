<?php

namespace Modules\Restaurante\Http\Controllers;

use App\Utils\RestaurantUtil;
use Illuminate\Routing\Controller;
use Menu;
use Modules\Restaurante\Services\RestauranteAcesso;

/**
 * DataController — Modules/Restaurante (ADR 0503).
 *
 * Habilitação é SEMPRE por UI (pacote do superadmin + permissão do papel), nunca por if de
 * business no código ({@see memory/proibicoes.md}). Menu e reservas no calendário só aparecem
 * com a mesma regra das rotas ({@see RestauranteAcesso::liberado}) e, tela a tela, com a chave de
 * "Recursos do negócio" e a permissão que cada controller confere.
 */
class DataController extends Controller
{
    public const PACOTE = RestauranteAcesso::PACOTE;

    public function superadmin_package(): array
    {
        return [
            ['name' => self::PACOTE, 'label' => 'Modulo Restaurante (cozinha, pedidos, mesas, modificadores e reservas)', 'default' => false],
        ];
    }

    public function user_permissions(): array
    {
        return [
            ['value' => RestauranteAcesso::PERMISSAO, 'label' => 'Restaurante: acessar o modulo', 'default' => false],
        ];
    }

    /**
     * Item "Restaurante" (href + ghosts, ADR 0180) com as telas que a empresa ligou em "Recursos do
     * negócio" e que o usuário pode abrir. Mesmos predicados que estavam no AdminSidebarMenu.
     */
    public function modifyAdminMenu(): void
    {
        if (! app(RestauranteAcesso::class)->liberado(auth()->user(), session()->get('user.business_id'))) {
            return;
        }

        $telas = $this->telasVisiveis((array) session('business.enabled_modules', []));
        if ($telas === []) {
            return;
        }

        $ativo = in_array(request()->segment(1), ['bookings'], true)
            || (request()->segment(1) === 'modules' && in_array(request()->segment(2), ['kitchen', 'orders', 'tables', 'modifiers'], true));

        Menu::modify('admin-sidebar-menu', function ($menu) use ($telas, $ativo) {
            $menu->url(url($telas[0]['href']), 'Restaurante', [
                'icon' => 'fa fa-utensils',
                'active' => $ativo,
                'ghosts' => $telas,
            ])->order(70);
        });
    }

    /** @return list<array{key: string, label: string, href: string, icon: string}> */
    public function telasVisiveis(array $chaves): array
    {
        $user = auth()->user();
        $pode = fn (string ...$perms) => collect($perms)->contains(fn ($p) => $user->can($p));
        $telas = [
            ['kitchen', 'kitchen', 'Cozinha', '/modules/kitchen', 'flame', $pode('sell.view')],
            ['service_staff', 'orders', 'Pedidos', '/modules/orders', 'list', true],
            ['tables', 'tables', 'Mesas', '/modules/tables', 'layout-grid', $pode('access_tables')],
            ['modifiers', 'modifiers', 'Modificadores', '/modules/modifiers', 'sliders-horizontal', $pode('product.view', 'product.create')],
            ['booking', 'bookings', 'Reservas', '/bookings', 'calendar-check', $pode('crud_all_bookings', 'crud_own_bookings')],
        ];

        return collect($telas)
            ->filter(fn ($t) => in_array($t[0], $chaves, true) && $t[5])
            ->map(fn ($t) => ['key' => $t[1], 'label' => $t[2], 'href' => $t[3], 'icon' => $t[4]])
            ->values()->all();
    }

    /** Reservas no calendário da home (antes no HomeController do núcleo). */
    public function eventTypes(): array
    {
        if (! app(RestauranteAcesso::class)->liberado(auth()->user(), session()->get('user.business_id'))) {
            return [];
        }

        return ['bookings' => ['label' => __('restaurant.bookings'), 'color' => '#007FFF']];
    }

    public function calendarEvents($data): array
    {
        if (! in_array('bookings', $data['events'] ?? [], true)
            || ! app(RestauranteAcesso::class)->liberado(auth()->user(), $data['business_id'] ?? null)) {
            return [];
        }

        return app(RestaurantUtil::class)->getBookingsForCalendar($data);
    }
}

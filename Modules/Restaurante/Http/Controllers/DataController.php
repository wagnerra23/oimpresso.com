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
     * Grupo RESTAURANTE do menu ([W] 2026-12-22: "deve criar um grupo para essa vertical"): cada tela
     * que a empresa ligou em "Recursos do negócio" e que o usuário pode abrir é um item com
     * `group => 'restaurante'` (ADR 0462). As abas das telas leem estes itens do `shell.menu`.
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

        Menu::modify('admin-sidebar-menu', function ($menu) use ($telas) {
            foreach ($telas as $tela) {
                $menu->url(url($tela['href']), $tela['label'], [
                    'icon' => $tela['icon'],
                    'active' => request()->is(ltrim($tela['href'], '/').'*'),
                    'group' => 'restaurante',
                ]);
            }
        });
    }

    /** @return list<array{key: string, label: string, href: string, icon: string}> */
    public function telasVisiveis(array $chaves): array
    {
        $user = auth()->user();
        $pode = fn (string ...$perms) => collect($perms)->contains(fn ($p) => $user->can($p));
        $telas = [
            ['kitchen', 'kitchen', 'Cozinha', '/modules/kitchen', 'fa fa-fire', $pode('sell.view')],
            ['service_staff', 'orders', 'Pedidos', '/modules/orders', 'fa fa-list', true],
            ['tables', 'tables', 'Mesas', '/modules/tables', 'fa fa-table', $pode('access_tables')],
            ['modifiers', 'modifiers', 'Modificadores', '/modules/modifiers', 'fa fa-sliders-h', $pode('product.view', 'product.create')],
            ['booking', 'bookings', 'Reservas', '/bookings', 'fa fa-calendar-check', $pode('crud_all_bookings', 'crud_own_bookings')],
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

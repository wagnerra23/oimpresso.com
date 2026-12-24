<?php

/**
 * TopNav declarativo do OficinaAuto.
 *
 * Lido pelo LegacyMenuAdapter::buildTopNavs() e exposto em
 * `shell.topnavs.OficinaAuto` via Inertia. Renderizado como navbar
 * horizontal abaixo do topbar do AppShellV2 quando o usuário está numa
 * tela /oficina-auto/* (auto-detect via useAutoModuleNav).
 *
 * Permissions: usa 'oficina_auto_module' subscription check feita no
 * Controller (padrão UltimatePOS legacy).
 *
 * @see Modules/Repair/Resources/menus/topnav.php (pattern referência)
 * @see memory/decisions/0137-modules-oficinaauto-qualificada.md
 */

return [
    'label' => 'Oficina Auto',
    'icon'  => 'Wrench',
    'items' => [
        ['label' => 'Pátio',              'href' => '/oficina-auto/ordens-servico/board', 'icon' => 'KanbanSquare'],
        ['label' => 'Ordens de serviço',  'href' => '/oficina-auto/ordens-servico',   'icon' => 'ClipboardList'],
        ['label' => 'Aprovações',         'href' => '/oficina-auto/aprovacoes',       'icon' => 'CheckSquare'],
        ['label' => 'Agenda',             'href' => '/oficina-auto/agenda',           'icon' => 'CalendarRange'],
        ['label' => 'Veículos',           'href' => '/oficina-auto/veiculos',         'icon' => 'Truck'],
    ],
];

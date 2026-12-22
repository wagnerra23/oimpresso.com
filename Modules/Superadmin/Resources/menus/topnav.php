<?php

/*
|--------------------------------------------------------------------------
| TopNav declarativo — Superadmin
|--------------------------------------------------------------------------
| Lido pelo LegacyMenuAdapter::buildTopNavs() e exposto em
| `shell.topnavs.Superadmin` via Inertia.
|
| Permissão: `superadmin` (middleware Spatie já ativo nas rotas).
|
| Auditoria 2026-11-05 (eixo 5 §5): o painel `/superadmin` e as Páginas do site
| (`/superadmin/frontend-pages`) eram telas do grupo sem item aqui. Entraram.
| 2026-12-22 ([W]): Páginas do site saiu do menu (repetia o CMS, sem nenhuma página
| cadastrada). A tela segue no endereço direto.
| `/all-subscriptions` NÃO entra: é endpoint DataTables (JSON), não tela.
*/

return [
    'label' => 'Superadmin',
    'icon'  => 'ShieldCheck',
    'items' => [
        ['label' => 'Painel',       'href' => '/superadmin',          'icon' => 'LayoutDashboard', 'can' => 'superadmin'],
        ['label' => 'Usuário 360°', 'href' => '/superadmin/usuarios', 'icon' => 'UserSearch', 'can' => 'superadmin'],
        ['label' => 'Clientes',     'href' => '/superadmin/business', 'icon' => 'Building2',  'can' => 'superadmin'],
        ['label' => 'Assinaturas',  'href' => '/superadmin/superadmin-subscription', 'icon' => 'ReceiptText', 'can' => 'superadmin'],
        ['label' => 'Pacotes',      'href' => '/superadmin/packages', 'icon' => 'Package',    'can' => 'superadmin'],
        ['label' => 'Comunicador',  'href' => '/superadmin/communicator', 'icon' => 'MessagesSquare', 'can' => 'superadmin'],
        ['label' => 'Chamados',     'href' => '/voz-do-cliente',       'icon' => 'MessageSquare', 'can' => 'superadmin'],
        ['label' => 'Configurações','href' => '/superadmin/settings', 'icon' => 'Settings',   'can' => 'superadmin'],
        ['label' => 'Módulos',      'href' => '/modulos',             'icon' => 'Wrench',     'can' => 'superadmin'],
        ['label' => 'Backup',       'href' => '/backup',              'icon' => 'Archive',    'can' => 'superadmin'],
    ],
];

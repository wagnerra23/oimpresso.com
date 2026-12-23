<?php

/**
 * TopNav declarativo do Forja.
 *
 * Lido pelo LegacyMenuAdapter::buildTopNavs() e exposto em
 * `shell.topnavs.Forja` via Inertia.
 *
 * Permissions herdadas do Copiloto (nao renomeadas — mesmo padrao TeamMcp).
 *
 * ONDA 11 (2026-09-02) — os 8 itens antigos apontavam TODOS pra /project-mgmt/*,
 * e as 7 telas por tras deles foram revogadas (ADR 0367 D1 + PARIDADE §11). Este
 * arquivo era a superficie de navegacao VIVA que ainda as alcancava: o §11 listava
 * rotas, testes e SCOPE, mas nao ele.
 *
 * ⚠️ As abas que a tela mostra são os `ghosts` do item "Chamados"
 * (Modules/VozDoCliente/Http/Controllers/DataController.php, ADR 0507). Esta lista é uma
 * SEGUNDA declaração, espelho de config/core_topnavs.php: ao mexer, conferir as três.
 */

return [
    'label' => 'Chamados',
    'icon'  => 'KanbanSquare',
    'items' => [
        ['label' => 'Aprovar',      'href' => '/forja/aprovacoes',    'icon' => 'Gavel',     'can' => 'jana.mcp.usage.all'],
        ['label' => 'Em andamento', 'href' => '/forja/trabalho',      'icon' => 'ListTodo',  'can' => 'jana.mcp.usage.all'],
        ['label' => 'Concluídos',   'href' => '/forja/changelog',     'icon' => 'History',   'can' => 'jana.mcp.usage.all'],
        ['label' => 'Planejamento', 'href' => '/forja/roadmap-gantt', 'icon' => 'GanttChart','can' => 'jana.mcp.tasks.read'],
        ['label' => 'Técnico',      'href' => '/forja/saude',         'icon' => 'Wrench',    'can' => 'superadmin'],
    ],
];

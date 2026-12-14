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
 * A lista abaixo espelha os 6 destinos que a Onda 2 fixou no header do cockpit.
 * ⚠️ FONTE CANONICA da ordem e dos rotulos = `FORJA_TABS` em
 * Modules/Forja/Resources/js/Pages/team-mcp/Forja/_components/ForjaHub.tsx.
 * Nao ha como derivar PHP de TS aqui, entao esta e uma SEGUNDA declaracao: se
 * divergir, quem manda e o ForjaHub — conferir os dois ao mexer em qualquer um.
 */

return [
    'label' => 'Forja',
    'icon'  => 'KanbanSquare',
    'items' => [
        // 2026-12-12 · ADR 0496 — só o motor e a mesa (espelha config/core_topnavs.php).
        ['label' => 'Decisoes do dia', 'href' => '/forja/motor',      'icon' => 'Target'],
        ['label' => 'Aprovacoes',      'href' => '/forja/aprovacoes', 'icon' => 'Gavel', 'can' => 'jana.mcp.usage.all'],
    ],
];

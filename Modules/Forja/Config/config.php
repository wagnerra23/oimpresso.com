<?php

return [
    'name'           => 'Forja',
    'module_version' => '0.1',

    /*
    | Project default — quando o BoardController não recebe filtro `project=`,
    | usa este `key` (lookup em mcp_jira_projects). Wagner trabalha
    | majoritariamente no projeto COPI (Copiloto). Mude pra null pra mostrar
    | tasks de todos os projetos.
    */
    'default_project_key' => env('PROJECTMGMT_DEFAULT_PROJECT', 'COPI'),

    /*
    | Workflow default exibido nas colunas do Kanban. ADR 0070 define ENUM
    | em mcp_tasks.status; este array controla a ORDEM e quais colunas
    | aparecem (cancelled é oculto por default — filtra-se no Backlog).
    */
    'kanban_columns' => [
        'backlog',
        'todo',
        'doing',
        'review',
        'done',
    ],

    /*
    | Motor de decisão (ADR 0496) — fase 1, ciclo do caixa. Números de partida
    | marcados como estimativa no desenho; ajustáveis aqui sem deploy de código.
    */
    'motor' => [
        'controle_percent'      => 10,     // % dos casos que o motor NÃO trata (grupo de controle)
        'limiar_minimo'         => 2000.0, // aviso na hora: o maior entre este valor...
        'limiar_percent'        => 0.03,   // ...e 3% do faturamento dos últimos 30 dias
        'max_imediatos_dia'     => 2,
        'top_resumo'            => 3,
        'expira_dias'           => 7,      // proposta sem decisão vira `expirada`
        'janela_resultado_dias' => 14,     // quando medir se a cobrança rendeu
        'sucesso_min_percent'   => 0.5,    // rendeu = recuperou ao menos metade do valor em jogo
        'minutos_cobranca'      => 3,      // minutos do dono para aprovar uma cobrança
        'risco_cobranca'        => 0.1,
    ],
];

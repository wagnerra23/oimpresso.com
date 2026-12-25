<?php

return [
    'name' => 'Connector',
    'module_version' => '2.0',
    'pid' => 9,

    // Credenciais do programa instalado nos clientes (WR Server e Registro do OfficeImpresso Offline).
    'desktop_client_ids' => [39, 107],

    // Usuários centrais da WR que o desktop Delphi usa para gravar em vários
    // negócios (medido 2026-10-01 em licenca_log + oauth_access_tokens: só
    // user_id=1). Usado pelo guard de salvar-equipamento/{business_id}.
    // Sem env(): fora de config/ o Larastan barra (null com config:cache).
    'delphi_master_user_ids' => [1],

    // Chamadas por minuto somadas de todas as pessoas da empresa. 0 = sem esse limite.
    'por_minuto_empresa' => (int) env('CONNECTOR_POR_MINUTO_EMPRESA', 0),
];

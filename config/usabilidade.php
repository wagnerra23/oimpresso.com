<?php

/*
|--------------------------------------------------------------------------
| Usabilidade — medição do uso real das tarefas principais
|--------------------------------------------------------------------------
|
| Coleta no navegador (resources/js/Lib/usabilidade/coletor.ts) → POST
| /usabilidade/eventos → tabela `usabilidade_eventos` → `usabilidade:relatorio`.
| Alimenta as dimensões de uso real do screen-grade (speed_to_task,
| error_recovery…), que hoje ficam fora da nota por falta de medição.
| Relatório: memory/requisitos/_DesignSystem/USABILIDADE-POR-TAREFA.md §9.
|
| ZERO dado pessoal: só contagens, tempos, nome de tela e de tarefa, papel e um
| hash de sessão que troca todo dia. Nada digitado sai do navegador.
|
*/

return [

    'telemetria' => [
        // Chave geral. false = a coleta nem carrega no navegador (o chunk JS não
        // é baixado) e o endpoint descarta o que chegar sem gravar nada.
        'ligada' => (bool) env('USABILIDADE_TELEMETRIA_LIGADA', true),

        // Limites do lote aceito pelo endpoint (validação estrita).
        'max_eventos_por_lote' => 50,
        'max_bytes_lote' => 16384,

        // Tempo máximo aceito por tentativa (1 h). Acima disso é aba esquecida.
        'max_duracao_ms' => 3_600_000,
    ],

    /*
    | Tarefas medidas → telas (componente Inertia) onde cada uma acontece.
    | Fonte única da lista de telas: o navegador recebe este mapa pelo share do
    | Inertia e o endpoint recusa tarefa/tela fora dele. As regras de início e
    | fim de cada tarefa ficam em resources/js/Lib/usabilidade/tarefas.ts.
    */
    'tarefas' => [
        'venda_balcao'   => ['Sells/Create', 'Sells/CreateV3'],
        'cliente_novo'   => ['Cliente/Create'],
        'receber_titulo' => ['Financeiro/Unificado/Index'],
        'os_oficina'     => ['OficinaAuto/ServiceOrders/Create'],
    ],

];

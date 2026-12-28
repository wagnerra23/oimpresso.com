<?php

declare(strict_types=1);

/**
 * Retenção de dados — Módulo Spreadsheet. Arquivo único (até 2026-12-22 havia também um
 * `retention.spreadsheet.php`, que divergia deste e foi removido).
 *
 * O que este arquivo É: a declaração, para auditoria LGPD, de por quanto tempo as planilhas
 * ficam guardadas e por quê. O que ele NÃO é: configuração de máquina. Nenhum código lê
 * este arquivo — o provider do módulo só carrega `config.php`, não há job, comando nem
 * agendamento de purge, e não é para haver: num ERP não se apaga PII por prazo; o controle é
 * por permissão de acesso (decisão [W], lápide §5 2026-07-27 em `memory/proibicoes.md`).
 *
 * Tabelas:
 * - `sheet_spreadsheets`: nome + conteúdo da planilha (`sheet_data`). O conteúdo das células é
 *   texto livre do usuário e pode conter PII (lista de contatos, CPF/CNPJ); não há como
 *   detectar isso automaticamente.
 * - `sheet_spreadsheet_shares`: com quem a planilha foi compartilhada (usuário, função ou
 *   tarefa). Some junto com a planilha (FK `sheet_spreadsheet_id` em cascata).
 *
 * Isolamento por empresa (ADR 0093): como não há job, este arquivo não promete escopo de purge.
 * Quem garante `business_id` nas consultas é o código do módulo (Entities, controller e service);
 * veja lá, e o baseline `governance/multi-tenant-scope-baseline.json`, em vez de confiar aqui.
 *
 * Exclusão hoje: só pelo usuário, na tela (botão excluir da planilha).
 *
 * @see memory/decisions/0093-multi-tenant-isolation-tier-0.md
 */

return [
    /*
    |--------------------------------------------------------------------------
    | Prazo mínimo de guarda por tabela (em DIAS)
    |--------------------------------------------------------------------------
    | 1825 dias = 5 anos, janela fiscal brasileira (CTN Art. 173): a planilha
    | pode servir de evidência operacional ou contábil. Depois disso ela também
    | não é apagada automaticamente — este número é o piso, não um gatilho.
    */
    'tabelas' => [
        'sheet_spreadsheets'       => 1825,
        'sheet_spreadsheet_shares' => 1825,
    ],

    /*
    |--------------------------------------------------------------------------
    | Estratégia
    |--------------------------------------------------------------------------
    | 'preservar': nada é apagado nem anonimizado por prazo. Pedido do titular
    | (LGPD Art. 18) é atendido caso a caso, por quem tem acesso à planilha.
    */
    'strategy' => 'preservar',
];

<?php

declare(strict_types=1);

/**
 * Config canônica do módulo Sells (UltimatePOS core, não Laravel module).
 *
 * Onda 2.5 — feature flags pra integração progressiva Jana Copiloto real
 * no painel ✦ IA do drawer SaleSheet (POST /sells/{id}/ai-ask).
 *
 * Refs:
 *  - ADR 0035 Stack-alvo IA (gpt-4o-mini Brain A)
 *  - Modules/Jana/Ai/Agents/SaleInsightAgent.php
 *  - app/Http/Controllers/SellController.php::aiAsk
 *  - memory/requisitos/_DesignSystem/RUNBOOK-onda-cowork.md
 */
return [
    'ai' => [
        /*
         * Feature flag: tenta SaleInsightAgent (laravel/ai gpt-4o-mini) primeiro,
         * com fallback automático pro stub determinístico on error/timeout.
         *
         * Default: false (canary controlado). Wagner ativa via .env quando
         * OPENAI_API_KEY estiver configurada e quiser canary biz=1.
         *
         * Toggle prod:
         *   SELLS_AI_USE_JANA_REAL=true em .env Hostinger
         *
         * Toggle dev:
         *   php artisan config:cache && tinker → config(['sells.ai.use_jana_real'=>true])
         *
         * Pest: sempre false (determinístico) salvo override explícito por test.
         */
        'use_jana_real' => env('SELLS_AI_USE_JANA_REAL', false),

        /*
         * Modelo padrão pra SaleInsightAgent. Override só pra A/B test.
         * Default Brain A barato (gpt-4o-mini ~$0.0003/call).
         * Brain B (gpt-4o) sob demanda — ~10x mais caro, só pra suggest crítico.
         */
        'model' => env('SELLS_AI_MODEL', 'gpt-6-luna'),

        /*
         * Timeout em segundos pra cada chamada. laravel/ai default 60s,
         * mas pro drawer (UX síncrono) queremos resposta <8s ou fallback.
         */
        'timeout_seconds' => (int) env('SELLS_AI_TIMEOUT', 8),
    ],

    /*
     * UC-VALC-03 — sem a permissão de editar preço ou desconto, o servidor recusa vender abaixo da tabela.
     * Desligada por padrão: a tela da venda direta deixa mudar o preço sem a permissão, então ligar muda o
     * dia a dia de quem vende. Desligada, o log `venda.alcada.seria_recusada` conta quantas seriam recusadas.
     * Ligar é decisão do Wagner, depois de medir e ajustar os perfis.
     */
    'alcada_preco_no_servidor' => (bool) env('VENDA_ALCADA_PRECO_NO_SERVIDOR', false),

    /*
     * Onda 8 do roteiro Devolução V3.2 (Vendas › consignação). Desligada por padrão.
     * Ligada: tela Vendas › Consignações (remessa ao revendedor e acerto), o filtro "Consignação" em
     * Nova devolução e o acerto (o vendido vira venda; o que volta entra no estoque).
     * Cada loja também liga a dela em Regras da loja, sem mexer no servidor (UC-VLOJ-812).
     * `VENDAS_CONSIGNACAO_BIZ=1,7` liga só essas empresas (lista vazia = todas). Ligar para todas as
     * empresas é a decisão 8 do roteiro (Wagner).
     */
    'consignacao' => [
        'ligada' => (bool) env('VENDAS_CONSIGNACAO', false),
        'business_ids' => array_values(array_filter(array_map(
            'intval',
            explode(',', (string) env('VENDAS_CONSIGNACAO_BIZ', ''))
        ))),
    ],

    /*
     * Onda 9 do roteiro Devolução V3.2 ("Não é devolução?"). Desligada por padrão.
     * Ligada: Nova devolução (venda) e o registro da devolução de compra mostram o painel de desvios —
     * garantia com troca de peça e as remessas e retornos (conserto, industrialização, demonstração,
     * comodato/locação, consignação com nota), com os CFOPs e o caminho para o processo certo. Só
     * informa: não grava, não mexe em estoque nem em valor (App\Domain\Devolucao\Services\DesviosDaDevolucao).
     * `DEVOLUCAO_DESVIOS_BIZ=1,7` liga só essas empresas (lista vazia = todas). Ligar para todas as
     * empresas é a decisão 8 do roteiro (Wagner).
     */
    'devolucao_desvios' => [
        'ligada' => (bool) env('DEVOLUCAO_DESVIOS', false),
        'business_ids' => array_values(array_filter(array_map(
            'intval',
            explode(',', (string) env('DEVOLUCAO_DESVIOS_BIZ', ''))
        ))),
    ],

    'comissao' => [
        /*
         * US-COMM-015 — comissão por regra (vendedor/produto/categoria, % ou valor; papel
         * vendedor ou técnico da OS). Desligada: GET /sells/{id}/comissao-por-regra dá 404 e
         * nada muda. Ligar é decisão [W] (regra mestre de valor).
         */
        'por_regra' => env('SELLS_COMISSAO_POR_REGRA', false),
    ],

    'cupom' => [
        /*
         * US-SELL-076 — cupom por código no caixa. Desligado: POST /sells/cupom dá 404 e nada
         * muda. Ligar é decisão [W] (regra mestre de valor).
         */
        'ativo' => env('SELLS_CUPOM', false),
    ],

    'resgate_pontos' => [
        /*
         * US-SELL-079 — resgate de pontos de fidelidade no caixa React (Sells/Create). Desligado
         * por padrão: ligado, a tela mostra o resgate quando a empresa tem os pontos ligados
         * (business.enable_rp). A conferência no servidor vale sempre, ligado ou não.
         */
        'enabled' => (bool) env('SELLS_RESGATE_PONTOS_ENABLED', false),
    ],

    'import' => [
        /*
         * Importação de vendas por planilha (`/import-sales`) — decisão D2 de [W] (2026-10-02):
         * até este número de linhas de dados importa na hora; acima vai para a fila
         * `sales-import` (App\Jobs\ImportarVendasJob), com progresso na tela.
         * 0 = toda importação vai para a fila.
         */
        'limite_sincrono' => (int) env('SELLS_IMPORT_LIMITE_SINCRONO', 200),
    ],

    'tef' => [
        /*
         * Maquininha integrada ao caixa (US-SELL-075). Default OFF.
         * Camada independente da adquirente: o driver vem de SELLS_TEF_DRIVER (hoje só
         * `simulador`, para homologação). O driver real depende da escolha do integrador
         * e do contrato, decisão [W] registrada em memory/requisitos/Sells/BRIEFING.md.
         * SELLS_TEF_BIZ = lista de empresas (vazia = todas, se ligado).
         */
        'enabled' => env('SELLS_TEF_ENABLED', false),
        'business_ids' => array_values(array_filter(array_map(
            'intval',
            explode(',', (string) env('SELLS_TEF_BIZ', ''))
        ))),
        'driver' => env('SELLS_TEF_DRIVER', 'simulador'),
    ],

    'offline' => [
        /*
         * Venda sem internet no caixa (US-SELL-054). Default OFF.
         * Ligado, o caixa grava a venda numa fila do navegador quando a rede cai e
         * reenvia ao voltar, com uma chave por venda (`offline_uuid`); o servidor
         * reconhece a chave e não grava a mesma venda duas vezes (App\Services\Sells\VendaOffline).
         * `SELLS_OFFLINE_BIZ` = lista de empresas (vazia = todas, se ligado).
         */
        'enabled' => env('SELLS_OFFLINE_ENABLED', false),
        'business_ids' => array_values(array_filter(array_map(
            'intval',
            explode(',', (string) env('SELLS_OFFLINE_BIZ', ''))
        ))),
    ],

    /*
     * US-SELL-074 — o cliente aprova o orçamento da venda comum por um link com validade.
     * Default false: rota do vendedor responde 404 e nenhum link nasce até [W] ligar.
     * Toggle: SELLS_ORCAMENTO_ACEITE_LINK=true no .env.
     */
    'orcamento_aceite' => [
        'enabled' => (bool) env('SELLS_ORCAMENTO_ACEITE_LINK', false),
        'dias_validade' => (int) env('SELLS_ORCAMENTO_ACEITE_DIAS', 7),
    ],
];

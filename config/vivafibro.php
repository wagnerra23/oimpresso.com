<?php

/*
 * VivaFibro — a plataforma que a WR Sistemas vende às associações (PR C1 · ADR 0471).
 *
 * FONTE ÚNICA dos planos aprovados por [W] em 2026-12-02. Nenhum preço, faixa, prazo de teste
 * ou regra de ciclo mora fora deste arquivo: o cadastro, a cobrança recorrente e a tela de
 * planos leem daqui. Mudou o preço? Muda aqui (com decisão de [W]) e em nenhum outro lugar.
 *
 * Valores em reais inteiros por mês, um por faixa de associados ativos (`faixas`).
 */
return [
    'planos' => [
        'associacao' => [
            'nome' => 'Associação',
            'mensal' => [79, 139, 219],
        ],
        'premium' => [
            'nome' => 'Associação Premium',
            'mensal' => [199, 279, 399],
        ],
    ],

    // Associados ativos: até 50, até 200, até 500. Acima do último, sob consulta.
    'faixas' => [50, 200, 500],

    // Anual = 10 mensalidades. Sem fidelidade: cancela quando quiser, sem multa.
    'ciclos' => ['mensal' => 1, 'anual' => 10],
    'fidelidade_meses' => 0,

    // Teste grátis, sem cartão.
    'trial_dias' => 30,

    // Formas de cobrança aceitas (PaymentGateway). Cartão não entra: nada de dado de cartão.
    'formas_pagamento' => ['pix', 'boleto'],

    // Empresa que VENDE (WR Sistemas / rede): onde moram as fichas das associações, os planos
    // e as assinaturas do RecurringBilling. 0 = não configurado: o cadastro público recusa.
    'empresa_vendedora' => (int) env('VIVAFIBRO_EMPRESA_VENDEDORA', 0),

    // Serviço da NFS-e emitida a cada pagamento (Modules/NFSe). Código da LC 116 do licenciamento
    // de programa; a alíquota vem da configuração fiscal da empresa vendedora.
    'nfse' => [
        'item_lista_servico' => '1.05',
        'descricao' => 'Licenciamento de uso da plataforma VivaFibro',
    ],

    // Documentos aceitos na adesão. A versão vigente vem SÓ daqui. Mudou o texto? Suba a versão:
    // o aceite anterior continua gravado (com a versão dele) e o novo aceite é pedido.
    'documentos' => [
        'termos' => ['titulo' => 'Termos de uso', 'versao' => '2026-12-02', 'arquivo' => 'termos-de-uso.md'],
        'privacidade' => ['titulo' => 'Política de privacidade', 'versao' => '2026-12-02', 'arquivo' => 'politica-de-privacidade.md'],
        'operador' => ['titulo' => 'Contrato de operador de dados', 'versao' => '2026-12-02', 'arquivo' => 'contrato-operador-de-dados.md'],
    ],
    // Relatório de impacto à proteção de dados: publicado, não aceito.
    'ripd' => ['titulo' => 'Relatório de impacto (RIPD)', 'versao' => '2026-12-02', 'arquivo' => 'ripd.md'],
];

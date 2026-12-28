<?php

return [
    'module_label' => 'Financeiro',
    'cashflow_label' => 'Fluxo de Caixa',
    'dre_label' => 'DRE', // Wagner 2026-05-20 PR C — split em duas entradas sidebar (DRE dedicado + Relatórios legado).
    'relatorios_label' => 'Relatórios', // Onda PR C (2026-05-20) — entrada separada pra `/financeiro/relatorios` legado (fluxo+resumo).
    'boletos_label' => 'Gateway de Pagamento', // mantido pra back-compat menu legacy
    'cobranca_label' => 'Cobrança',

    // Permissões
    'permissao_acesso' => 'Financeiro: acesso ao módulo',
    'permissao_dashboard_view' => 'Financeiro: ver dashboard unificado',
    'permissao_contas_receber_view' => 'Financeiro: ver contas a receber',
    'permissao_contas_receber_create' => 'Financeiro: criar contas a receber',
    'permissao_contas_receber_baixar' => 'Financeiro: baixar contas a receber',
    'permissao_contas_pagar_view' => 'Financeiro: ver contas a pagar',
    'permissao_contas_pagar_create' => 'Financeiro: criar contas a pagar',
    'permissao_lancamentos_create' => 'Financeiro: criar lançamentos no caixa',
    'permissao_contas_pagar_pagar' => 'Financeiro: pagar contas a pagar',
    'permissao_cobranca_cancelar' => 'Financeiro: cancelar cobrança no banco (boleto e Pix)',
    'permissao_contas_pagar_pagar_banco' => 'Financeiro: pagar contas pelo banco (boleto e Pix)',
    'permissao_titulo_aprovar' => 'Financeiro: aprovar/rejeitar títulos pendentes (workflow)',
    'permissao_titulo_agrupar' => 'Financeiro: agrupar parcelas do mesmo cliente (ex.: venda + devolução) — quem baixa contas a receber já agrupa',
    'permissao_juros_dispensar' => 'Financeiro: dispensar multa e juros ao receber parcela vencida e dar desconto na renegociação',
    'permissao_caixa_view' => 'Financeiro: ver caixa e fluxo',
    'permissao_contas_bancarias_manage' => 'Financeiro: gerenciar contas bancárias',
    'permissao_conciliacao_manage' => 'Financeiro: conciliação bancária',
    'permissao_relatorios_view' => 'Financeiro: ver relatórios',
    'permissao_relatorios_share' => 'Financeiro: compartilhar relatórios (link público)',
    'permissao_extrato_view' => 'Financeiro: ver extrato bancário sincronizado da API',
    'permissao_advisor_grant' => 'Financeiro: conceder acesso ao contador parceiro (Portal Advisor)',

    // Menu
    'menu' => [
        'dashboard' => 'Visão geral',
        'contas_receber' => 'Contas a Receber',
        'contas_pagar' => 'Contas a Pagar',
        'caixa' => 'Caixa',
        'contas_bancarias' => 'Contas bancárias',
        'categorias' => 'Categorias',
        'conciliacao' => 'Conciliação',
        'relatorios' => 'Relatórios',
    ],

    // Categorias
    'categorias' => [
        'titulo' => 'Categorias',
        'subtitulo' => 'Tags livres pra organizar lançamentos e relatórios. Complementam o plano de contas.',
        'nova' => 'Nova categoria',
        'editar' => 'Editar categoria',
        'nome' => 'Nome',
        'cor' => 'Cor',
        'plano_conta' => 'Plano de contas (opcional)',
        'tipo' => 'Tipo',
        'tipos' => [
            'receita' => 'Receita',
            'despesa' => 'Despesa',
            'ambos' => 'Ambos',
        ],
        'ativo' => 'Ativa',
        'inativa' => 'Inativa',
        'ativar' => 'Ativar',
        'inativar' => 'Inativar',
        'excluir' => 'Excluir',
        'salvar' => 'Salvar',
        'cancelar' => 'Cancelar',
        'sem_categoria' => 'Nenhuma categoria cadastrada ainda.',
        'confirma_exclusao' => 'Tem certeza? A categoria será removida (soft delete).',
        'sem_plano' => 'Sem vínculo',
    ],
];

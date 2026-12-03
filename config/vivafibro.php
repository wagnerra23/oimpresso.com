<?php

/*
 * VivaFibro — a plataforma que a WR Sistemas vende às associações (PR C1 · ADR 0476).
 *
 * FONTE ÚNICA dos planos aprovados por [W] em 2026-12-02. Nenhum preço, faixa, prazo de teste
 * ou regra de ciclo mora em código ou tela: o cadastro, a cobrança recorrente, a home do
 * vivafibro.com.br e a tela de planos leem daqui. Preço muda em config/vivafibro.php (com decisão
 * de [W]); os testes-trava C1-04 (VivaFibroVendaContratoTest) e UC-DOSSIE-02 (CobrancaVivaFibroTest)
 * repetem a tabela de propósito e precisam ser atualizados juntos.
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

    // Limite de associados ativos de cada faixa. Acima do último, sob consulta.
    'faixas' => [50, 200, 500],

    // Mensalidades cobradas por ciclo (o anual tem desconto). Sem fidelidade: cancela quando quiser,
    // sem multa — não há o que configurar.
    'ciclos' => ['mensal' => 1, 'anual' => 10],

    // Teste grátis, sem cartão.
    'trial_dias' => 30,

    // Carência depois do vencimento (e do fim do teste) antes do só leitura: a fatura nasce no dia do
    // vencimento e o boleto leva até 3 dias úteis para compensar. Decisão PROVISÓRIA (ADR 0476 D3) — [W] revisa.
    'carencia_dias' => 5,

    // Quantos dias antes de cada vencimento o vivafibro:ciclo confere a faixa (o próximo ciclo sai na faixa nova).
    'antecedencia_faixa_dias' => 3,

    // Empresa que VENDE (WR Sistemas / rede): onde moram as fichas das associações, os planos
    // e as assinaturas do RecurringBilling. 0 = não configurado: o cadastro público recusa.
    'empresa_vendedora' => (int) env('VIVAFIBRO_EMPRESA_VENDEDORA', 0),

    // Serviço da NFS-e emitida a cada pagamento (Modules/NFSe). Código da LC 116 do licenciamento
    // de programa; a alíquota vem da configuração fiscal da empresa vendedora.
    'nfse' => [
        'item_lista_servico' => '1.05',
        'descricao' => 'Licenciamento de uso da plataforma VivaFibro',
    ],

    // Documentos aceitos na adesão. A versão vigente vem SÓ daqui. Mudou o texto? Suba a versão: o aceite
    // anterior continua gravado (com a versão dele) e o cadastro novo aceita a versão nova. Pedir novo
    // aceite a quem já é cliente ainda não existe.
    'documentos' => [
        'termos' => ['titulo' => 'Termos de uso', 'versao' => '2026-12-03', 'arquivo' => 'termos-de-uso.md'],
        'privacidade' => ['titulo' => 'Política de privacidade', 'versao' => '2026-12-03', 'arquivo' => 'politica-de-privacidade.md'],
        'operador' => ['titulo' => 'Contrato de operador de dados', 'versao' => '2026-12-03', 'arquivo' => 'contrato-operador-de-dados.md'],
    ],
    // Relatório de impacto à proteção de dados: publicado, não aceito.
    'ripd' => ['titulo' => 'Relatório de impacto (RIPD)', 'versao' => '2026-12-03', 'arquivo' => 'ripd.md'],
];

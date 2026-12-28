<?php

/*
 * Parâmetros do Modules/Captacao (ADR 0452).
 *
 * Nada aqui liga o módulo para empresa alguma: habilitação é SÓ pelo pacote
 * `captacao_module` do superadmin + permissão `captacao.access` do papel.
 */
return [
    'name' => 'Captacao',

    // D6 da ADR 0452: a quantos dias do prazo a prestação de contas entra em alerta.
    'alerta_prestacao_contas_dias' => 30,

    // US-CAPT-005 (D7, onda 5): aporte em dinheiro vira título a receber no Financeiro, pela porta
    // CriaTituloAReceber. Ligado por [W] em 2026-12-02; desligar é trocar este literal. Sem env() aqui: o
    // Larastan recusa env() fora de config/ da raiz (noEnvCallsOutsideOfConfig).
    'titulo_no_financeiro' => true,

    // ADR 0504 D4: robô que lê as páginas oficiais de editais todo dia e põe os editais novos na fila
    // de aprovação. Ligado por escolha do [W] em 2026-12-18 ("Robô com a Jana"). Sem página
    // cadastrada não faz nada; página cujo texto não mudou não chama a IA. provider/model nulos =
    // padrão do laravel/ai (ADR 0035). O conteúdo enviado é página pública, sem dado pessoal.
    /* Funções que cada associação liga em Captação › Gestão. Nascem desligadas. */
    'funcoes' => [
        'remanejar' => ['grupo' => 'Projeto', 'rotulo' => 'Remanejar valor entre itens', 'ajuda' => 'Um pede e outra pessoa aprova. O total do projeto não muda e o histórico fica guardado.'],
        'rateio' => ['grupo' => 'Projeto', 'rotulo' => 'Ratear uma despesa entre projetos', 'ajuda' => 'Uma nota paga por dois ou mais projetos, com as partes somando o total.'],
        'frequencia' => ['grupo' => 'Projeto', 'rotulo' => 'Frequência por oficina e por meta', 'ajuda' => 'Lista de quem veio, ligada à meta do plano de trabalho.'],
        'conta_propria' => ['grupo' => 'Projeto', 'rotulo' => 'Conta bancária só do projeto', 'ajuda' => 'Guarda a conta de cada projeto e avisa quando o dinheiro entrou em outra.'],
        'ia_projeto' => ['grupo' => 'Inteligência artificial', 'rotulo' => 'Rascunho do projeto', 'ajuda' => 'Escreve o rascunho de uma parte com o que está no cadastro. Nada é gravado: a diretoria revisa e copia. Usa o limite de respostas da empresa.'],
    ],

    // Só estes recebem o que a associação escreve (não usam o conteúdo para treino). Mesma lista da Clínica e do Jurídico.
    'ia' => ['provedores_sem_treino' => ['anthropic', 'openai']],

    'robo_editais' => [
        'ligado' => true,
        'provider' => null,
        'model' => null,
    ],
];

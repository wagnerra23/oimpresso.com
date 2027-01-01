<?php

/*
 * Regras de acesso que podem esconder dado ou encerrar o acesso de quem hoje usa. Nascem desligadas:
 * cada empresa liga as suas em Segurança, a plataforma liga por empresa em Superadmin, e aqui vale para
 * todas. Antes de ligar, rode `php artisan acesso:conferir` (só lê) e veja quem seria afetado.
 */
return [
    // Leituras de valores e cadastros pela API e pela tela inicial conferem a mesma permissão da tela.
    'conferir_leituras' => (bool) env('ACESSO_CONFERIR_LEITURAS', false),

    // Quem é de uma loja não abre nem grava lançamento de outra pelo número.
    'conferir_loja' => (bool) env('ACESSO_CONFERIR_LOJA', false),

    // A Jana responde só com o que quem pergunta vê nas telas.
    'conferir_jana' => (bool) env('ACESSO_CONFERIR_JANA', false),

    // Quem só vê as próprias vendas também só vê as próprias em Vendas por produto, Pagamentos de venda e Comissão por vendedor.
    'relatorios_so_as_proprias' => (bool) env('ACESSO_RELATORIOS_SO_AS_PROPRIAS', false),

    // Função mais ampla que a da própria pessoa só é dada, criada ou alterada em outra por um administrador.
    'conferir_funcao_de_terceiros' => (bool) env('ACESSO_CONFERIR_FUNCAO_DE_TERCEIROS', false),

    // Função que passa a juntar tarefas que convém separar (cadastrar fornecedor e pagar...) é recusada.
    'separar_tarefas' => (bool) env('ACESSO_SEPARAR_TAREFAS', false),

    // Empresa desativada encerra também a sessão e o acesso do aplicativo que já estavam abertos.
    'encerrar_empresa_desativada' => (bool) env('ACESSO_ENCERRAR_EMPRESA_DESATIVADA', false),

    // Trocar a senha encerra os outros aparelhos abertos da mesma pessoa, no sistema e no aplicativo.
    'encerrar_outros_ao_trocar_senha' => (bool) env('ACESSO_ENCERRAR_OUTROS_AO_TROCAR_SENHA', false),

    // Minutos que uma conta aberta pelo suporte fica aberta. 0 = sem prazo.
    'suporte_prazo_minutos' => (int) env('ACESSO_SUPORTE_PRAZO_MINUTOS', 0),

    // Módulo fora do plano da empresa não abre pelo endereço.
    'conferir_modulos_do_plano' => (bool) env('ACESSO_CONFERIR_MODULOS_DO_PLANO', false),

    // Conta em que dia cada pessoa usou cada área do sistema, para sugerir função mais enxuta.
    'contar_uso' => (bool) env('ACESSO_CONTAR_USO', false),

    // Limite de desconto e comissão da própria pessoa só um administrador aumenta.
    'proprio_limite' => (bool) env('ACESSO_PROPRIO_LIMITE', false),

    // Pessoa de contato com acesso, cadastro de associação e empresa criada pelo dossiê seguem a regra de senha nova.
    'senha_em_todo_cadastro' => (bool) env('ACESSO_SENHA_EM_TODO_CADASTRO', false),

    // O menu de RH e de mensagens só oferece a tela que a pessoa abre.
    'menu_segue_permissao' => (bool) env('ACESSO_MENU_SEGUE_PERMISSAO', false),

    // A equipe da clínica conta no limite de usuários do plano.
    'cota_na_equipe' => (bool) env('ACESSO_COTA_NA_EQUIPE', false),

    // O pacote não é salvo com um módulo sem aquele de que ele depende.
    'pacote_confere_dependencia' => (bool) env('ACESSO_PACOTE_CONFERE_DEPENDENCIA', false),

    // Página pública /situacao e o aviso de parada nas telas. Desligada, só a equipe da plataforma abre a página.
    'pagina_de_situacao' => (bool) env('ACESSO_PAGINA_DE_SITUACAO', false),

    // Quem tem conta em mais de uma empresa troca entre elas sem sair.
    'varias_empresas' => (bool) env('ACESSO_VARIAS_EMPRESAS', false),

    // Plano da empresa: aviso no menu do administrador, pedido de troca e somente leitura quando vence (ela
    // vê e exporta tudo, e volta a gravar ao pagar).
    'avisar_plano' => (bool) env('ACESSO_AVISAR_PLANO', false),
    'troca_de_plano' => (bool) env('ACESSO_TROCA_DE_PLANO', false),
    // O administrador da empresa cadastra os sistemas dela que recebem aviso (Segurança › Avisos a outros sistemas).
    'avisos_proprios' => (bool) env('ACESSO_AVISOS_PROPRIOS', false),

    'somente_leitura_vencido' => (bool) env('ACESSO_SOMENTE_LEITURA_VENCIDO', false),

    // Conector: chamadas por minuto somadas de todas as pessoas da empresa. 0 = sem esse limite.
    'conector_por_minuto_empresa' => (int) env('CONNECTOR_POR_MINUTO_EMPRESA', 0),

    // Fila: as empresas se revezam, em vez de tudo por ordem de chegada (UC-SITU-04).
    'fila_em_rodizio' => (bool) env('ACESSO_FILA_EM_RODIZIO', false),

    // Endereços (ou faixas) dos intermediários da hospedagem, separados por vírgula. Vazio: vale o
    // endereço da conexão.
    'proxies' => array_values(array_filter(array_map('trim', explode(',', (string) env('ACESSO_PROXIES', ''))))),

    // Meses que a auditoria fica no banco antes de ir para arquivo. 0 = fica sempre; o mínimo é 12.
    // Dias que os dados da empresa ficam depois do fim do contrato; 0 = sem prazo. Vencido, a plataforma pode marcar a exclusão.
    'guarda_apos_contrato_dias' => (int) env('ACESSO_GUARDA_APOS_CONTRATO_DIAS', 0),
    'guardar_auditoria_meses' => (int) env('ACESSO_GUARDAR_AUDITORIA_MESES', 0),

    // Menor versão do aplicativo que ainda entra; vazio aceita todas.
    'app_versao_minima' => (string) env('ACESSO_APP_VERSAO_MINIMA', ''),

    // Por quantos dias o histórico de entradas fica guardado.
    'guardar_entradas_dias' => (int) env('ACESSO_GUARDAR_ENTRADAS_DIAS', 365),

    // Onde fica a lista dos selos da auditoria, fora do banco. Vazio = storage/app/auditoria/testemunho.ndjson.
    'testemunho_da_auditoria' => env('ACESSO_TESTEMUNHO_DA_AUDITORIA'),
];

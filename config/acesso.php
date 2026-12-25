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

    // Função mais ampla que a da própria pessoa só é dada, criada ou alterada em outra por um administrador.
    'conferir_funcao_de_terceiros' => (bool) env('ACESSO_CONFERIR_FUNCAO_DE_TERCEIROS', false),

    // Empresa desativada encerra também a sessão e o acesso do aplicativo que já estavam abertos.
    'encerrar_empresa_desativada' => (bool) env('ACESSO_ENCERRAR_EMPRESA_DESATIVADA', false),

    // Trocar a senha encerra os outros aparelhos abertos da mesma pessoa, no sistema e no aplicativo.
    'encerrar_outros_ao_trocar_senha' => (bool) env('ACESSO_ENCERRAR_OUTROS_AO_TROCAR_SENHA', false),

    // Minutos que uma conta aberta pelo suporte fica aberta. 0 = sem prazo.
    'suporte_prazo_minutos' => (int) env('ACESSO_SUPORTE_PRAZO_MINUTOS', 0),

    // Módulo fora do plano da empresa não abre pelo endereço.
    'conferir_modulos_do_plano' => (bool) env('ACESSO_CONFERIR_MODULOS_DO_PLANO', false),

    // Quem tem conta em mais de uma empresa troca entre elas sem sair.
    'varias_empresas' => (bool) env('ACESSO_VARIAS_EMPRESAS', false),

    // Plano da empresa: aviso no menu do administrador, pedido de troca e somente leitura quando vence (ela
    // vê e exporta tudo, e volta a gravar ao pagar).
    'avisar_plano' => (bool) env('ACESSO_AVISAR_PLANO', false),
    'troca_de_plano' => (bool) env('ACESSO_TROCA_DE_PLANO', false),
    'somente_leitura_vencido' => (bool) env('ACESSO_SOMENTE_LEITURA_VENCIDO', false),

    // Endereços (ou faixas) dos intermediários da hospedagem, separados por vírgula. Vazio: vale o
    // endereço da conexão.
    'proxies' => array_values(array_filter(array_map('trim', explode(',', (string) env('ACESSO_PROXIES', ''))))),

    // Meses que a auditoria fica no banco antes de ir para arquivo. 0 = fica sempre; o mínimo é 12.
    'guardar_auditoria_meses' => (int) env('ACESSO_GUARDAR_AUDITORIA_MESES', 0),

    // Menor versão do aplicativo que ainda entra; vazio aceita todas.
    'app_versao_minima' => (string) env('ACESSO_APP_VERSAO_MINIMA', ''),

    // Por quantos dias o histórico de entradas fica guardado.
    'guardar_entradas_dias' => (int) env('ACESSO_GUARDAR_ENTRADAS_DIAS', 365),
];

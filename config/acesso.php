<?php

/*
 * Regras de acesso que podem esconder dado ou encerrar o acesso de quem hoje usa. Nascem desligadas:
 * antes de ligar, rode `php artisan acesso:conferir` (só lê) e veja quem seria afetado.
 */
return [
    // Leituras de valores e cadastros pela API e pela tela inicial conferem a mesma permissão da tela.
    'conferir_leituras' => (bool) env('ACESSO_CONFERIR_LEITURAS', false),

    // Função mais ampla que a da própria pessoa só é dada, criada ou alterada em outra por um administrador.
    'conferir_funcao_de_terceiros' => (bool) env('ACESSO_CONFERIR_FUNCAO_DE_TERCEIROS', false),

    // Empresa desativada encerra também a sessão e o acesso do aplicativo que já estavam abertos.
    'encerrar_empresa_desativada' => (bool) env('ACESSO_ENCERRAR_EMPRESA_DESATIVADA', false),

    // Trocar a senha encerra os outros aparelhos abertos da mesma pessoa, no sistema e no aplicativo.
    'encerrar_outros_ao_trocar_senha' => (bool) env('ACESSO_ENCERRAR_OUTROS_AO_TROCAR_SENHA', false),

    // Minutos que uma conta aberta pelo suporte fica aberta. 0 = sem prazo.
    'suporte_prazo_minutos' => (int) env('ACESSO_SUPORTE_PRAZO_MINUTOS', 0),

    // Endereços (ou faixas) dos intermediários da hospedagem, separados por vírgula. Vazio: vale o
    // endereço da conexão.
    'proxies' => array_values(array_filter(array_map('trim', explode(',', (string) env('ACESSO_PROXIES', ''))))),

    // Por quantos dias o histórico de entradas fica guardado.
    'guardar_entradas_dias' => (int) env('ACESSO_GUARDAR_ENTRADAS_DIAS', 365),
];

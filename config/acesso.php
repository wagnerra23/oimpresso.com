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
];

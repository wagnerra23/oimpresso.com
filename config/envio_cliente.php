<?php

/*
 * Trava do envio automático a cliente (decisão [W] 2026-12-23: "Não envie nada para cliente ainda.
 * Só teste para nossos números", "Inclui os antigos" e "Com as exceções").
 *
 * NASCE LIGADA. Ligada, o aviso que o SISTEMA manda sozinho a um cliente (WhatsApp, SMS e e-mail) só
 * sai para os destinos de `destinos_permitidos`; com a lista vazia, nenhum sai. Quem decide é
 * {@see \App\Services\Envio\TravaDeEnvioAoCliente}. Barrado não volta a sair quando a trava é
 * desligada: ou o registro do módulo fica como "não enviado", ou a janela do aviso já passou.
 *
 * Seguem saindo, por escolha do [W]: lembretes de saúde, perícia e prazos, e o link com PIN com que o
 * cliente da oficina aprova o orçamento. Também não passam pela trava: o que uma pessoa manda
 * (conversa do atendimento, botão de enviar), senha, código de acesso, nota fiscal e aviso a dono ou
 * funcionário. A lista ponto a ponto está em tests/Unit/Envio/PontosDeEnvioTest.php.
 *
 * Desligar: `ENVIO_CLIENTE_TRAVA=false` no servidor, ou trocar o padrão aqui.
 *
 * Os destinos são números e e-mails NOSSOS, separados por vírgula, e ficam só no ambiente do
 * servidor. O repositório é público: nunca escrever um deles aqui, em teste ou em PR.
 */
return [
    'trava_ligada' => (bool) env('ENVIO_CLIENTE_TRAVA', true),

    'destinos_permitidos' => array_values(array_filter(
        array_map('trim', explode(',', (string) env('ENVIO_CLIENTE_DESTINOS_PERMITIDOS', ''))),
        fn (string $d) => $d !== '',
    )),
];

<?php

/*
 * US-WA-333 — assistente virtual que responde o cliente no WhatsApp (o que dizer é do módulo do ramo).
 * Desligado por padrão: ligar em produção é decisão [W], e ainda pede a função da empresa, o canal escolhido e a
 * trava de envio a cliente (config/envio_cliente.php) liberada para o número.
 */

return [
    'enabled' => (bool) env('WHATSAPP_ROBO_ENABLED', false),

    /* Quem escreve em pedaços recebe uma resposta só. */
    'espera_segundos' => (int) env('WHATSAPP_ROBO_ESPERA', 6),

    /* Por conversa; depois disso, uma pessoa. */
    'respostas_por_dia' => (int) env('WHATSAPP_ROBO_RESPOSTAS_POR_DIA', 20),
];

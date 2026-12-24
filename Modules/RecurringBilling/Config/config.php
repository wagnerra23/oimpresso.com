<?php

return [
    'name' => 'RecurringBilling',
    'module_version' => '0.1.0',

    // US-RB-057: cobrança paga pelo PaymentGateway (origem_type=invoice) marca a fatura paga e
    // dispara InvoicePaid. Default OFF: ligar é decisão [W] (com a NF-e automática ligada, emite NF-e).
    'marcar_fatura_paga_por_cobranca' => env('RB_MARCAR_FATURA_PAGA_POR_COBRANCA', false),
    // US-RB-021: cobrança automática da fatura pelo Pix Automático do BCB (decisão [W] 2026-10-26).
    // Default OFF. Ligar é decisão [W] — mexe em valor (cobra o cliente).
    'cobrar_pix_automatico' => env('RB_COBRAR_PIX_AUTOMATICO', false),
    // US-RB-011 (reaberta [W] 2026-10-27): fatura paga no cartão guarda o TOKEN do cartão (nunca o
    // número) e liga à assinatura. Default OFF; não mexe em valor.
    'salvar_cartao' => env('RB_SALVAR_CARTAO', false),
    // US-RB-058: a fatura gerada vira título a receber no Financeiro (porta CriaTituloAReceber).
    // LIGADO por [W] em 2026-12-20 ("Ligar sim"), para a empresa de cobrança dar baixa na mensalidade.
    // Na empresa dona do SaaS nunca lança (lá a cobrança paga já vira PG-). Vale só para faturas
    // geradas daqui em diante (sem backfill). Desligar em emergência: RB_TITULO_NO_FINANCEIRO=false.
    'titulo_no_financeiro' => env('RB_TITULO_NO_FINANCEIRO', true),
    // US-RECURRINGBILLING-003: a fatura gera boleto pelo PaymentGateway (botão "Gerar boleto" na tela
    // Faturas). Default OFF: ligar é decisão [W] — mexe em valor (o banco registra a cobrança e cobra tarifa).
    'boleto_da_fatura' => env('RB_BOLETO_DA_FATURA', false),

    // O valor e o ciclo editados na assinatura vencem os do plano na fatura. Muda quanto se cobra de quem
    // tem os dois diferentes: liste com `rb:conferir-assinaturas` antes. Ligar é decisão [W].
    'fatura_usa_valor_da_assinatura' => env('RB_FATURA_USA_VALOR_DA_ASSINATURA', false),
];

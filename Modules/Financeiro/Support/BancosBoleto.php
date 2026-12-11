<?php

namespace Modules\Financeiro\Support;

/**
 * Bancos aceitos no cadastro de conta bancária (`fin_contas_bancarias.banco_codigo`).
 *
 * São os 21 bancos que a lib eduardokum/laravel-boleto sabe gerar. A lista morava em
 * `CnabDirectStrategy::BANCO_MAP`, a emissão antiga do Financeiro, removida em 2026-12-10:
 * `TituloService` não tinha chamador, `fin_boleto_remessas` tinha 0 linhas em produção e a
 * emissão viva é a do PaymentGateway (ADR 0456). Só a lista seguia em uso, pela tela e pela
 * validação do cadastro, e por isso ficou aqui. Mesmos códigos, mesma ordem.
 */
final class BancosBoleto
{
    public const CODIGOS = [
        '001', // Banco do Brasil
        '004', // Banco do Nordeste
        '033', // Santander
        '041', // Banrisul
        '077', // Inter
        '085', // Ailos
        '104', // Caixa
        '133', // Cresol
        '136', // Unicred
        '208', // BTG
        '224', // Fibra
        '237', // Bradesco
        '336', // C6
        '341', // Itaú
        '362', // HSBC
        '405', // Delbank
        '633', // Rendimento
        '643', // Pine
        '712', // Ourinvest
        '748', // Sicredi
        '756', // Sicoob (Bancoob)
    ];
}

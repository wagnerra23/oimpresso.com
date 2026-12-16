/**
 * UC-FBT-17 (pedido [W] 2026-12-11) — botões de documento no rodapé do título da Visão Unificada.
 *
 * "Gerar boleto" só aparece quando a forma prevista é boleto ou ainda não foi escolhida; Pix,
 * dinheiro e cartão não oferecem boleto. Boleto já emitido continua com "Copiar boleto".
 * "Recibo" só aparece depois que entrou pagamento.
 */
import { describe, it, expect } from 'vitest';
import {
  botaoBoleto,
  mostraRecibo,
  type TituloParaBotoes,
} from '@/Pages/Financeiro/Unificado/_lib/botoes-titulo';

const titulo = (extra: Partial<TituloParaBotoes> = {}): TituloParaBotoes => ({
  kind: 'receivable',
  status: 'aberto',
  forma_pagamento: null,
  tem_baixa_ativa: false,
  boleto: null,
  ...extra,
});

describe('UC-FBT-17 · Gerar boleto só para título de boleto', () => {
  it('forma boleto ou sem forma: oferece Gerar boleto', () => {
    expect(botaoBoleto(titulo({ forma_pagamento: 'boleto' }))).toBe('gerar');
    expect(botaoBoleto(titulo({ forma_pagamento: null }))).toBe('gerar');
  });

  it('Pix, dinheiro e cartão não oferecem boleto', () => {
    expect(botaoBoleto(titulo({ forma_pagamento: 'pix' }))).toBeNull();
    expect(botaoBoleto(titulo({ forma_pagamento: 'dinheiro' }))).toBeNull();
    expect(botaoBoleto(titulo({ forma_pagamento: 'cartao_credito' }))).toBeNull();
  });

  it('boleto já emitido mostra Copiar boleto, mesmo com outra forma gravada', () => {
    const emitido = { linha_digitavel: '34191.79001 01043.510047 91020.150008 1 00000000010000' };
    expect(botaoBoleto(titulo({ boleto: emitido, forma_pagamento: 'boleto' }))).toBe('copiar');
    expect(botaoBoleto(titulo({ boleto: emitido, forma_pagamento: 'pix' }))).toBe('copiar');
  });

  it('título quitado ou a pagar não mostra botão de boleto', () => {
    expect(botaoBoleto(titulo({ status: 'recebido', forma_pagamento: 'boleto' }))).toBeNull();
    expect(botaoBoleto(titulo({ kind: 'payable', forma_pagamento: 'boleto' }))).toBeNull();
  });
});

describe('UC-FBT-17 · Recibo só com pagamento', () => {
  it('título aberto sem pagamento não mostra Recibo', () => {
    expect(mostraRecibo(titulo())).toBe(false);
  });

  it('quitado ou com pagamento parcial mostra Recibo', () => {
    expect(mostraRecibo(titulo({ status: 'recebido' }))).toBe(true);
    expect(mostraRecibo(titulo({ kind: 'payable', status: 'pago' }))).toBe(true);
    expect(mostraRecibo(titulo({ tem_baixa_ativa: true }))).toBe(true);
  });
});

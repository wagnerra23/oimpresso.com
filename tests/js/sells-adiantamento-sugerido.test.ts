import { describe, expect, it } from 'vitest';
import { adiantamentoSugerido, creditoDoCliente } from '@/Pages/Sells/_components/adiantamentoSugerido';

// Venda nova: ao escolher a forma "Adiantamento", o valor já vem com o crédito do cliente
// (vale-troca, adiantamento), limitado ao que falta receber. Vetores de teste, não de cliente.
describe('UC-SADI-01 · adiantamentoSugerido', () => {
  it('venda maior que o crédito: usa o crédito inteiro e o resto fica para outra forma', () => {
    expect(adiantamentoSugerido(60, 100, 0)).toBe(60);
  });

  it('venda menor que o crédito: usa só o total da venda, o resto do crédito sobra', () => {
    expect(adiantamentoSugerido(60, 45.5, 0)).toBe(45.5);
  });

  it('desconta o que já foi pago em outras formas', () => {
    expect(adiantamentoSugerido(60, 100, 70)).toBe(30);
  });

  it('nada falta receber ou sem crédito: zero', () => {
    expect(adiantamentoSugerido(60, 100, 100)).toBe(0);
    expect(adiantamentoSugerido(60, 100, 120)).toBe(0);
    expect(adiantamentoSugerido(0, 100, 0)).toBe(0);
  });

  it('conta em centavos: devolve 2 casas, sem float ambíguo', () => {
    // 0.1 + 0.2 = 0.30000000000000004 em float; em centavos fecha em 0.3.
    expect(adiantamentoSugerido(10, 0.1 + 0.2, 0)).toBe(0.3);
    expect(adiantamentoSugerido(33.335, 100, 0)).toBe(33.34);
  });
});

describe('UC-SADI-01 · creditoDoCliente', () => {
  it('lê o balance do servidor (string MySQL ou número)', () => {
    expect(creditoDoCliente('385.8000')).toBe(385.8);
    expect(creditoDoCliente(20)).toBe(20);
  });

  it('vazio, inválido ou negativo vale zero', () => {
    expect(creditoDoCliente(null)).toBe(0);
    expect(creditoDoCliente(undefined)).toBe(0);
    expect(creditoDoCliente('')).toBe(0);
    expect(creditoDoCliente('abc')).toBe(0);
    expect(creditoDoCliente('-5')).toBe(0);
  });
});

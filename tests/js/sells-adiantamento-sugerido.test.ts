import { describe, expect, it } from 'vitest';
import { adiantamentoSugerido, creditoAbatido, creditoDoCliente, linhaDoCredito } from '@/Pages/Sells/_components/adiantamentoSugerido';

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

// P-011: ao escolher o cliente, o crédito é abatido sozinho; "Não usar o crédito" é a exceção.
describe('UC-SADI-02 · creditoAbatido', () => {
  it('venda maior que o crédito: abate o crédito inteiro', () => {
    expect(creditoAbatido(60, 100, true)).toBe(60);
  });

  it('venda menor que o crédito: abate só o total, o resto do crédito sobra', () => {
    expect(creditoAbatido(60, 45.5, true)).toBe(45.5);
  });

  it('acompanha o total: produto incluído ou retirado muda o abatimento', () => {
    expect(creditoAbatido(60, 30, true)).toBe(30);
    expect(creditoAbatido(60, 80, true)).toBe(60);
  });

  it('"Não usar o crédito", cliente sem crédito ou venda vazia: nada abatido', () => {
    expect(creditoAbatido(60, 100, false)).toBe(0);
    expect(creditoAbatido(0, 100, true)).toBe(0);
    expect(creditoAbatido(60, 0, true)).toBe(0);
  });
});

describe('UC-SADI-02 · linhaDoCredito', () => {
  it('vira uma linha "Adiantamento" com o valor abatido', () => {
    expect(linhaDoCredito(60, '04/12/2026 10:00')).toEqual({
      amount: 60, method: 'advance', paid_on: '04/12/2026 10:00', account_id: null, note: 'Crédito do cliente abatido na venda',
    });
  });

  it('sem abatimento não há linha', () => {
    expect(linhaDoCredito(0, '')).toBeNull();
  });

  it('dupla prova: crédito abatido + resto em outra forma = total da venda', () => {
    const total = 100;
    const abatido = creditoAbatido(60, total, true);
    const resto = adiantamentoSugerido(Number.MAX_SAFE_INTEGER / 1000, total, abatido);
    expect(abatido + resto).toBe(total);
    expect(resto).toBe(40);
  });
});

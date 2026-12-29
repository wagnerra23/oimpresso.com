import { describe, expect, it } from 'vitest';
import {
  camposDespesasAdicionais,
  somaDespesasAdicionais,
} from '@/Pages/Purchase/_components/despesasAdicionais';

// UC-PUREDT-09 — a tela de editar devolve as 4 despesas adicionais como vieram e as soma no total.
describe('UC-PUREDT-09 · despesas adicionais na tela de editar compra', () => {
  const quatro = [
    { key: 'Outras despesas', value: 30 },
    { key: null, value: 0 },
    { key: null, value: 0 },
    { key: null, value: 0 },
  ];

  it('devolve as 4 posições, mesmo as vazias', () => {
    expect(camposDespesasAdicionais(quatro)).toEqual({
      additional_expense_key_1: 'Outras despesas',
      additional_expense_value_1: '30',
      additional_expense_key_2: '',
      additional_expense_value_2: '0',
      additional_expense_key_3: '',
      additional_expense_value_3: '0',
      additional_expense_key_4: '',
      additional_expense_value_4: '0',
    });
  });

  it('payload sem despesas (cache antigo) manda as 4 posições zeradas', () => {
    const campos = camposDespesasAdicionais(undefined);
    expect(Object.keys(campos)).toHaveLength(8);
    expect(campos.additional_expense_value_4).toBe('0');
  });

  it('manda com vírgula e sem arredondar (o servidor lê "ponto e três dígitos" como milhar)', () => {
    expect(camposDespesasAdicionais([{ key: 'X', value: 1.234 }]).additional_expense_value_1).toBe('1,234');
  });

  it('soma: 30,00 + 5,50 = 35,50; sem despesas, zero', () => {
    expect(somaDespesasAdicionais([...quatro, { key: null, value: 5.5 }])).toBe(35.5);
    expect(somaDespesasAdicionais(undefined)).toBe(0);
  });
});

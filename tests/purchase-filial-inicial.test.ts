import { describe, expect, it } from 'vitest';
import { filialInicial } from '@/Pages/Purchase/_components/filialInicial';

describe('UC-PURCRE-21 · compra nova já abre com a filial quando a empresa tem uma só', () => {
  it('uma filial só: vem marcada', () => {
    expect(filialInicial(null, { '98': 'Loja UX98' })).toBe('98');
  });
  it('duas ou mais filiais: abre sem filial, a pessoa escolhe', () => {
    expect(filialInicial(null, { '98': 'Loja', '981': 'Galpão' })).toBe('');
  });
  it('nenhuma filial permitida: abre sem filial', () => {
    expect(filialInicial(undefined, {})).toBe('');
  });
  it('vindo de um pedido: a filial do pedido manda, mesmo com várias', () => {
    expect(filialInicial({ location_id: 981 }, { '98': 'Loja', '981': 'Galpão' })).toBe('981');
  });
});

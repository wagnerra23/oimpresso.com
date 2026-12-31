/** Nome em caixa alta legível na tela (Lib/nome-legivel.ts). */
import { describe, expect, it } from 'vitest';
import { nomeLegivel } from '@/Lib/nome-legivel';

describe('nomeLegivel', () => {
  it.each([
    ['Cobrar PADARIA FICTÍCIA DE PÃES E DOCES LTDA', 'Cobrar Padaria Fictícia de Pães e Doces Ltda'],
    ['Avisar o atraso da OS 12 ao cliente', 'Avisar o atraso da OS 12 ao cliente'],
    ['ABC GRÁFICA ME', 'ABC Gráfica ME'],
    ['X9Z COMÉRCIO S/A', 'X9Z Comércio S/A'],
    ['Já Escrito Certo', 'Já Escrito Certo'],
  ])('%s', (de, para) => expect(nomeLegivel(de)).toBe(para));
});

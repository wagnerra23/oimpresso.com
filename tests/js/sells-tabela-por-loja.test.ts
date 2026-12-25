/**
 * UC-VLOJ-56 — trocar a loja no caixa troca a tabela e refaz só o preço que veio da tabela · REGRA MESTRE (valor).
 *
 * Conta à mão: loja A sem tabela (camiseta 80,00), loja B com a tabela Atacado (camiseta 60,00).
 *   carrinho na loja A: 2 camisetas a 80,00 + 1 calça com 100,00 digitado (tabela 120,00) = 260,00
 *   na loja B: 2 × 60,00 + 100,00 = 220,00 (a calça digitada não muda, mesmo com preço novo na loja B)
 * Prova 2 de 2: o Pest UC-VLOJ-55 (TabelaPorLojaTest.php) confere no MySQL o mapa que a tela recebe e o preço da busca.
 */

import { describe, expect, it } from 'vitest';

import {
  comPrecosNovos,
  marcarPrecoDaTabela,
  precoVeioDaTabela,
  tabelaDaLoja,
} from '@/Pages/Sells/_components/tabelaPorLoja';

const LOJAS = { '10': null, '20': 7 };
const total = (linhas: Array<{ unit_price: number; quantity: number }>) => linhas.reduce((s, l) => s + l.unit_price * l.quantity, 0);

describe('UC-VLOJ-56 · tabela de preço da loja', () => {
  it('UC-VLOJ-56 · cada loja usa a tabela dela; loja sem tabela usa o preço normal', () => {
    expect(tabelaDaLoja(LOJAS, 20, null)).toBe(7);
    expect(tabelaDaLoja(LOJAS, 10, 7)).toBeNull();
    expect(tabelaDaLoja(LOJAS, 99, 7)).toBeNull();
  });

  it('UC-VLOJ-56 · com a regra desligada, ou sem loja, a tabela fica como estava', () => {
    expect(tabelaDaLoja(null, 20, 3)).toBe(3);
    expect(tabelaDaLoja(undefined, 20, null)).toBeNull();
    expect(tabelaDaLoja(LOJAS, null, 3)).toBe(3);
  });

  it('UC-VLOJ-56 · cliente com tabela própria continua na dele', () => {
    expect(tabelaDaLoja(LOJAS, 20, 5, 5)).toBe(5);
  });

  it('UC-VLOJ-56 · refaz o preço da tabela e não mexe no que a vendedora digitou', () => {
    const [camiseta, calca] = marcarPrecoDaTabela([
      { variation_id: 1, unit_price: 80, quantity: 2 },
      { variation_id: 2, unit_price: 120, quantity: 1 },
    ]);
    const carrinho = [camiseta, { ...calca, unit_price: 100 }];
    expect(total(carrinho)).toBe(260);
    expect(carrinho.map(precoVeioDaTabela)).toEqual([true, false]);

    const r = comPrecosNovos(carrinho, new Map([[1, 60], [2, 90]]));
    expect(r.linhas.map((l) => l.unit_price)).toEqual([60, 100]);
    expect(total(r.linhas)).toBe(220);
    expect(r.semPreco).toBe(0);
    // Voltar para a loja A desfaz: a linha segue ligada à tabela.
    expect(total(comPrecosNovos(r.linhas, new Map([[1, 80], [2, 120]])).linhas)).toBe(260);
  });

  it('UC-VLOJ-56 · peça que a loja nova não tem fica com o preço e é avisada; rascunho antigo não muda', () => {
    const linhas = [...marcarPrecoDaTabela([{ variation_id: 1, unit_price: 80 }]), { variation_id: 3, unit_price: 50 }];
    const r = comPrecosNovos(linhas, new Map([[3, 40]]));
    expect(r.linhas.map((l) => l.unit_price)).toEqual([80, 50]);
    expect(r.semPreco).toBe(1);
  });
});

// Vendas · Caixa do dia — o grid no padrão das listas do módulo.
//
// Reportado em 2026-12-11 com print: o grid do Caixa do dia parecia diferente do das outras telas
// de Vendas. Medido no código: títulos em minúsculas, dinheiro alinhado à esquerda (o
// `text-align:left` de `.vc-pay-table th/td` ganhava do `.vc-num`) e as tabelas "Totais do turno"
// e "Movimentos" coladas, parecendo uma só com dois cabeçalhos. O jsdom não aplica CSS: a regra é
// conferida na fonte, a marcação pelo render.

import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { describe, expect, it, vi } from 'vitest';
import { render, screen, within } from '@testing-library/react';

const props = {
  porFormaPagamento: [],
  porOrigem: [],
  totalDia: 0,
  countDia: 0,
  caixaAberto: true,
  cashRegisterId: 7,
  dateSelected: '2026-12-11',
  permissions: { view: true, close: false },
  turno: {
    id: 7,
    abertoEm: '11/12 08:00',
    local: 'Loja',
    trocoInicial: 0,
    totalVendas: 124,
    totalDespesas: 0,
    totalDevolucoes: 0,
    esperadoDinheiro: 100,
    cartoes: 24,
    cheques: 0,
    userId: 1,
    porForma: [
      { key: 'cash', label: 'Dinheiro', vendas: 100, despesas: 0, devolucoes: 0 },
      { key: 'card', label: 'Cartão', vendas: 24, despesas: 0, devolucoes: 0 },
    ],
    movimentos: [
      { id: 1, hora: '09:10', tipo: 'sell', tipoLabel: 'Venda', formaLabel: 'Dinheiro', sentido: 'credit', valor: 100, vendaId: 41, invoiceNo: '0041' },
    ],
  },
};

vi.mock('@inertiajs/react', () => ({
  Deferred: ({ children }: any) => <>{children}</>,
  Head: () => null,
  router: { get: () => undefined, visit: () => undefined, reload: () => undefined },
  usePage: () => ({ props }),
}));
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: any) => <div>{children}</div> }));
vi.mock('@/Pages/Sells/_components/AbasVendas', () => ({ default: () => null }));

import SellsCaixaIndex from '@/Pages/Sells/Caixa/Index';

const css = readFileSync(resolve(__dirname, '../../resources/css/sells-cowork.css'), 'utf8');

describe('Vendas · Caixa do dia · grid', () => {
  it('as colunas de valor marcam o título e a célula para alinhar à direita', () => {
    render(<SellsCaixaIndex />);
    const totais = screen.getByRole('table', { name: 'Totais do turno por forma de pagamento' });
    for (const titulo of ['Vendas', 'Despesas', 'Devoluções']) {
      expect(within(totais).getByRole('columnheader', { name: titulo }).className).toContain('vc-num');
    }
    expect(within(totais).getByRole('columnheader', { name: 'Forma' }).className).not.toContain('vc-num');
  });

  it('no celular some a coluna que não cabe, o dado vai embaixo do nome e toda linha segue alinhada, também o rodapé', () => {
    const antes = { ...props, turno: { ...props.turno } };
    const forma = { key: 'bank_transfer', label: 'Transferência', icon: 'transfer', clearing: 'D+0', count: 1, total: 13293 };
    Object.assign(props, { porFormaPagamento: [forma], totalDia: 13412.9, aReceberDia: 119.9 });
    Object.assign(props.turno, { totalDespesas: 48.5, semVenda: 50, doFinanceiro: 70, porForma: [{ key: 'cash', label: 'Dinheiro', vendas: 100, despesas: 48.5, devolucoes: 34.9 }] });
    const { container, unmount } = render(<SellsCaixaIndex />);
    const tabelas = [...container.querySelectorAll('.vc-pay-table')];
    const colunas = (l: Element, celular: boolean) =>
      [...l.children].filter((c) => !celular || !c.classList.contains('max-md:hidden')).reduce((n, c) => n + (c as HTMLTableCellElement).colSpan, 0);
    const larguras = (celular: boolean) => tabelas.map((t) => [...new Set([...t.querySelectorAll('tr')].map((l) => colunas(l, celular)))]);
    expect(larguras(false)).toEqual([[4], [4], [5], [2]]);
    expect(larguras(true)).toEqual([[3], [2], [4], [2]]);
    // A última coluna à vista no celular leva a margem da borda, também quando não é a última da linha.
    expect([...tabelas[1]!.querySelectorAll('tr')].every((l) => l.children[1]!.classList.contains('vc-fim'))).toBe(true);
    const miudos = tabelas.map((t) => [...t.querySelectorAll('small, [data-saidas]')].map((e) => (e.getAttribute('data-saidas') ?? e.textContent ?? '').replace(/\s/g, ' ')));
    expect(miudos.slice(0, 3)).toEqual([['D+0'], ['Despesas R$ 48,50 · Devoluções R$ 34,90', 'Despesas R$ 48,50'], ['Dinheiro']]);
    unmount();
    Object.assign(props, antes, { aReceberDia: 0 });
  });

  it('os lançamentos do turno têm título próprio, separados dos totais por forma', () => {
    render(<SellsCaixaIndex />);
    expect(screen.getByRole('heading', { name: 'Lançamentos do turno' })).toBeTruthy();
    const lancamentos = screen.getByRole('table', { name: 'Lançamentos do turno' });
    expect(within(lancamentos).getByRole('columnheader', { name: 'Valor' }).className).toContain('vc-num');
    expect(screen.getByText(/Turno #7/).className).toContain('vc-turno-info');
  });

  it('o CSS põe o valor à direita dentro da tabela e o cabeçalho em caixa alta, como as listas', () => {
    expect(css).toMatch(/\.sells-cowork \.vc-pay-table \.vc-num \{ text-align:right; \}/);
    const th = /\.sells-cowork \.vc-pay-table th \{([^}]*)\}/.exec(css)?.[1] ?? '';
    expect(th).toContain('text-transform:uppercase');
    expect(th).toContain('background:var(--bg-2)');
  });
});

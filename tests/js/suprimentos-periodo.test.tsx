// Relatório com período (UC-SUPRI-166): as datas escolhidas vão no endereço da lista e da planilha.
// @covers-us US-ESTOQUE-051

import { afterEach, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen } from '@testing-library/react';

const { visit } = vi.hoisted(() => ({ visit: vi.fn() }));
vi.mock('@inertiajs/react', () => ({ router: { visit, reload: vi.fn() }, usePage: () => ({ props: {}, url: '/suprimentos' }) }));

import { Painel, type PainelPageProps } from '@/Pages/Suprimentos/Painel';

const base: PainelPageProps = {
  grupo: { chave: 'custos', titulo: 'Custos de estoque' },
  assuntos: [{ chave: 'consumo', titulo: 'Consumo da receita' }],
  assunto: { chave: 'consumo', titulo: 'Consumo da receita', explica: '', botao: '' },
  busca: '', total: 0, numeros: [], colunas: [{ chave: 'produto', rotulo: 'Produto', tipo: 'texto' }], linhas: [], campos: [], acoes: {},
};
const periodo = [{ chave: 'de', rotulo: 'De', valor: '2026-12-01' }, { chave: 'ate', rotulo: 'Até', valor: '2026-12-28' }];
afterEach(() => { cleanup(); visit.mockClear(); });

it('UC-SUPRI-166 · trocar a data e buscar leva o período no endereço, e a planilha sai do período mostrado', () => {
  const { container } = render(<Painel {...base} filtros={periodo} />);
  expect(container.querySelector('a[href*="planilha=1"]')!.getAttribute('href')).toBe('/suprimentos/custos/consumo?de=2026-12-01&ate=2026-12-28&planilha=1');
  fireEvent.change(screen.getByLabelText('De'), { target: { value: '2026-12-10' } });
  fireEvent.submit(screen.getByLabelText('De').closest('form')!);
  expect(visit).toHaveBeenCalledWith('/suprimentos/custos/consumo?de=2026-12-10&ate=2026-12-28');
});

it('UC-SUPRI-166 · assunto sem período continua sem campo de data', () => {
  const { container } = render(<Painel {...base} />);
  expect(container.querySelector('input[type="date"]')).toBeNull();
  fireEvent.submit(container.querySelector('form')!);
  expect(visit).toHaveBeenCalledWith('/suprimentos/custos/consumo');
});

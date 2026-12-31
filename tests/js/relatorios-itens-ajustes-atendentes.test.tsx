// UC-RIT-06, UC-RAJ-05, UC-RIA-06 e a parte de tela de Validade, Lotes e Mesas · casos.md de cada tela em resources/js/Pages/Relatorios.
import { fireEvent, render, screen, waitFor } from '@testing-library/react';
import type { ReactNode } from 'react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

const { get } = vi.hoisted(() => ({ get: vi.fn() }));
vi.mock('@inertiajs/react', () => ({
  router: { get, on: () => () => undefined }, Link: 'a', Head: () => null, usePage: () => ({ props: {} }), Deferred: ({ children }: { children: ReactNode }) => children,
}));
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: { children: ReactNode }) => children }));
vi.mock('@/Components/PageHeader', () => ({ PageHeader: ({ title }: { title: string }) => <h1>{title}</h1> }));

import Ajustes from '@/Pages/Relatorios/Ajustes/Index';
import Atendentes from '@/Pages/Relatorios/Atendentes/Index';
import Itens from '@/Pages/Relatorios/Itens/Index';
import Validade from '@/Pages/Relatorios/Validade/Index';

const paginacao = { atual: 1, ultima: 1, total: 1, por_pagina: 25 };
const moeda = { simbolo: 'R$', casas: 2 };
const texto = (e: HTMLElement) => (e.textContent ?? '').replace(/\s+/g, ' ');

beforeEach(() => get.mockReset());
afterEach(() => vi.unstubAllGlobals());

const linha = {
  produto: 'Lona', sku: 'LN-1', descricao: '', compra: 'C-1', compra_id: 5, compra_em: '01/06/2031 10:00', lote: 'L9', fornecedor: 'Papel Exemplo', custo: 10 as number | null,
  saida: 'V-1', venda_id: 7 as number | null, saida_em: '05/06/2031 10:00', baixa: '', cliente: 'Ana', local: 'Centro', quantidade: 4, devolvido: 1, unidade: 'un', preco: 20 as number | null, subtotal: 80 as number | null,
};
const itens = {
  rodape: { por_unidade: [{ unidade: 'un', quantidade: 6 }], subtotal: 80 }, total_periodo: 1234.5, ve_custo: true, mostra_lote: true, mostra_fabricacao: false, paginacao,
  filtros: { purchase_start: '', purchase_end: '', sale_start: '2031-06-01', sale_end: '2031-06-30', supplier_id: '', customer_id: '', location_id: '', only_mfg_products: '', q: '' },
  fornecedores: [], clientes: [], locais: [], moeda,
};

describe('Itens', () => {
  it('UC-RIT-06 · a linha abre a compra e a venda; o ajuste diz que é ajuste e não tem link', () => {
    render(<Itens {...itens} linhas={[linha, { ...linha, saida: 'AJ-2', venda_id: null, baixa: 'ajuste de estoque', cliente: '', devolvido: 0, preco: 10, subtotal: 20 }]} />);
    expect(screen.getAllByRole('link', { name: 'C-1' })[0]!.getAttribute('href')).toBe('/purchases/5');
    expect(screen.getByRole('link', { name: 'V-1' }).getAttribute('href')).toBe('/sells/7');
    expect(screen.queryByRole('link', { name: 'AJ-2' })).toBeNull();
    expect(screen.getByText('ajuste de estoque')).toBeTruthy();
    expect(screen.getByText('1,00 un devolvido')).toBeTruthy();
    expect(screen.getByText('R$ 1.234,50')).toBeTruthy();
    expect(screen.getByRole('link', { name: 'Abrir a versão clássica' }).getAttribute('href')).toBe('/reports/items-report?classico=1');
    fireEvent.change(screen.getByLabelText('Compra, início'), { target: { value: '2031-05-01' } });
    expect(get.mock.calls.at(-1)![1]).toMatchObject({ purchase_start: '2031-05-01', sale_start: '2031-06-01', page: 1 });
  });

  it('UC-RIT-03 · sem ver custo, a coluna some, o ajuste fica sem valor e a tela diz por quê', () => {
    render(<Itens {...itens} ve_custo={false} linhas={[{ ...linha, custo: null, baixa: 'ajuste de estoque', venda_id: null, preco: null, subtotal: null }]} />);
    expect(screen.queryByRole('columnheader', { name: 'Preço de compra' })).toBeNull();
    expect(screen.getAllByText('—').length).toBeGreaterThanOrEqual(2);
    expect(screen.getByText(/permissão de ver preço de compra/)).toBeTruthy();
  });
});

describe('Ajustes', () => {
  const ajustes = {
    totais: { normal: 0, anormal: 20, total: 20, recuperado: 5 }, por_motivo: [{ nome: 'Furto', ajustes: 1, pecas: 2, total: 20 }], ve_lista: true, abre_ajuste: true, paginacao, locais: [], moeda,
    linhas: [{ id: 9, data: '05/06/2031 10:00', ref: 'AJ-9', local: 'Centro', tipo: 'Anormal', total: 20, recuperado: 5, motivo: 'Furto: arara', por: 'Ana' }],
    filtros: { location_id: '', start_date: '2031-01-01', end_date: '2031-12-31', q: '' },
  };

  it('UC-RAJ-05 · a ref. abre o detalhe por cima do relatório', async () => {
    const pedir = vi.fn((_url: string) => Promise.resolve({ ok: true, status: 200, json: async () => ({ ref_no: 'AJ-9', transaction_date: '2031-06-05 10:00:00', local: 'Centro', tipo: 'Anormal', additional_notes: 'arara', pode_ver_preco: true, linhas: [], final_total: 20, total_amount_recovered: 5 }) }));
    vi.stubGlobal('fetch', pedir);
    render(<Ajustes {...ajustes} />);
    expect(texto(screen.getByTestId('raj-anormal'))).toBe('R$ 20,00');
    fireEvent.click(screen.getByRole('button', { name: 'AJ-9' }));
    await waitFor(() => expect(screen.getByRole('dialog')).toBeTruthy());
    expect(pedir.mock.calls[0]![0]).toBe('/stock-adjustments/9');
  });

  it('UC-RAJ-03 · sem custo não há valor; sem ver compras não há lista, e a tela diz por quê', () => {
    render(<Ajustes {...ajustes} totais={null} por_motivo={[{ nome: 'Furto', ajustes: 1, pecas: 2, total: null }]} ve_lista={false} linhas={[]} />);
    expect(screen.queryByTestId('raj-total')).toBeNull();
    expect(screen.getByText('Furto')).toBeTruthy();
    expect(screen.getByText('A lista de documentos aparece para quem pode ver compras.')).toBeTruthy();
    expect(screen.queryByText('Exportar CSV')).toBeNull();
  });
});

describe('Atendentes', () => {
  it('UC-RIA-06 · as duas leituras se ligam com os mesmos filtros, e a linha abre a venda', () => {
    const filtros = { service_staff_id: '3', location_id: '', start_date: '2031-06-01', end_date: '2031-06-30' };
    render(<Atendentes linhas={[{ id: 7, data: '05/06/2031', venda: 'V-1', atendente: 'Ana', local: 'Centro', subtotal: 80, desconto: 8, imposto: 3, total: 75 }]}
      rodape={{ subtotal: 80, desconto: 8, imposto: 3, total: 75 }} por_atendente={[{ id: 3, nome: 'Ana', vendas: 2, total: 400 }]} paginacao={paginacao} filtros={filtros} atendentes={[]} locais={[]} moeda={moeda} />);
    expect(screen.getByRole('link', { name: 'V-1' }).getAttribute('href')).toBe('/sells/7');
    expect(texto(screen.getByTestId('rat-rodape-desconto'))).toBe('R$ 8,00');
    fireEvent.click(screen.getByTestId('variante-itens'));
    expect(get).toHaveBeenCalledWith('/reports/service-staff-line-orders', { tela: 'nova', ...filtros });
  });
});

describe('Validade', () => {
  it('UC-RVL-07 · trocar a categoria limpa a subcategoria; fabricação só aparece com o módulo', () => {
    const props = { linhas: [], rodape: { por_unidade: [] }, paginacao, filtros: { location_id: '', category_id: '4', sub_category_id: '5', brand_id: '', unit_id: '', exp_date_filter: '' }, locais: [], categorias: [{ id: 4, nome: 'Impressos' }], marcas: [], unidades: [], faixas: [], subcategorias: [{ id: 5, nome: 'Adesivos' }] };
    const { rerender } = render(<Validade {...props} />);
    expect(screen.getByRole('combobox', { name: 'Subcategoria' })).toBeTruthy();
    expect(screen.queryByRole('combobox', { name: 'Fabricação' })).toBeNull();
    fireEvent.change(screen.getByLabelText('Buscar'), { target: { value: 'L9' } });
    fireEvent.keyDown(screen.getByLabelText('Buscar'), { key: 'Enter' });
    expect(get.mock.calls.at(-1)![1]).toMatchObject({ q: 'L9', category_id: '4', sub_category_id: '5' });
    rerender(<Validade {...props} mostra_fabricacao subcategorias={[]} />);
    expect(screen.getByRole('combobox', { name: 'Fabricação' })).toBeTruthy();
    expect(screen.queryByRole('combobox', { name: 'Subcategoria' })).toBeNull();
  });
});

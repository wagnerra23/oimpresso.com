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
import Lotes from '@/Pages/Relatorios/Lotes/Index';
import Validade from '@/Pages/Relatorios/Validade/Index';

const paginacao = { atual: 1, ultima: 1, total: 1, por_pagina: 25 };
const moeda = { simbolo: 'R$', casas: 2 };
const reais = (v: string) => `${moeda.simbolo} ${v}`;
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

describe('No celular e no papel', () => {
  /** Colunas à vista num celular: as que não são só do computador, na ordem da tela. */
  const noCelular = (linhaDaTabela: Element) => [...linhaDaTabela.children].filter(c => !/(^|\s)max-sm:hidden(\s|$)/.test(c.className)).map(c => texto(c as HTMLElement));
  const lista = () => document.querySelector('[data-contract="tabela"] > table')!;

  it('UC-RIT-07 · o valor vem junto do nome, e a folha diz que traz só uma parte', () => {
    const { rerender } = render(<Itens {...itens} linhas={[linha]} paginacao={{ atual: 2, ultima: 11, total: 258, por_pagina: 25 }} />);
    expect(noCelular(lista().querySelector('tbody tr')!)[1]).toBe(`${reais('80,00')}4,00 un`);
    expect(noCelular(lista().querySelector('tfoot tr')!).slice(0, 2)).toEqual(['Total desta página', reais('80,00')]);
    expect(texto(document.querySelector('[data-contract="parte-da-lista"]')!)).toBe('Parte da lista: registros 26 a 50 de 258, a página que estava aberta. A lista inteira sai em Exportar CSV.');
    expect(screen.getByText(reais('1.234,50')).closest('.print\\:hidden')).not.toBeNull();
    // Filtro vazio não vai para o papel; o preenchido vai escrito.
    expect(screen.getByLabelText('Compra, início').parentElement!.closest('.print\\:hidden')).not.toBeNull();
    expect(screen.getByLabelText('Saída, início').parentElement!.closest('.print\\:hidden')).toBeNull();
    expect(screen.getByText('01/06/2031')).toBeTruthy();
    rerender(<Itens {...itens} linhas={[linha]} />);
    expect(document.querySelector('[data-contract="parte-da-lista"]')).toBeNull();
    expect(screen.getByText(reais('1.234,50')).closest('.print\\:hidden')).toBeNull();
  });

  it('UC-RIT-07 · só a lista mais larga que a tela avisa que corre para o lado', () => {
    const larga = vi.spyOn(Element.prototype, 'scrollWidth', 'get').mockReturnValue(700);
    const { unmount } = render(<Itens {...itens} linhas={[linha]} />);
    expect((document.querySelector('[data-contract="dica-de-rolagem"]') as HTMLElement).hidden).toBe(false);
    unmount();
    larga.mockRestore();
    render(<Itens {...itens} linhas={[linha]} />);
    expect((document.querySelector('[data-contract="dica-de-rolagem"]') as HTMLElement).hidden).toBe(true);
  });

  it('UC-RLT-10 · Lotes: produto, lote e estoque antes do resto', () => {
    render(<Lotes linhas={[{ lote_ids: [1], sku: 'LN-1', produto: 'Lona', lote: 'L9', validade: '', vencido: false, estoque: 5, vendido: 2, ajustado: 1, unidade: 'un' }]} rodape={[{ unidade: 'un', estoque: 5, vendido: 2, ajustado: 1 }]}
      podeRastrear={false} paginacao={paginacao} filtros={{ location_id: '', category_id: '', brand_id: '', unit_id: '' }} locais={[]} categorias={[]} marcas={[]} unidades={[]} />);
    expect(noCelular(lista().querySelector('tbody tr')!)).toEqual(['LonaLN-1', 'L9', '5,00 un', '—', '2,00 un', '1,00 un']);
    expect(noCelular(lista().querySelector('tfoot tr')!)).toEqual(['Total desta página', '5,00 un', '', '2,00 un', '1,00 un']);
  });

  it('UC-RLT-10 · Lotes: com mais de uma unidade, no celular o total põe uma por linha e não alarga a coluna do estoque', () => {
    render(<Lotes linhas={[]} rodape={[{ unidade: 'Pç', estoque: 39, vendido: 0, ajustado: 0 }, { unidade: 'Un', estoque: 15, vendido: 9, ajustado: 6 }]}
      podeRastrear={false} paginacao={paginacao} filtros={{ location_id: '', category_id: '', brand_id: '', unit_id: '' }} locais={[]} categorias={[]} marcas={[]} unidades={[]} />);
    expect(noCelular(lista().querySelector('tfoot tr')!)).toEqual(['Total desta página', '39,00 Pç, 15,00 Un', '', '0,00 Pç, 9,00 Un', '0,00 Pç, 6,00 Un']);
    const total = screen.getByTestId('lt-rodape-estoque');
    expect([...total.children].map(e => e.className)).toEqual(['max-sm:block', 'max-sm:block']);
    // A vírgula é só do computador: some junto com a linha única.
    expect(texto(total.querySelector('.max-sm\\:hidden') as HTMLElement)).toBe(', ');
  });

  it('UC-RVL-08 · Validade: produto, saldo e validade antes do resto', () => {
    render(<Validade linhas={[{ produto: 'Lona (LN-1)', sku: 'LN-1', local: 'Centro', saldo: 5, unidade: 'un', lote: 'L9', validade: '01/06/2031', fabricacao: '--', dias_para_vencer: 90 }]} rodape={{ por_unidade: [{ unidade: 'un', saldo: 5 }] }} paginacao={paginacao}
      filtros={{ location_id: '', category_id: '', brand_id: '', unit_id: '', exp_date_filter: '' }} locais={[]} categorias={[]} marcas={[]} unidades={[]} faixas={[]} />);
    expect(noCelular(lista().querySelector('tbody tr')!)).toEqual(['Lona (LN-1)Centro', '5,00 un', '01/06/2031', 'L9', '—']);
    expect(noCelular(lista().querySelector('tfoot tr')!).slice(0, 2)).toEqual(['Total desta página', '5,00 un']);
  });

  it('UC-RVL-08 · Validade: com mais de uma unidade, no celular o total põe uma por linha e não alarga a coluna do saldo', () => {
    render(<Validade linhas={[]} rodape={{ por_unidade: [{ unidade: 'Pç', saldo: 54 }, { unidade: 'Un', saldo: 15 }] }} paginacao={paginacao}
      filtros={{ location_id: '', category_id: '', brand_id: '', unit_id: '', exp_date_filter: '' }} locais={[]} categorias={[]} marcas={[]} unidades={[]} faixas={[]} />);
    const total = screen.getByTestId('rvl-rodape-saldo');
    expect(texto(total)).toBe('54,00 Pç, 15,00 Un');
    expect([...total.children].map(e => e.className)).toEqual(['max-sm:block', 'max-sm:block']);
    // A vírgula é só do computador: some junto com a linha única.
    expect(texto(total.querySelector('.max-sm\\:hidden') as HTMLElement)).toBe(', ');
  });

  it('UC-RAT-06 · Atendentes: o total logo depois do nome, e no computador uma vez só', () => {
    const v = { subtotal: 100, desconto: 10, imposto: 5, total: 95 };
    render(<Atendentes ve_lista linhas={[{ id: 1, data: '05/06/2031 10:00', venda: 'V-1', atendente: 'Bia', local: 'Centro', ...v }]} rodape={v} paginacao={paginacao} filtros={{ service_staff_id: '', location_id: '', start_date: '', end_date: '' }} atendentes={[]} locais={[]} moeda={moeda} />);
    const corpo = lista().querySelector('tbody tr')!;
    expect(noCelular(corpo)).toEqual(['05/06/2031 10:00', 'V-1', 'Bia', reais('95,00'), 'Centro', reais('100,00'), reais('10,00'), reais('5,00')]);
    expect([...corpo.children].filter(c => !/(^|\s)sm:hidden(\s|$)/.test(c.className)).map(c => texto(c as HTMLElement)).filter(t => t === reais('95,00'))).toHaveLength(1);
    expect(noCelular(lista().querySelector('tfoot tr')!).slice(0, 2)).toEqual(['Total desta página', reais('95,00')]);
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
    render(<Atendentes ve_lista linhas={[{ id: 7, data: '05/06/2031', venda: 'V-1', atendente: 'Ana', local: 'Centro', subtotal: 80, desconto: 8, imposto: 3, total: 75 }]}
      rodape={{ subtotal: 80, desconto: 8, imposto: 3, total: 75 }} por_atendente={[{ id: 3, nome: 'Ana', vendas: 2, total: 400 }]} paginacao={paginacao} filtros={filtros} atendentes={[]} locais={[]} moeda={moeda} />);
    expect(screen.getByRole('link', { name: 'V-1' }).getAttribute('href')).toBe('/sells/7');
    expect(texto(screen.getByTestId('rat-rodape-desconto'))).toBe('R$ 8,00');
    fireEvent.click(screen.getByTestId('variante-itens'));
    expect(get).toHaveBeenCalledWith('/reports/service-staff-line-orders', { tela: 'nova', ...filtros });
  });
});

describe('Atendentes sem acesso às vendas', () => {
  it('UC-RAT-05 · mostra o aviso, sem lista e sem exportar', () => {
    render(<Atendentes ve_lista={false} linhas={[]} rodape={{ subtotal: 0, desconto: 0, imposto: 0, total: 0 }} por_atendente={[]} paginacao={{ ...paginacao, total: 0 }}
      filtros={{ service_staff_id: '', location_id: '', start_date: '', end_date: '' }} atendentes={[]} locais={[]} moeda={moeda} />);
    expect(screen.getByText(/Seu acesso não inclui as vendas/)).toBeTruthy();
    expect(screen.queryByRole('table')).toBeNull();
    expect(screen.queryByText('Exportar CSV')).toBeNull();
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

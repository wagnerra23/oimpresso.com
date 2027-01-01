// Vendas por categoria e por marca, e as quatro listas do vendedor (2026-12-28). Os números vêm do servidor: aqui se
// confere o que a tela pede e o que ela mostra do que recebeu.
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen, waitFor, within } from '@testing-library/react';

const { router } = vi.hoisted(() => ({ router: { get: vi.fn(), post: vi.fn(), on: vi.fn(() => () => undefined), reload: vi.fn() } }));
vi.mock('@inertiajs/react', () => ({ router, Link: (p: object) => <a {...p} />, usePage: () => ({ props: {}, url: '/' }), Head: () => null }));
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: { children: React.ReactNode }) => <>{children}</> }));

import VendasPorGrupoIndex from '@/Pages/Relatorios/VendasPorGrupo/Index';
import VendasProdutoIndex from '@/Pages/Relatorios/VendasProduto/Index';
import { ListasDoVendedor } from '@/Pages/Report/SalesRepresentative/_components/ListasDoVendedor';
import { LISTAS, csvDaLista, lerCelula, lerResposta, urlDaLista } from '@/Pages/Report/SalesRepresentative/_components/leituraDasListas';

const moeda = { simbolo: 'R$', casas: 2 };
const opcoes = { clientes: [], grupos: [], locais: [], categorias: [], marcas: [] };
const filtros = { customer_id: '', customer_group_id: '', location_id: '', category_id: '', brand_id: '', start_date: '2026-12-01', end_date: '2026-12-14', start_time: '00:00', end_time: '23:59', q: '' };
const paginacao = { atual: 1, ultima: 1, total: 1, por_pagina: 25 };
const dinheiro = (v: number) => `R$ ${v.toFixed(2)}`;

const venda = (n: string, total: number, situacao = 'Parcial') => ({
  transaction_date: '05/06/2031 09:00', invoice_no: `${n} &nbsp;<small class="label"><i class="fas fa-undo"></i></small>`, conatct_name: 'Loja &amp; Cia, <br>  Ana',
  business_location: 'Matriz', payment_status: `<a data-orig-value="partial"><span class="label">${situacao}\n</span></a>`,
  final_total: `<span class="final-total" data-orig-value="${total}">R$ x</span>`, total_paid: '<span data-orig-value="">R$ 0,00</span>',
  total_remaining: `<span data-orig-value="${total}">R$ x</span>`, DT_RowAttr: { 'data-href': 'https://exemplo.test/sells/77' },
});
const responde = (json: unknown, status = 200) => vi.fn((_url: string) => Promise.resolve({ ok: status === 200, status, json: async () => json }));

beforeEach(() => vi.clearAllMocks());
afterEach(() => { cleanup(); vi.unstubAllGlobals(); });

describe('Vendas por categoria e por marca', () => {
  it('UC-RVG-06 e UC-RVP-09 · diz quais produtos entram no estoque e, com a regra ligada, de quem são as vendas', () => {
    const tela = (proprias: boolean) => <VendasPorGrupoIndex por="categoria" linhas={[]} rodape={{ estoque: 0, quantidade: 0, subtotal: 0 }} paginacao={paginacao} filtros={filtros} moeda={moeda} {...opcoes} so_as_proprias={proprias} />;
    const { rerender } = render(tela(false));
    expect(document.querySelector('[data-contract="nota-do-estoque"]')!.textContent).toContain('vendidos com os filtros acima');
    expect(document.querySelector('[data-contract="so-as-proprias"]')).toBeNull();
    rerender(tela(true));
    expect(screen.getByText('Aqui entram só as suas vendas e as da sua equipe.')).toBeTruthy();
  });

  it('UC-RVG-05 · mostra o que o servidor mandou, exporta com o mesmo agrupamento e volta para a clássica', () => {
    render(<VendasPorGrupoIndex por="marca" linhas={[{ id: 3, nome: 'Marca 1', estoque: 17, quantidade: 7, subtotal: 205, no_rodape: true }]} rodape={{ estoque: 17, quantidade: 7, subtotal: 205 }} paginacao={paginacao} filtros={filtros} moeda={moeda} {...opcoes} />);
    expect(screen.getByRole('tab', { name: 'Por marca' }).getAttribute('aria-selected')).toBe('true');
    expect(screen.getByTestId('vpg-rodape-subtotal').textContent).toContain('205,00');
    const csv = document.querySelector('[data-contract="exportar-csv"]')!.getAttribute('href')!;
    expect(csv).toContain('group_by=brand');
    expect(csv).toContain('formato=csv');
    expect(screen.getByText('Abrir a versão clássica').getAttribute('href')).toBe('/reports/product-sell-report?classico=1');
    fireEvent.click(screen.getByRole('tab', { name: 'Por categoria' }));
    expect(router.get).toHaveBeenCalledWith('/reports/product-sell-grouped-by', expect.objectContaining({ group_by: 'category', start_date: '2026-12-01' }));
  });

  it('UC-RVP-07 · UC-RVP-10 · o horário vai para a consulta ao sair do campo e fica desligado sem as datas', () => {
    const { unmount } = render(<VendasProdutoIndex linhas={[]} rodape={{ subtotal: 0, por_unidade: [], por_imposto: [] }} paginacao={paginacao} filtros={filtros} moeda={moeda} {...opcoes} />);
    const das = screen.getByLabelText('Das');
    fireEvent.change(das, { target: { value: '08:00' } });
    expect(router.get).not.toHaveBeenCalled();
    fireEvent.blur(das);
    expect(router.get).toHaveBeenCalledWith('/reports/product-sell-report', expect.objectContaining({ start_time: '08:00', end_time: '23:59', page: 1 }), expect.anything());
    unmount();
    const so = render(<VendasProdutoIndex linhas={[]} rodape={{ subtotal: 0, por_unidade: [], por_imposto: [] }} paginacao={paginacao} filtros={{ ...filtros, start_date: '', end_date: '' }} moeda={moeda} {...opcoes} />);
    const ligados = () => ['Das', 'Às'].map(r => !(screen.getByLabelText(r) as HTMLInputElement).disabled);
    expect(ligados()).toEqual([false, false]);
    so.rerender(<VendasProdutoIndex linhas={[]} rodape={{ subtotal: 0, por_unidade: [], por_imposto: [] }} paginacao={paginacao} filtros={{ ...filtros, start_date: '2026-12-01', end_date: '' }} moeda={moeda} {...opcoes} />);
    expect(ligados()).toEqual([true, false]);
  });
});

describe('Listas do vendedor', () => {
  const props = { vendedor: '9', local: '2', inicio: '2031-06-01', fim: '2031-06-30', dinheiro };

  it('UC-COM-08 · lê a lista da clássica, soma a página e abre a venda', async () => {
    const pedir = responde({ data: [venda('V-1', 300), venda('V-2', 80, 'Pago')], recordsFiltered: 27 });
    vi.stubGlobal('fetch', pedir);
    render(<ListasDoVendedor {...props} comPagamentos={false} />);
    await waitFor(() => expect(screen.getByRole('link', { name: 'V-1' })).toBeTruthy());
    expect(screen.getByRole('link', { name: 'V-1' }).getAttribute('href')).toBe('/sells/77');
    expect(screen.getByTestId('lista-rodape-final_total').textContent).toBe('R$ 380.00');
    expect(screen.getByTestId('lista-rodape-total_paid').textContent).toBe('R$ 0.00');
    expect(screen.getByText('Parcial: 1, Pago: 1')).toBeTruthy();
    expect(screen.getAllByText('Loja & Cia, Ana')).toHaveLength(2);
    expect(screen.queryByRole('tab', { name: 'Pagamentos com comissão' })).toBeNull();
    const q = new URL(pedir.mock.calls[0]![0], 'https://x.test').searchParams;
    expect([q.get('created_by'), q.get('location_id'), q.get('start_date'), q.get('length'), q.get('order[0][dir]')]).toEqual(['9', '2', '2031-06-01', '25', 'desc']);

    fireEvent.click(within(screen.getByRole('navigation', { name: 'Paginação' })).getByRole('button', { name: 'Próximo' }));
    await waitFor(() => expect(new URL(pedir.mock.calls.at(-1)![0], 'https://x.test').searchParams.get('start')).toBe('25'));
    fireEvent.click(screen.getByRole('tab', { name: 'Vendas com comissão' }));
    await waitFor(() => expect(new URL(pedir.mock.calls.at(-1)![0], 'https://x.test').searchParams.get('commission_agent')).toBe('9'));
  });

  it('UC-COM-09 · sem vendedor as listas de comissão pedem um; sem acesso diz que falta acesso; falha oferece tentar de novo', async () => {
    vi.stubGlobal('fetch', responde({ data: [], recordsFiltered: 0 }));
    const { unmount } = render(<ListasDoVendedor {...props} vendedor="" comPagamentos />);
    await waitFor(() => expect(screen.getByText('Nenhuma venda no período.')).toBeTruthy());
    fireEvent.click(screen.getByRole('tab', { name: 'Pagamentos com comissão' }));
    expect(screen.getByText('Escolha um vendedor no filtro acima para ver esta lista.')).toBeTruthy();
    unmount();

    vi.stubGlobal('fetch', responde({}, 403));
    const semAcesso = render(<ListasDoVendedor {...props} comPagamentos />);
    await waitFor(() => expect(screen.getByText(/Seu acesso não inclui esta lista/)).toBeTruthy());
    semAcesso.unmount();

    const cai = responde({}, 500);
    vi.stubGlobal('fetch', cai);
    render(<ListasDoVendedor {...props} comPagamentos />);
    await waitFor(() => expect(screen.getByText('Não deu para carregar a lista')).toBeTruthy());
    fireEvent.click(screen.getByRole('button', { name: 'Tentar de novo' }));
    await waitFor(() => expect(cai).toHaveBeenCalledTimes(2));
  });

  it('UC-COM-12 · clicar na aba que já está aberta não esvazia a lista', async () => {
    vi.stubGlobal('fetch', responde({ data: [venda('V-1', 300)], recordsFiltered: 1 }));
    render(<ListasDoVendedor {...props} comPagamentos={false} />);
    await waitFor(() => expect(screen.getByRole('link', { name: 'V-1' })).toBeTruthy());
    fireEvent.click(screen.getByRole('tab', { name: 'Vendas adicionadas' }));
    expect(screen.getByRole('link', { name: 'V-1' })).toBeTruthy();
    expect(screen.queryByText('Nenhuma venda no período.')).toBeNull();
  });

  it('UC-COM-13 · no celular o total vem logo depois da venda, na linha e no pé, e uma vez só', async () => {
    vi.stubGlobal('fetch', responde({ data: [venda('V-1', 300)], recordsFiltered: 1 }));
    render(<ListasDoVendedor {...props} comPagamentos={false} />);
    await waitFor(() => expect(screen.getByRole('link', { name: 'V-1' })).toBeTruthy());
    const aVista = (seletor: string) => [...document.querySelector(`[data-contract="tabela"] ${seletor}`)!.children].filter(c => !c.className.includes('max-sm:hidden')).map(c => c.textContent);
    const [, , cabeca] = aVista('thead tr');
    const linha = aVista('tbody tr');
    expect(cabeca).toBe('Total');
    expect(linha[2]).toBe(props.dinheiro(300));
    expect(linha).toHaveLength(LISTAS.vendas.colunas.length);
    expect(aVista('tfoot tr').slice(0, 2)).toEqual(['Total desta página', props.dinheiro(300)]);
  });

  it('UC-COM-11 · a venda com devolução leva o sinal da clássica, na lista e no arquivo', async () => {
    const data = [{ ...venda('V-1', 300), return_exists: 1 }, { ...venda('V-2', 80), return_exists: 0 }];
    vi.stubGlobal('fetch', responde({ data, recordsFiltered: 2 }));
    render(<ListasDoVendedor {...props} comPagamentos={false} />);
    await waitFor(() => expect(screen.getByRole('link', { name: 'V-1' })).toBeTruthy());
    const sinais = screen.getAllByRole('img', { name: 'Venda com devolução' });
    expect(sinais).toHaveLength(1);
    expect(sinais[0]!.closest('tr')!.textContent).toContain('V-1');
    const arquivo = csvDaLista('vendas', lerResposta('vendas', { data }).linhas, v => String(v));
    expect(arquivo).toContain('V-1 (com devolução);');
    expect(arquivo).toContain(';V-2;');
  });

  it('UC-COM-09 · célula com código não roda, texto que viraria fórmula ganha apóstrofo no arquivo', () => {
    expect(lerCelula('<img src=x onerror="alert(1)">Ana')).toEqual({ texto: 'Ana', valor: null });
    const { linhas } = lerResposta('pagamentos', { data: [{ payment_ref_no: '=1+1', paid_on: 'x', amount: '<span data-orig-value="-40.5">y</span>', customer: 'A;B', method: 'Cartão<br>(cartão nº 1)', invoice_no: '<a href="#">V-9</a>', transaction_id: 5, document: 'recibo 1.pdf' }] });
    expect(linhas[0]!.documento).toBe('/uploads/documents/recibo%201.pdf');
    expect(linhas[0]!.celulas[5]).toMatchObject({ texto: 'V-9', venda: 5 });
    expect(csvDaLista('pagamentos', linhas, dinheiro).split('\r\n')[1]).toBe('\'=1+1;x;R$ -40.50;"A;B";Cartão (cartão nº 1);V-9');
    expect(urlDaLista('despesas', { vendedor: '9', local: '', inicio: '', fim: '', busca: '', inicioEm: 0, quantas: -1 })).toContain('expense_for=9');
    expect(() => lerResposta('vendas', { error: 'x' })).toThrow();
  });
});

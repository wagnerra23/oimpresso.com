/**
 * Onda F-backend dos Relatórios (2026-12-14) — a parte de tela dos itens que dependem do servidor.
 * Os números (total do período, participação, dias até vencer) chegam prontos do ReportController e são
 * provados nos testes Pest de `tests/Feature/Relatorios/`; aqui só se confere que a tela os mostra, que a
 * ordem e a busca pedem ao servidor com os parâmetros certos, que o CSV leva os filtros e que os links abrem
 * a venda, a compra e o fechamento do caixa.
 */
import { readdirSync, readFileSync } from 'node:fs';
import { describe, it, expect, vi, afterEach } from 'vitest';
import { render, screen, cleanup, fireEvent } from '@testing-library/react';
import type { ReactNode } from 'react';
import { router } from '@inertiajs/react';
import { RelatoriosColunaOrdenavel } from '@/Pages/Relatorios/_shared/RelatoriosColunaOrdenavel';
import { urlDoCsv } from '@/Pages/Relatorios/_shared/urlDoCsv';
import { RelatoriosAcoes } from '@/Pages/Relatorios/_shared/RelatoriosAcoes';
import { RelatoriosBusca } from '@/Pages/Relatorios/_shared/RelatoriosBusca';
import { textoDaParticipacao } from '@/Pages/Relatorios/_shared/participacao';
import PagamentosVendaIndex from '@/Pages/Relatorios/PagamentosVenda/Index';
import PagamentosCompraIndex from '@/Pages/Relatorios/PagamentosCompra/Index';
import ValidadeIndex from '@/Pages/Relatorios/Validade/Index';
import CaixaIndex from '@/Pages/Relatorios/Caixa/Index';
import MesasIndex from '@/Pages/Relatorios/Mesas/Index';
import DespesasIndex from '@/Pages/Relatorios/Despesas/Index';
import EstoqueIndex from '@/Pages/Relatorios/Estoque/Index';

// <Deferred> real só mostra os filhos quando a prop chega; aqui a prop já vem no render (como depois do fetch).
vi.mock('@inertiajs/react', () => ({
  router: { get: vi.fn(), reload: vi.fn(), on: vi.fn(() => () => {}) },
  usePage: () => ({ url: '/reports/x', props: {} }),
  Link: ({ children, ...p }: { children: ReactNode }) => <a {...p}>{children}</a>,
  Deferred: ({ children }: { children: ReactNode }) => <>{children}</>,
}));

afterEach(() => {
  cleanup();
  vi.clearAllMocks();
});

const moeda = { simbolo: 'R$', casas: 2 };
const paginacao = { atual: 1, ultima: 2, total: 26, por_pagina: 25 };

describe('Peças compartilhadas', () => {
  it('UC-RPV-06 · a coluna ordenável pede a ordem ao servidor e inverte no segundo clique', () => {
    const onOrdenar = vi.fn();
    const { rerender } = render(<table><thead><tr>
      <RelatoriosColunaOrdenavel rotulo="Valor" coluna="valor" ordem="pago_em" direcao="desc" onOrdenar={onOrdenar} primeira="desc" />
    </tr></thead></table>);
    const th = screen.getByRole('columnheader', { name: /valor/i });
    expect(th.getAttribute('aria-sort')).toBe('none');
    fireEvent.click(screen.getByRole('button', { name: /valor/i }));
    expect(onOrdenar).toHaveBeenCalledWith('valor', 'desc');

    rerender(<table><thead><tr>
      <RelatoriosColunaOrdenavel rotulo="Valor" coluna="valor" ordem="valor" direcao="desc" onOrdenar={onOrdenar} primeira="desc" />
    </tr></thead></table>);
    expect(screen.getByRole('columnheader', { name: /valor/i }).getAttribute('aria-sort')).toBe('descending');
    fireEvent.click(screen.getByRole('button', { name: /valor/i }));
    expect(onOrdenar).toHaveBeenLastCalledWith('valor', 'asc');
  });

  it('UC-RPV-07 · o CSV usa a mesma URL, os filtros da tela (sem os vazios) e formato=csv', () => {
    const url = urlDoCsv('/reports/sell-payment-report', { supplier_id: '7', location_id: '', ordem: 'valor', direcao: 'asc' });
    const qs = new URL(url, 'http://x').searchParams;
    expect(url.startsWith('/reports/sell-payment-report?')).toBe(true);
    expect(Object.fromEntries(qs)).toEqual({ tela: 'nova', supplier_id: '7', ordem: 'valor', direcao: 'asc', formato: 'csv' });
  });

  it('UC-RDE-04 · participação escrita com uma casa e "—" sem total', () => {
    expect(textoDaParticipacao(12.5)).toBe('12,5%');
    expect(textoDaParticipacao(null)).toBe('—');
  });
});

const linhaPv = { id: 1, ref: 'P1', pago_em: '2099-08-02 10:00:00', valor: 10, cliente: 'Cliente', grupo: null, forma: 'Dinheiro', troco: false };
const filtrosPv = { supplier_id: '', location_id: '', customer_group_id: '', payment_types: '', start_date: '', end_date: '', ordem: 'pago_em', direcao: 'desc' as const };

describe('Pagamentos de venda e de compra', () => {
  it('UC-RPV-04 · UC-RPV-05 · mostra o total do período e o número da venda vira link', () => {
    render(<PagamentosVendaIndex {...({
      linhas: [{ ...linhaPv, venda: 'V-9', venda_id: 9 }, { ...linhaPv, id: 2, venda: null, venda_id: null }],
      total_pagina: 20, total_periodo: 565, paginacao, filtros: filtrosPv, clientes: [], locais: [], grupos: [], formas: [], moeda,
    } as never)} />);
    expect(screen.getByText('R$ 565,00')).toBeTruthy();
    expect(screen.getByTestId('pv-total-pagina').textContent).toBe('R$ 20,00');
    expect(screen.getByRole('link', { name: 'V-9' }).getAttribute('href')).toBe('/sells/9');
    expect(screen.getByRole('link', { name: /exportar csv/i }).getAttribute('href')).toContain('formato=csv');
  });

  it('UC-RPV-06 · ordenar por valor pede ao servidor com ordem/direcao e recalcula o total do período', () => {
    render(<PagamentosVendaIndex {...({
      linhas: [{ ...linhaPv, venda: 'V-9', venda_id: 9 }], total_pagina: 10, total_periodo: 10, paginacao,
      filtros: filtrosPv, clientes: [], locais: [], grupos: [], formas: [], moeda,
    } as never)} />);
    fireEvent.click(screen.getByRole('button', { name: /valor/i }));
    const [url, dados, opcoes] = vi.mocked(router.get).mock.calls[0];
    expect(url).toBe('/reports/sell-payment-report');
    expect(dados).toMatchObject({ ordem: 'valor', direcao: 'desc', page: 1 });
    expect((opcoes as { only: string[] }).only).toContain('total_periodo');
  });

  it('UC-RPC-05 · a referência da compra abre a compra', () => {
    render(<PagamentosCompraIndex {...({
      linhas: [{ id: 1, ref: 'P1', pago_em: '2099-09-02 10:00:00', valor: 10, fornecedor: 'F', forma: 'Dinheiro', compra: 'C-3', compra_id: 3 }],
      total_pagina: 10, total_periodo: 585, paginacao,
      filtros: { supplier_id: '', location_id: '', start_date: '', end_date: '', ordem: 'pago_em', direcao: 'desc' },
      fornecedores: [], locais: [], moeda,
    } as never)} />);
    expect(screen.getByRole('link', { name: 'C-3' }).getAttribute('href')).toBe('/purchases/3');
    expect(screen.getByText('R$ 585,00')).toBeTruthy();
  });
});

describe('Validade, Caixa, Mesas, Despesas e Estoque', () => {
  it('UC-RVL-05 · selo com texto para vencido, vence hoje e vence em N dias (60 dias fica sem selo)', () => {
    const base = { produto: 'P', sku: 'S', local: 'L', saldo: 1, unidade: 'un', validade: 'x', fabricacao: '--' };
    render(<ValidadeIndex {...({
      linhas: [
        { ...base, lote: 'A', dias_para_vencer: -3 }, { ...base, lote: 'B', dias_para_vencer: 0 },
        { ...base, lote: 'C', dias_para_vencer: 10 }, { ...base, lote: 'D', dias_para_vencer: 60 },
      ],
      rodape: { por_unidade: [] }, paginacao,
      filtros: { location_id: '', category_id: '', brand_id: '', unit_id: '', exp_date_filter: '' },
      locais: [], categorias: [], marcas: [], unidades: [], faixas: [],
    } as never)} />);
    expect(screen.getByText('vencido há 3 dias')).toBeTruthy();
    expect(screen.getByText('vence hoje')).toBeTruthy();
    expect(screen.getByText('vence em 10 dias')).toBeTruthy();
    expect(screen.queryByText(/vence em 60/)).toBeNull();
  });

  it('UC-RCX-04 · a linha abre o fechamento em outra aba; sem permissão, sem link', () => {
    const base = { aberto_em: '02/10/2031 10:01', fechado_em: '02/10/2031 18:01', local: 'L', usuario: 'U', aberto: false, comprovantes_cartao: 0, cheques: 0, valores: {}, total: 10 };
    render(<CaixaIndex {...({
      linhas: [{ ...base, id: 5, fechamento_url: '/cash-register/5' }, { ...base, id: 6, fechamento_url: null }],
      rodape: { total: 20 }, formas: [], paginacao, filtros: { user_id: '', status: '', start_date: '', end_date: '' }, usuarios: [], moeda,
    } as never)} />);
    const links = screen.getAllByRole('link', { name: 'Ver fechamento' });
    expect(links).toHaveLength(1);
    expect(links[0].getAttribute('href')).toBe('/cash-register/5');
    expect(links[0].getAttribute('target')).toBe('_blank');
  });

  it('UC-RME-05 · total do período e participação da mesa, prontos do servidor', () => {
    render(<MesasIndex {...({
      linhas: [{ id: 11, mesa: 'Mesa 00', total: 10 }], periodo: { total: 585, participacao: { 11: 1.7 } },
      paginacao, filtros: { location_id: '', start_date: '', end_date: '' }, locais: [], moeda,
    } as never)} />);
    expect(screen.getByText('R$ 585,00')).toBeTruthy();
    expect(screen.getByTestId('mesa-participacao').textContent).toBe('1,7%');
  });

  it('UC-RDE-04 · a participação de cada categoria aparece ao lado do total', () => {
    render(<DespesasIndex {...({
      linhas: [{ categoria: 'A', total: 300, participacao: 60 }, { categoria: 'B', total: 200, participacao: 40 }],
      total: 500, filtros: { location_id: '', category: '', start_date: '2099-07-01', end_date: '2099-07-31' }, locais: [], categorias: [], moeda,
    } as never)} />);
    expect(screen.getAllByTestId('desp-participacao').map(e => e.textContent)).toEqual(['60,0%', '40,0%']);
  });

  it('UC-RES-07 · a busca do Estoque vai ao servidor com Enter, não a cada tecla', () => {
    render(<EstoqueIndex {...({
      linhas: [], rodape: { estoque: 0, vendido: 0, transferido: 0, ajustado: 0, valor_compra: null, valor_venda: null, lucro_potencial: null },
      mostra_preco: false, mostra_valor: false, paginacao,
      filtros: { location_id: '', category_id: '', brand_id: '', unit_id: '', q: '', ordem: 'sku', direcao: 'asc' },
      locais: [], categorias: [], marcas: [], unidades: [], moeda,
    } as never)} />);
    const campo = screen.getByRole('searchbox', { name: /buscar por nome ou sku/i });
    fireEvent.change(campo, { target: { value: 'camiseta' } });
    expect(router.get).not.toHaveBeenCalled();
    fireEvent.keyDown(campo, { key: 'Enter' });
    expect(vi.mocked(router.get).mock.calls[0][1]).toMatchObject({ q: 'camiseta', page: 1 });
  });
});

describe('Tela nova por padrão (2026-12-25)', () => {
  it('UC-RLP-05 · UC-RPV-08 · a versão clássica, a impressão e o CSV ficam à vista', () => {
    const imprimir = vi.spyOn(window, 'print').mockImplementation(() => {});
    render(<RelatoriosAcoes url="/reports/tax-details" classica="/reports/tax-report" filtros={{ tipo: 'sell' }} />);
    expect(screen.getByRole('link', { name: 'Abrir a versão clássica' }).getAttribute('href')).toBe('/reports/tax-report?classico=1');
    expect(screen.getByRole('link', { name: /exportar csv/i }).getAttribute('href')).toContain('tipo=sell');
    fireEvent.click(screen.getByRole('button', { name: 'Imprimir' }));
    expect(imprimir).toHaveBeenCalledOnce();
    imprimir.mockRestore();
  });

  it('UC-RPV-09 · a busca só vai ao servidor com Enter ou ao sair, e não repete a mesma', () => {
    const buscar = vi.fn();
    render(<RelatoriosBusca rotulo="Buscar pagamento" dica="Ref." valor="V-1" buscar={buscar} />);
    const campo = screen.getByRole('searchbox', { name: 'Buscar pagamento' });
    fireEvent.keyDown(campo, { key: 'Enter' });
    expect(buscar).not.toHaveBeenCalled();
    fireEvent.change(campo, { target: { value: ' V-9 ' } });
    expect(buscar).not.toHaveBeenCalled();
    fireEvent.keyDown(campo, { key: 'Enter' });
    expect(buscar).toHaveBeenCalledWith('V-9');
  });

  it('UC-RCX-07 · forma personalizada sem movimento não ocupa coluna; as outras ficam', () => {
    const base = { aberto_em: '02/10/2031 10:01', fechado_em: '', local: 'L', usuario: 'Sr. Fulano · f@example.test', aberto: true, comprovantes_cartao: 0, cheques: 0, total: 10, fechamento_url: null };
    render(<CaixaIndex {...({
      linhas: [{ ...base, id: 5, valores: { cash: 0, custom_pay_1: 10, custom_pay_2: 0 } }], rodape: { total: 10 },
      formas: [{ chave: 'cash', rotulo: 'Dinheiro' }, { chave: 'custom_pay_1', rotulo: 'Vale' }, { chave: 'custom_pay_2', rotulo: 'Permuta' }],
      paginacao, filtros: { user_id: '', status: '', start_date: '', end_date: '' }, usuarios: [], moeda,
    } as never)} />);
    expect(screen.getByRole('columnheader', { name: 'Dinheiro' })).toBeTruthy();
    expect(screen.getByRole('columnheader', { name: 'Vale' })).toBeTruthy();
    expect(screen.queryByRole('columnheader', { name: 'Permuta' })).toBeNull();
    expect(screen.getByText('f@example.test')).toBeTruthy();
  });

  it('UC-RES-11 · o resumo do topo e o total da tabela dizem o que cada um mede', () => {
    render(<EstoqueIndex {...({
      linhas: [], rodape: { estoque: 7, vendido: 3, transferido: 0, ajustado: 0, valor_compra: 84, valor_venda: 140, lucro_potencial: 56 },
      resumo: { closing_stock_by_pp: 144, closing_stock_by_sp: 240, potential_profit: 96, profit_margin: 40 },
      mostra_preco: true, mostra_valor: true, paginacao,
      filtros: { location_id: '', category_id: '', brand_id: '', unit_id: '', q: '', ordem: 'sku', direcao: 'asc' },
      locais: [], categorias: [], marcas: [], unidades: [], moeda,
    } as never)} />);
    expect(screen.getByText(/comprado até hoje, também o que ainda não chegou, menos o vendido/i)).toBeTruthy();
    expect(screen.getByText(/só desta página, pelo saldo de cada local/i)).toBeTruthy();
  });

  it('UC-RLP-05 · nenhum CSS do sistema esconde a página inteira ao imprimir sem dizer em que tela', () => {
    const soltas = readdirSync('resources/css').filter(f => f.endsWith('.css'))
      .flatMap(f => (readFileSync(`resources/css/${f}`, 'utf8').match(/^[ \t]*body\s*(?:>\s*)?\*[^{]*\{/gm) ?? []).map(r => `${f}: ${r.trim()}`));
    expect(soltas).toEqual([]);
  });
});

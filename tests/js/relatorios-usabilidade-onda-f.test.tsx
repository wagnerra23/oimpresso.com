/**
 * Onda F de usabilidade dos Relatórios (2026-12-14) — só apresentação: nenhum número, consulta ou prop mudou.
 * Cobre o estado da consulta (aviso + "Tentar de novo"), o vazio com próximo passo, a guarda do ano digitado,
 * as abas à vista (Impostos, Lucro bruto por…), a barra das três leituras de vendas por produto, o nº de
 * produtos da Tendência, o selo de estoque abaixo do mínimo, os títulos do Lucro e prejuízo e o
 * "Tentar de novo" das duas telas que buscam por JSON (Compras e vendas, Comissão por vendedor).
 */
import { describe, it, expect, vi, afterEach, beforeEach } from 'vitest';
import { render, screen, cleanup, fireEvent, act, waitFor } from '@testing-library/react';
import { router } from '@inertiajs/react';
import { PeriodoRelatorio } from '@/Pages/Relatorios/_shared/PeriodoRelatorio';
import { dataCompleta } from '@/Pages/Relatorios/_shared/periodo';
import { EstadoDaConsulta, LinhaVazia } from '@/Pages/Relatorios/_shared/EstadoDaConsulta';
import { useCarregando } from '@/Pages/Relatorios/_shared/useCarregando';
import { formatDecimalPtBR } from '@/Lib/numberPtBR';
import ImpostosIndex from '@/Pages/Relatorios/Impostos/Index';
import LucroAbasIndex from '@/Pages/Relatorios/LucroAbas/Index';
import VendasAgrupadoIndex from '@/Pages/Relatorios/VendasAgrupado/Index';
import VendasProdutoIndex from '@/Pages/Relatorios/VendasProduto/Index';
import VendasComCompraIndex from '@/Pages/Relatorios/VendasComCompra/Index';
import TendenciaIndex from '@/Pages/Relatorios/Tendencia/Index';
import EstoqueIndex from '@/Pages/Relatorios/Estoque/Index';
import LucroPrejuizoIndex from '@/Pages/Relatorios/LucroPrejuizo/Index';
import CompraVendaIndex from '@/Pages/Relatorios/CompraVenda/Index';
import SalesRepresentativeIndex from '@/Pages/Report/SalesRepresentative/Index';

type Ouvinte = (e: { detail: Record<string, unknown> }) => void;
const ouvintes: Record<string, Ouvinte[]> = {};

vi.mock('@inertiajs/react', () => ({
  router: {
    get: vi.fn(),
    reload: vi.fn(),
    on: vi.fn((tipo: string, fn: Ouvinte) => {
      (ouvintes[tipo] ??= []).push(fn);
      return () => { ouvintes[tipo] = (ouvintes[tipo] ?? []).filter((f) => f !== fn); };
    }),
  },
  usePage: () => ({ url: '/reports/x', props: {} }),
  Link: ({ children, ...p }: { children: React.ReactNode }) => <a {...p}>{children}</a>,
}));

const emitir = (tipo: string, detail: Record<string, unknown> = {}) =>
  act(() => { (ouvintes[tipo] ?? []).forEach((f) => f({ detail })); });

afterEach(() => {
  cleanup();
  vi.clearAllMocks();
  vi.unstubAllGlobals();
  Object.keys(ouvintes).forEach((k) => delete ouvintes[k]);
});

const moeda = { simbolo: 'R$', casas: 2 };
const paginacao = { atual: 1, ultima: 1, total: 0 };

describe('Estado da consulta dos relatórios', () => {
  function Sonda() {
    const c = useCarregando();
    return (
      <>
        <EstadoDaConsulta {...c} />
        <span data-testid="ocupado">{String(c.carregando)}</span>
      </>
    );
  }

  it('enquanto consulta avisa "Atualizando"; se falha, "Tentar de novo" repete a MESMA URL que falhou', () => {
    render(<Sonda />);
    emitir('start', { visit: { url: new URL('https://x.test/reports/stock-report?tela=nova&page=3') } });
    expect(screen.getByTestId('ocupado').textContent).toBe('true');
    expect(screen.getByRole('status').textContent).toContain('Atualizando o relatório');
    emitir('httpException', { response: {} });
    emitir('finish', {});
    expect(screen.getByTestId('ocupado').textContent).toBe('false');
    fireEvent.click(screen.getByRole('button', { name: 'Tentar de novo' }));
    expect(router.get).toHaveBeenCalledWith(
      'https://x.test/reports/stock-report?tela=nova&page=3', {}, expect.objectContaining({ preserveState: true }),
    );
  });

  it('rede caída também mostra o erro acionável; nova consulta limpa o erro', () => {
    render(<Sonda />);
    emitir('start', { visit: { url: new URL('https://x.test/a') } });
    emitir('networkError', { error: new Error('x') });
    emitir('finish', {});
    expect(screen.getByText('Não deu para atualizar o relatório')).toBeTruthy();
    emitir('start', { visit: { url: new URL('https://x.test/b') } });
    expect(screen.queryByText('Não deu para atualizar o relatório')).toBeNull();
  });

  it('a linha vazia diz o próximo passo', () => {
    render(<table><tbody><LinhaVazia colSpan={3} texto="Nenhuma venda no período." /></tbody></table>);
    expect(screen.getByText('Nenhuma venda no período.')).toBeTruthy();
    expect(screen.getByText('Tente um período maior ou tire algum filtro.')).toBeTruthy();
  });
});

describe('Período · ano sendo digitado não consulta', () => {
  it('dataCompleta só aceita AAAA-MM-DD com ano a partir de 1900', () => {
    expect(dataCompleta('2026-12-14')).toBe(true);
    expect(dataCompleta('0202-12-14')).toBe(false);
    expect(dataCompleta('0002-12-14')).toBe(false);
    expect(dataCompleta('')).toBe(false);
  });

  it('digitar o ano (0002 → 0020 → 0202 → 2026) consulta uma vez só, com a data completa', () => {
    const onChange = vi.fn();
    render(<PeriodoRelatorio inicio="2026-11-01" fim="2026-11-30" onChange={onChange} />);
    const campo = screen.getByLabelText('Início') as HTMLInputElement;
    for (const v of ['0002-11-10', '0020-11-10', '0202-11-10']) fireEvent.change(campo, { target: { value: v } });
    expect(onChange).not.toHaveBeenCalled();
    expect(campo.value).toBe('0202-11-10'); // o campo mostra o que está sendo digitado
    fireEvent.change(campo, { target: { value: '2026-11-10' } });
    expect(onChange).toHaveBeenCalledTimes(1);
    expect(onChange).toHaveBeenCalledWith('2026-11-10', '2026-11-30');
  });
});

describe('Abas à vista', () => {
  const filtrosImposto = { location_id: '', contact_id: '', start_date: '2026-12-01', end_date: '2026-12-14' };

  it('UC-RIM-06 · as abas de imposto ficam à vista, a atual marcada, e trocar mantém o filtro', () => {
    render(
      <ImpostosIndex
        tipo="sell" resumo={{ diferenca: 0 }} aliquotas={[]} linhas={[]} rodape={{ total: 0, impostos: {} }}
        paginacao={paginacao} filtros={filtrosImposto} locais={[]} contatos={[]} moeda={moeda}
      />,
    );
    const atual = screen.getByRole('tab', { name: 'Imposto antigo: vendas' });
    expect(atual.getAttribute('aria-selected')).toBe('true');
    fireEvent.click(screen.getByRole('tab', { name: 'Imposto antigo: compras' }));
    expect(router.get).toHaveBeenCalledWith(
      '/reports/tax-details', expect.objectContaining({ tipo: 'purchase', start_date: '2026-12-01', page: 1 }), expect.anything(),
    );
    expect(screen.getByText('Tente um período maior ou tire algum filtro.')).toBeTruthy();
  });

  it('UC-RIM-08 · nas notas, a tabela mostra os impostos do XML e o aviso, sem o resumo do imposto antigo', () => {
    render(
      <ImpostosIndex
        tipo="nota_saida" resumo={null} aliquotas={[{ id: 'icms', nome: 'ICMS' }, { id: 'st', nome: 'ICMS-ST' }]}
        linhas={[
          { data: '10/12/2026', referencia: '12/1', contato: 'Cliente A', documento: '', total: 1132, pagamento: '', desconto: 0, desconto_tipo: '', impostos: { icms: 170, st: 132 }, aviso: '' },
          { data: '11/12/2026', referencia: '13/1', contato: 'Cliente B', documento: '', total: 0, pagamento: '', desconto: 0, desconto_tipo: '', impostos: { icms: 0, st: 0 }, aviso: 'Nota de teste: não entra na soma.' },
        ]}
        rodape={{ total: 1132, impostos: { icms: 170, st: 132 } }} paginacao={paginacao} filtros={filtrosImposto} locais={[]} contatos={[]} moeda={moeda}
      />,
    );
    expect(screen.getAllByRole('tab')).toHaveLength(5);
    expect(screen.getByRole('tab', { name: 'Notas emitidas' }).getAttribute('aria-selected')).toBe('true');
    expect(screen.queryByTestId('rim-resumo-diferenca')).toBeNull();
    expect(screen.queryByRole('columnheader', { name: 'Pagamento' })).toBeNull();
    expect(screen.getByRole('columnheader', { name: 'ICMS-ST' })).toBeTruthy();
    expect(screen.getByText('Nota de teste: não entra na soma.')).toBeTruthy();
    expect(screen.getByTestId('rim-rodape-total').textContent).toContain('1.132,00');
  });

  it('UC-RLA-05 · as oito leituras de lucro ficam à vista e trocar vai para a rota da aba', () => {
    render(
      <LucroAbasIndex
        aba="product" linhas={[]} rodape={{ lucro: 0 }} paginacao={paginacao}
        filtros={{ location_id: '', start_date: '2026-12-01', end_date: '2026-12-14' }} locais={[]} moeda={moeda}
      />,
    );
    expect(screen.getAllByRole('tab')).toHaveLength(8);
    expect(screen.getByRole('tab', { name: 'Por produto' }).getAttribute('aria-selected')).toBe('true');
    fireEvent.click(screen.getByRole('tab', { name: 'Por cliente' }));
    expect(router.get).toHaveBeenCalledWith('/reports/get-profit/customer', expect.objectContaining({ start_date: '2026-12-01' }), expect.anything());
  });
});

describe('Vendas por produto · cinco leituras ligadas', () => {
  const filtros = { customer_id: '7', customer_group_id: '', location_id: '2', category_id: '', brand_id: '', start_date: '2026-12-01', end_date: '2026-12-14' };
  const opcoes = { clientes: [], grupos: [], locais: [], categorias: [], marcas: [] };
  const rodape = { subtotal: 0, por_unidade: [], por_imposto: [] };
  const conferir = (Tela: unknown, props: object, atual: string, outra: string, url: string) => {
    const T = Tela as (p: object) => React.JSX.Element;
    render(<T {...props} />);
    expect(screen.getAllByRole('tab')).toHaveLength(5);
    expect(screen.getByRole('tab', { name: atual }).getAttribute('aria-selected')).toBe('true');
    fireEvent.click(screen.getByRole('tab', { name: outra }));
    expect(router.get).toHaveBeenCalledWith(url, expect.objectContaining({ tela: 'nova', customer_id: '7', location_id: '2', start_date: '2026-12-01' }));
  };

  it('UC-RVP-05 · Detalhado: a barra marca a leitura atual e leva os filtros para a outra', () => {
    conferir(VendasProdutoIndex, { linhas: [], rodape, paginacao, filtros, ...opcoes, moeda }, 'Detalhado', 'Agrupado por dia', '/reports/product-sell-grouped-report');
  });

  it('UC-RVA-05 · Agrupado por dia: a barra marca a leitura atual e leva os filtros para a outra', () => {
    conferir(VendasAgrupadoIndex, { linhas: [], rodape, paginacao, filtros, ...opcoes, moeda }, 'Agrupado por dia', 'Detalhado', '/reports/product-sell-report');
  });

  it('UC-RVC-05 · Com a compra de origem: a barra marca a leitura atual e leva os filtros para a outra', () => {
    conferir(VendasComCompraIndex, { linhas: [], paginacao, filtros, mostra_lote: false, ...opcoes }, 'Com a compra de origem', 'Detalhado', '/reports/product-sell-report');
  });
});

describe('Tendência · nº de produtos', () => {
  const base = {
    linhas: [], locais: [], categorias: [], marcas: [], unidades: [],
    filtros: { location_id: '', category: '', brand: '', unit: '', product_type: '', limit: '5', start_date: '2026-12-01', end_date: '2026-12-14' },
  };

  it('UC-RTE-03 · digitar não consulta; Enter aplica; vazio diz o mínimo e não consulta', () => {
    render(<TendenciaIndex {...base} />);
    const campo = screen.getByLabelText('Nº de produtos');
    fireEvent.change(campo, { target: { value: '12' } });
    expect(router.get).not.toHaveBeenCalled();
    fireEvent.keyDown(campo, { key: 'Enter' });
    expect(router.get).toHaveBeenCalledWith('/reports/trending-products', expect.objectContaining({ limit: '12' }), expect.anything());
    vi.mocked(router.get).mockClear();
    fireEvent.change(campo, { target: { value: '' } });
    fireEvent.blur(campo);
    expect(router.get).not.toHaveBeenCalled();
    expect(screen.getByText('Use 1 ou mais.')).toBeTruthy();
    expect(campo.getAttribute('aria-invalid')).toBe('true');
  });
});

describe('Estoque · abaixo do mínimo com texto', () => {
  it('UC-RES-06 · a linha em alerta ganha o selo "abaixo do mínimo" (não só o fundo vermelho)', () => {
    const linha = {
      sku: 'A1', produto: 'Lona', variacao: '', categoria: '', local: 'Loja', preco: null, estoque: 1, unidade: 'un',
      valor_compra: null, valor_venda: null, lucro_potencial: null, vendido: 0, transferido: 0, ajustado: 0,
    };
    render(
      <EstoqueIndex
        linhas={[{ ...linha, alerta: true }, { ...linha, sku: 'B2', produto: 'Papel', alerta: false }]}
        rodape={{ estoque: 0, vendido: 0, transferido: 0, ajustado: 0, valor_compra: null, valor_venda: null, lucro_potencial: null }}
        mostra_preco={false} mostra_valor={false} paginacao={paginacao}
        filtros={{ location_id: '', category_id: '', brand_id: '', unit_id: '' }}
        locais={[]} categorias={[]} marcas={[]} unidades={[]} moeda={moeda}
      />,
    );
    expect(screen.getAllByText('abaixo do mínimo')).toHaveLength(1);
  });
});

describe('Lucro e prejuízo · blocos com título', () => {
  it('UC-RLP-04 · cada bloco tem título visível e prejuízo é dito em palavra, não só na cor', () => {
    render(
      <LucroPrejuizoIndex
        esquerda={[{ rotulo: 'Estoque inicial', valor: 10 }]} esquerda_modulos={[]}
        direita={[{ rotulo: 'Vendas', valor: 5 }]} direita_modulos={[]} vendas_por_subtipo={[]}
        resultado={{ cmv: 1, lucro_bruto: 1, lucro_bruto_extras: [], lucro_liquido: -3 }}
        filtros={{ location_id: '', start_date: '2026-12-01', end_date: '2026-12-14' }} locais={[]} moeda={moeda}
      />,
    );
    const titulo = screen.getByText('Saídas e estoque inicial');
    expect(titulo.className).not.toContain('sr-only');
    expect(screen.getByText('prejuízo no período')).toBeTruthy();
  });
});

describe('Telas que buscam por JSON · erro com "Tentar de novo"', () => {
  beforeEach(() => { window.history.replaceState(null, '', '/reports/x?tela=nova'); });

  it('UC-RCV-03 · falha mostra o erro e "Tentar de novo" refaz a busca', async () => {
    const fetchMock = vi.fn().mockResolvedValue({ ok: false, status: 500, json: async () => ({}) });
    vi.stubGlobal('fetch', fetchMock);
    render(<CompraVendaIndex locais={[]} periodo={{ inicio: '2026-12-01', fim: '2026-12-14' }} moeda={moeda} />);
    await waitFor(() => expect(screen.getByText('Não foi possível carregar os totais.')).toBeTruthy());
    const antes = fetchMock.mock.calls.length;
    fireEvent.click(screen.getByRole('button', { name: 'Tentar de novo' }));
    await waitFor(() => expect(fetchMock.mock.calls.length).toBeGreaterThan(antes));
  });

  it('UC-RCV-04 · o recorte fica na URL: recarregar volta com o mesmo local e período', async () => {
    vi.stubGlobal('fetch', vi.fn().mockReturnValue(new Promise(() => {})));
    window.history.replaceState(null, '', '/reports/purchase-sell?tela=nova&location_id=4&start_date=2026-11-01&end_date=2026-11-30');
    render(<CompraVendaIndex locais={[]} periodo={{ inicio: '2026-12-01', fim: '2026-12-14' }} moeda={moeda} />);
    expect((screen.getByLabelText('Início') as HTMLInputElement).value).toBe('2026-11-01');
    expect(String(vi.mocked(fetch).mock.calls[0]?.[0])).toContain('location_id=4');
    fireEvent.click(screen.getByRole('button', { name: 'Dia' }));
    await waitFor(() => expect(window.location.search).not.toContain('start_date=2026-11-01'));
    expect(window.location.search).toContain('location_id=4');
  });

  it('UC-SRCOM-01 · Comissão por vendedor: falha mostra o erro e "Tentar de novo" refaz as buscas', async () => {
    const fetchMock = vi.fn().mockResolvedValue({ ok: false, status: 500, json: async () => ({}) });
    vi.stubGlobal('fetch', fetchMock);
    render(<SalesRepresentativeIndex vendedores={[]} locais={[]} periodo={{ inicio: '2026-12-01', fim: '2026-12-14' }} base_comissao="invoice_value" moeda={moeda} />);
    await waitFor(() => expect(screen.getByText('Não foi possível carregar o resumo.')).toBeTruthy());
    const antes = fetchMock.mock.calls.length;
    fireEvent.click(screen.getAllByRole('button', { name: 'Tentar de novo' })[0]!); // o do resumo; a lista tem o dela
    await waitFor(() => expect(fetchMock.mock.calls.length).toBeGreaterThan(antes));
  });

  it('UC-SRCOM-02 · filtros com rótulo visível, atalhos de período e um cartão por total', async () => {
    vi.stubGlobal('fetch', vi.fn((url: string) => Promise.resolve({
      ok: true,
      json: async () => (url.includes('total-sell')
        ? { total_sell_exc_tax: 100, total_sell_return_exc_tax: 10, total_sell: 90 }
        : { total_expense: 7 }),
    })));
    render(<SalesRepresentativeIndex vendedores={[]} locais={[]} periodo={{ inicio: '2026-12-01', fim: '2026-12-14' }} base_comissao="invoice_value" moeda={moeda} />);
    expect(screen.getByText('Vendedor')).toBeTruthy();
    expect(screen.getByRole('button', { name: 'Semana' })).toBeTruthy();
    await waitFor(() => expect(screen.getByTestId('sr-total-venda').textContent).toBe(`${moeda.simbolo} ${formatDecimalPtBR(90, 2)}`));
    expect(screen.getByTestId('sr-total-despesa').textContent).toBe(`${moeda.simbolo} ${formatDecimalPtBR(7, 2)}`);
    expect(screen.getByText('Escolha um vendedor no filtro acima para ver a comissão.')).toBeTruthy();
  });
});

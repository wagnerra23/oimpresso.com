// Compras — os filtros da lista vão para o servidor e ficam na URL.
//
// Cobre UC-CMP-18 (resources/js/Pages/Compras/Index.casos.md). As abas filtravam só as linhas da página
// aberta; o cálculo no servidor é do ComprasFiltrosDaListaContratoTest.
//
// Lane: Vitest do `Frontend / Vite build` (.github/workflows/ci.yml).

import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen, within } from '@testing-library/react';
import type { ReactNode } from 'react';

const router = vi.hoisted(() => ({ get: vi.fn(), visit: vi.fn(), delete: vi.fn(), reload: vi.fn() }));
vi.mock('@inertiajs/react', () => ({
  router,
  Link: ({ children, href }: { children?: ReactNode; href?: string }) => <a href={href}>{children}</a>,
  Deferred: ({ children }: { children?: ReactNode }) => <>{children}</>,
  usePage: () => ({ props: {}, url: '/compras' }),
}));
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: { children?: ReactNode }) => <>{children}</> }));

import ComprasIndex from '@/Pages/Compras/Index';

beforeEach(() => {
  router.get.mockReset();
  router.visit.mockReset();
  Element.prototype.scrollIntoView = vi.fn();
  Element.prototype.hasPointerCapture = vi.fn(() => false);
});
afterEach(cleanup);

const VAZIO = { q: '', stage: 'all', location_id: null, supplier_id: null, payment_status: '', start_date: '', end_date: '' };
const TODOS = {
  q: 'aço', stage: 'ordered', location_id: 2, supplier_id: 7, payment_status: 'overdue', start_date: '2026-03-01', end_date: '2026-03-31',
};
const ORDEM = { sort: 'transaction_date', dir: 'desc', per_page: 25 };
const OPCOES = {
  filiais: [{ id: 1, label: 'Centro' }, { id: 2, label: 'Praia' }],
  fornecedores: [{ id: 7, label: 'Malhas de teste' }],
};
const compra = (id: number, total: number, pago: number) => ({
  id, ref_no: `C-${id}`, chave_entrada: null, transaction_date: '2026-03-10', name: 'Malhas de teste', supplier_business_name: null,
  status: 'received', payment_status: 'due', final_total: total, location_name: 'Centro', amount_paid: pago, items_count: 1, linhas_com_saldo: 0,
});

function abrir(filters: object = {}, props: object = {}) {
  const Pagina = ComprasIndex as unknown as (p: object) => JSX.Element;
  return render(
    <Pagina
      filters={{ ...VAZIO, ...ORDEM, ...filters }}
      selected_id={null}
      permissions={{ create: true, update: true, delete: true }}
      kpis={null}
      rows={{ data: [compra(1, 300, 100), compra(2, 200, 0)], meta: { total: 40, current_page: 1, last_page: 2, per_page: 25 } }}
      summary={null}
      compra_detalhe={null}
      opcoes={OPCOES}
      {...props}
    />,
  );
}
const campos = () => within(screen.getByRole('group', { name: 'Filtros da lista de compras' }));
const ligados = () => within(screen.getByRole('group', { name: 'Filtros ativos' }));
function escolher(campo: string, opcao: string) {
  fireEvent.keyDown(campos().getByRole('combobox', { name: campo }), { key: 'Enter' });
  fireEvent.keyDown(screen.getByRole('option', { name: opcao }), { key: 'Enter' });
}
const pedido = () => router.get.mock.calls.at(-1)!;

describe('UC-CMP-18 · filtros da lista de Compras', () => {
  it('UC-CMP-18 cada escolha pede a lista e o rodapé ao servidor, sem página', () => {
    abrir();
    for (const [campo, opcao, url] of [
      ['Filial', 'Praia', { location_id: '2' }],
      ['Fornecedor', 'Malhas de teste', { supplier_id: '7' }],
      ['Etapa', 'Aguardando', { stage: 'pending' }],
      ['Pagamento', 'Vencido', { payment_status: 'overdue' }],
    ] as const) {
      escolher(campo, opcao);
      expect(pedido()[1]).toEqual({ ...url, ...ORDEM });
      expect(pedido()[2].only).toEqual(['rows', 'summary', 'filters']);
    }
    expect(router.get).toHaveBeenCalledTimes(4);
  });

  it('UC-CMP-18 a data só consulta completa, cada uma vale sozinha, e a outra acompanha se inverter', () => {
    abrir({ end_date: '2026-03-10' });
    fireEvent.change(campos().getByLabelText('De'), { target: { value: '0202-03-20' } });
    expect(router.get).not.toHaveBeenCalled();
    fireEvent.change(campos().getByLabelText('De'), { target: { value: '2026-03-01' } });
    expect(pedido()[1]).toEqual({ start_date: '2026-03-01', end_date: '2026-03-10', ...ORDEM });
    fireEvent.change(campos().getByLabelText('De'), { target: { value: '2026-03-20' } });
    expect(pedido()[1]).toEqual({ start_date: '2026-03-20', end_date: '2026-03-20', ...ORDEM });
    fireEvent.change(campos().getByLabelText('Até'), { target: { value: '' } });
    expect(pedido()[1]).toEqual(ORDEM);
  });

  it('UC-CMP-18 buscar, ordenar, abrir e fechar a compra mantêm todos os filtros', () => {
    const { unmount } = abrir(TODOS);
    fireEvent.keyDown(screen.getByPlaceholderText(/Buscar NF-e/), { key: 'Enter' });
    expect(pedido()[1]).toEqual({ ...TODOS, ...ORDEM });
    fireEvent.click(screen.getByTitle('Ordenar por Total'));
    expect(pedido()[1]).toMatchObject({ ...TODOS, sort: 'final_total' });
    fireEvent.click(screen.getByText('C-1'));
    expect(pedido()[1]).toEqual({ ...TODOS, compra_id: 1 });
    unmount();
    abrir(TODOS, { selected_id: 1 });
    fireEvent.keyDown(document.body, { key: 'Escape' });
    expect(pedido()[1]).toEqual(TODOS);
  });

  it('UC-CMP-18 cada filtro ligado vira um chip que o desliga, e "limpar tudo" desliga todos', () => {
    abrir(TODOS);
    for (const nome of ['Busca: aço', 'Filial: Praia', 'Fornecedor: Malhas de teste', 'Etapa: Pedido', 'Pagamento: Vencido', 'De: 01/03/2026', 'Até: 31/03/2026']) {
      expect(ligados().getByRole('button', { name: `Remover filtro: ${nome}` })).toBeTruthy();
    }
    fireEvent.click(ligados().getByRole('button', { name: /Fornecedor/ }));
    const { supplier_id: _fora, ...resto } = TODOS;
    expect(pedido()[1]).toEqual({ ...resto, ...ORDEM });
    fireEvent.click(ligados().getByRole('button', { name: 'limpar tudo' }));
    expect(pedido()[1]).toEqual(ORDEM);
    expect((screen.getByPlaceholderText(/Buscar NF-e/) as HTMLInputElement).value).toBe('');
  });

  it('UC-CMP-18 sem filtro não há chip, e empresa de uma filial não vê o campo Filial', () => {
    abrir({}, { opcoes: { ...OPCOES, filiais: [OPCOES.filiais[0]] } });
    expect(screen.queryByRole('group', { name: 'Filtros ativos' })).toBeNull();
    expect(campos().queryByRole('combobox', { name: 'Filial' })).toBeNull();
    expect(campos().getAllByRole('combobox')).toHaveLength(3);
  });

  it('UC-CMP-18 a linha de baixo diz que soma a página aberta', () => {
    const { container } = abrir();
    // 300 + 200 = 500 de total; (300 - 100) + 200 = 400 a pagar; as outras 38 compras estão na página 2.
    expect(container.querySelector('footer.ft')!.textContent).toMatch(/^2 compras nesta página · total R\$\s500,00 · a pagar R\$\s400,00/);
    expect(container.querySelector('.count')!.textContent).toBe('2 de 40');
  });
});

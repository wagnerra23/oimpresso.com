// Usabilidade das listas e formulários de Estoque e Compras (lote ux-estoque, 2026-12-06).
//
// Cobre (resources/js/Pages/<Tela>.casos.md):
//   UC-AJIDX-04 · UC-TRIDX-05 · UC-PURIDX-07 — "Limpar filtros" e o atalho "/" da busca;
//   UC-PURIDX-10 · UC-PURIDX-11 — data sozinha filtra; a lista cheia diz quantas compras existem;
//   UC-PURIDX-08 · UC-PURSHW-13 — excluir compra pede confirmação no diálogo do DS, não no confirm();
//   UC-AJCRT-06 · UC-TRCRT-09 — o porquê do "Salvar" desativado e o erro do servidor aparecem escritos.
// Nada aqui calcula valor ou estoque: as telas só ganharam rótulo, foco, atalho e confirmação.
// @covers-us US-ESTOQUE-017
// Roda no job Frontend / Vite build (.github/workflows/ci.yml).

import { describe, it, expect, vi, afterEach, beforeEach } from 'vitest';
import { render, screen, fireEvent, cleanup } from '@testing-library/react';
import type { ReactNode } from 'react';

const router = vi.hoisted(() => ({ get: vi.fn(), visit: vi.fn(), delete: vi.fn() }));
vi.mock('@inertiajs/react', () => ({
  router,
  Link: ({ children, href }: { children?: ReactNode; href?: string }) => <a href={href}>{children}</a>,
  // A Show deferre os preços propostos; não estão sob teste.
  Deferred: () => null,
  usePage: () => ({ props: {} }),
}));
// O shell só embrulha a página (`.layout`); não está sob teste.
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: { children?: ReactNode }) => <>{children}</> }));

import StockAdjustmentIndex from '@/Pages/StockAdjustment/Index';
import StockTransferIndex from '@/Pages/StockTransfer/Index';
import PurchaseIndex from '@/Pages/Purchase/Index';
import PurchaseShow from '@/Pages/Purchase/Show';
import PendenciasDoFormulario from '@/Pages/Estoque/_components/PendenciasDoFormulario';

beforeEach(() => {
  router.get.mockReset();
  router.visit.mockReset();
  router.delete.mockReset();
});
afterEach(() => {
  cleanup();
  vi.restoreAllMocks();
});

const SEM_FILTRO_AJ = { location_id: '', start_date: '', end_date: '' };
const PERM_AJ = { view: true, create: true, delete: true, view_purchase_price: true };
const LOCAIS = [{ id: 1, label: 'Matriz' }, { id: 2, label: 'Filial' }];

function ajuste(filters = SEM_FILTRO_AJ) {
  // `any`: o componente da página é exportado sem os tipos das props.
  const Pagina = StockAdjustmentIndex as unknown as (p: object) => JSX.Element;
  return render(<Pagina rows={[]} filters={filters} business_locations={LOCAIS} permissions={PERM_AJ} />);
}

describe('UC-AJIDX-04 · lista de ajustes: limpar filtros e atalho "/"', () => {
  it('com filtro de servidor ligado mostra "Limpar filtros" e ele zera os filtros num só pedido', () => {
    ajuste({ location_id: '2', start_date: '2026-12-01', end_date: '' });
    const botoes = screen.getAllByRole('button', { name: /Limpar filtros/ });
    expect(botoes.length).toBeGreaterThan(0); // toolbar + estado vazio
    fireEvent.click(botoes[0]);
    expect(router.get).toHaveBeenCalledTimes(1);
    expect(router.get.mock.calls[0][0]).toBe('/stock-adjustments');
    expect(router.get.mock.calls[0][1]).toMatchObject({ location_id: '', start_date: '', end_date: '' });
  });

  it('sem filtro nenhum o botão não aparece (controle negativo)', () => {
    ajuste();
    expect(screen.queryByRole('button', { name: /Limpar filtros/ })).toBeNull();
  });

  it('só a busca local ligada: limpa sem pedir nada ao servidor', () => {
    ajuste();
    const busca = screen.getByRole('textbox', { name: 'Buscar na lista' }) as HTMLInputElement;
    fireEvent.change(busca, { target: { value: 'quebra' } });
    fireEvent.click(screen.getAllByRole('button', { name: /Limpar filtros/ })[0]);
    expect(busca.value).toBe('');
    expect(router.get).not.toHaveBeenCalled();
  });

  it('"/" fora de um campo foca a busca; dentro de um campo não rouba a tecla', () => {
    ajuste();
    const busca = screen.getByRole('textbox', { name: 'Buscar na lista' });
    fireEvent.keyDown(document.body, { key: '/' });
    expect(document.activeElement).toBe(busca);
    const data = screen.getByLabelText('Data inicial');
    data.focus();
    fireEvent.keyDown(data, { key: '/' });
    expect(document.activeElement).toBe(data);
  });
});

describe('UC-TRIDX-05 · lista de transferências: limpar filtros e atalho "/"', () => {
  const Pagina = StockTransferIndex as unknown as (p: object) => JSX.Element;
  const props = {
    rows: [],
    business_locations: LOCAIS,
    statuses: { pending: 'Pendente', in_transit: 'Em trânsito', completed: 'Concluída' },
    permissions: { view: true, create: true, update: true, delete: true, view_purchase_price: true },
  };

  it('com status filtrado, "Limpar filtros" zera status, filial e datas', () => {
    render(<Pagina {...props} filters={{ location_id: '', status: 'pending', start_date: '', end_date: '' }} />);
    fireEvent.click(screen.getAllByRole('button', { name: /Limpar filtros/ })[0]);
    expect(router.get.mock.calls[0][0]).toBe('/stock-transfers');
    expect(router.get.mock.calls[0][1]).toMatchObject({ location_id: '', status: '', start_date: '', end_date: '' });
  });

  it('"/" foca a busca e os filtros têm nome acessível', () => {
    render(<Pagina {...props} filters={{ location_id: '', status: '', start_date: '', end_date: '' }} />);
    fireEvent.keyDown(document.body, { key: '/' });
    expect(document.activeElement).toBe(screen.getByRole('textbox', { name: 'Buscar na lista' }));
    expect(screen.getByRole('combobox', { name: 'Filtrar por local' })).toBeTruthy();
    expect(screen.getByRole('combobox', { name: 'Filtrar por status' })).toBeTruthy();
  });
});

const COMPRA = {
  id: 41, ref_no: 'PO-0041', transaction_date: '2026-12-01 10:00:00', location_name: 'Matriz',
  supplier_name: 'Fornecedor A', supplier_business_name: null, status: 'ordered', payment_status: 'due',
  final_total: 10, amount_paid: 0, payment_due: 10, added_by_name: 'Teste', return_exists: false,
  return_due: 0, document: null,
};
const PERM_PUR = { view: true, create: true, update: true, delete: true, update_status: true, payments: true };
const SEM_FILTRO_PUR = { location_id: '', supplier_id: '', status: '', payment_status: '', start_date: '', end_date: '' };

function compras(filters = SEM_FILTRO_PUR, extra: object = {}) {
  const Pagina = PurchaseIndex as unknown as (p: object) => JSX.Element;
  return render(
    <Pagina rows={[COMPRA]} total={1} filters={filters} business_locations={LOCAIS} suppliers={[]} order_statuses={[]} permissions={PERM_PUR} {...extra} />,
  );
}

it('UC-PURIDX-09 · a compra com devolução a acertar avisa quanto falta descontar; sem ela, ou já paga, não', () => {
  const Pagina = PurchaseIndex as unknown as (p: object) => JSX.Element;
  const linha = (id: number, payment_due: number, return_due: number) => ({ ...COMPRA, id, payment_due, return_due, return_exists: return_due > 0 });
  const { container } = render(
    <Pagina rows={[linha(1, 300, 20), linha(2, 300, 0), linha(3, 0, 20)]} filters={SEM_FILTRO_PUR} business_locations={LOCAIS} suppliers={[]} order_statuses={[]} permissions={PERM_PUR} />,
  );
  const avisos = [...container.querySelectorAll('[data-contract="devolucao-a-acertar"]')].map((e) => e.textContent?.replace(/\s+/g, ' ').trim());
  expect(avisos).toEqual([`devolução a acertar: ${'R$'} 20,00`]);
});

describe('UC-PURIDX-07 · lista de compras: limpar filtros e atalho "/"', () => {
  it('com fornecedor filtrado, "Limpar filtros" zera os seis filtros do servidor', () => {
    compras({ ...SEM_FILTRO_PUR, supplier_id: '9' });
    fireEvent.click(screen.getByRole('button', { name: /Limpar filtros/ }));
    expect(router.get.mock.calls[0][0]).toBe('/purchases');
    expect(router.get.mock.calls[0][1]).toMatchObject(SEM_FILTRO_PUR);
  });

  it('"/" foca a busca', () => {
    compras();
    fireEvent.keyDown(document.body, { key: '/' });
    expect(document.activeElement).toBe(screen.getByRole('textbox', { name: 'Buscar na lista' }));
  });
});

describe('UC-PURIDX-10 · lista de compras: cada data vale sozinha', () => {
  it('só a data completa consulta, com a outra vazia; a outra acompanha se o período inverter', () => {
    const { rerender } = compras();
    const Pagina = PurchaseIndex as unknown as (p: object) => JSX.Element;
    const de = () => screen.getByLabelText('Data inicial');
    fireEvent.change(de(), { target: { value: '0202-03-20' } });
    expect(router.get).not.toHaveBeenCalled();
    fireEvent.change(de(), { target: { value: '2026-03-20' } });
    expect(router.get.mock.calls[0][1]).toMatchObject({ start_date: '2026-03-20', end_date: '' });
    // Sem `total` no pedido, o aviso do limite ficaria com o número do filtro anterior.
    expect(router.get.mock.calls[0][2].only).toEqual(['rows', 'total', 'filters']);

    rerender(<Pagina rows={[COMPRA]} total={1} filters={{ ...SEM_FILTRO_PUR, start_date: '2026-03-20' }} business_locations={LOCAIS} suppliers={[]} order_statuses={[]} permissions={PERM_PUR} />);
    fireEvent.change(screen.getByLabelText('Data final'), { target: { value: '2026-03-10' } });
    expect(router.get.mock.calls[1][1]).toMatchObject({ start_date: '2026-03-10', end_date: '2026-03-10' });
  });
});

describe('UC-PURIDX-11 · a lista cheia diz quantas compras existem', () => {
  const linhas = Array.from({ length: 3 }, (_, i) => ({ ...COMPRA, id: i + 1, ref_no: `C-${i + 1}` }));

  it('com mais compras que o limite, avisa o total e que a busca só olha as mostradas', () => {
    compras(SEM_FILTRO_PUR, { rows: linhas, total: 1240 });
    expect(screen.getByRole('status').textContent).toMatch(/3 compras mais recentes de 1\.240.*busca procura só entre as 3 mostradas/);
    expect(screen.getByText('3 de 1.240 compras')).toBeTruthy();
  });

  it('com todas na tela, não há aviso', () => {
    compras(SEM_FILTRO_PUR, { rows: linhas, total: 3 });
    expect(screen.queryByRole('status')).toBeNull();
    expect(screen.getByText('3 compras')).toBeTruthy();
  });
});

describe('UC-PURIDX-08 · excluir compra pela lista pede confirmação no diálogo do DS', () => {
  it('o clique abre o diálogo com a referência; só "Excluir" do diálogo apaga', () => {
    const nativo = vi.spyOn(window, 'confirm');
    compras();
    fireEvent.click(screen.getByRole('button', { name: 'Excluir compra PO-0041' }));
    expect(nativo).not.toHaveBeenCalled();
    expect(router.delete).not.toHaveBeenCalled();
    const dialogo = screen.getByRole('alertdialog');
    expect(dialogo.textContent).toContain('PO-0041');
    fireEvent.click(screen.getByRole('button', { name: 'Excluir' }));
    expect(router.delete).toHaveBeenCalledTimes(1);
    expect(router.delete.mock.calls[0][0]).toBe('/purchases/41');
  });

  it('"Cancelar" fecha sem apagar (controle negativo)', () => {
    compras();
    fireEvent.click(screen.getByRole('button', { name: 'Excluir compra PO-0041' }));
    fireEvent.click(screen.getByRole('button', { name: 'Cancelar' }));
    expect(router.delete).not.toHaveBeenCalled();
    expect(screen.queryByRole('alertdialog')).toBeNull();
  });
});

describe('UC-PURSHW-13 · excluir compra pelo detalhe pede confirmação no diálogo do DS', () => {
  it('abre o diálogo e só apaga ao confirmar', () => {
    const nativo = vi.spyOn(window, 'confirm');
    const Pagina = PurchaseShow as unknown as (p: object) => JSX.Element;
    const purchase = {
      ...COMPRA, purchase_lines: [], payment_lines: [], tax_breakdown: [], net_total: 10, discount_type: 'fixed',
      discount_amount: 0, discount_value: 0, shipping_charges: 0, additional_notes: null,
    };
    render(<Pagina purchase={purchase} permissions={{ update: true, delete: true, aprovar_preco: false }} precos_propostos={null} />);
    fireEvent.click(screen.getByRole('button', { name: /Excluir/ }));
    expect(nativo).not.toHaveBeenCalled();
    expect(router.delete).not.toHaveBeenCalled();
    const acoes = screen.getAllByRole('button', { name: 'Excluir' });
    fireEvent.click(acoes[acoes.length - 1]);
    expect(router.delete).toHaveBeenCalledWith('/purchases/41');
  });
});

describe('UC-AJCRT-06 · UC-TRCRT-09 · por que não dá para salvar, escrito', () => {
  it('lista os motivos locais num status ligado ao botão pelo id', () => {
    render(<PendenciasDoFormulario id="aj-pendencias" motivos={['o valor recuperado passa do total ajustado']} errosDoServidor={{}} />);
    const status = screen.getByRole('status');
    expect(status.textContent).toContain('o valor recuperado passa do total ajustado');
    expect(document.getElementById('aj-pendencias')).not.toBeNull();
  });

  it('mostra o erro devolvido pelo servidor num alerta', () => {
    render(<PendenciasDoFormulario id="tr-pendencias" motivos={[]} errosDoServidor={{ location_id: 'A filial de origem é obrigatória.' }} />);
    expect(screen.getByRole('alert').textContent).toContain('A filial de origem é obrigatória.');
  });

  it('sem motivo nem erro não desenha nada (controle negativo)', () => {
    const { container } = render(<PendenciasDoFormulario id="x" motivos={[]} errosDoServidor={{ campo: undefined }} />);
    expect(container.innerHTML).toBe('');
  });
});

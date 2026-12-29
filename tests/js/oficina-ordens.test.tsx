// Aba Ordens de serviço (ServiceOrders/Index.casos.md). Nomes, placas e valores fictícios.
import { act, cleanup, fireEvent, render, screen, within } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import type { ComponentProps, ReactNode } from 'react';

const get = vi.fn();
vi.mock('@inertiajs/react', () => ({
  Head: () => null,
  Link: ({ children, href }: { children: ReactNode; href: string }) => <a href={href}>{children}</a>,
  router: { get: (...a: unknown[]) => get(...a), visit: vi.fn(), reload: vi.fn(), on: () => () => undefined },
  usePage: () => ({ url: '/oficina-auto/ordens-servico', props: {} }),
}));
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: { children: ReactNode }) => <div>{children}</div> }));
vi.mock('@/Components/shared/ModuleTabs', () => ({ default: () => null }));
vi.mock('@/Components/shared/DeferredComErro', () => ({ default: ({ children }: { children: ReactNode }) => <>{children}</> }));
vi.mock('@/Pages/OficinaAuto/ProducaoOficina/_components/ServiceOrderRichSheet', () => ({
  default: ({ serviceOrderId, open }: { serviceOrderId: number | null; open: boolean }) => (open ? <div role="dialog">OS aberta {serviceOrderId}</div> : null),
}));

import Index from '@/Pages/OficinaAuto/ServiceOrders/Index';

type Props = ComponentProps<typeof Index>;
type Ordem = NonNullable<Props['ordens']>['pagina']['data'][number];

const ordem = (x: Partial<Ordem> = {}): Ordem => ({
  id: 101, placa: 'TST1A23', veiculo: 'Volvo FMX 460', servico: 'Freio traseiro', cliente: 'Cliente Teste', etapa: 'Em execução',
  cor: 'indigo', aberta: true, expected_completion: null, is_overdue: false, saida: null, mecanico: null, total: 0, ...x,
});
const tela = (p: Partial<Props> = {}) => render(
  <Index
    filters={{ situacao: 'abertas', q: '', mecanico: null }}
    ordens={{ pagina: { data: [ordem()], current_page: 1, last_page: 1, total: 1 }, total: 0 }}
    contagens={{ abertas: 7, atrasadas: 2, receber: 1, entregues: 40, todas: 48 }}
    mecanicos={[]}
    {...p}
  />,
);
const pedido = () => get.mock.calls.at(-1)?.[1] as Record<string, unknown>;

beforeEach(() => { get.mockClear(); vi.useFakeTimers(); });
afterEach(() => { cleanup(); vi.useRealTimers(); });

describe('Ordens de serviço', () => {
  it('UC-OOS-01 · mostra a contagem e troca de situação sem perder a busca digitada', () => {
    tela();
    const grupo = screen.getByRole('group', { name: 'Situação' });
    expect(within(grupo).getAllByRole('button').map((b) => b.textContent)).toEqual(['Abertas7', 'Atrasadas2', 'A receber1', 'Entregues40', 'Todas48']);
    fireEvent.change(screen.getByRole('searchbox'), { target: { value: 'volvo' } });
    fireEvent.click(screen.getByTestId('ordens-situacao-entregues'));
    expect(pedido()).toMatchObject({ situacao: 'entregues', q: 'volvo' });
  });

  it('UC-OOS-02 · a busca espera a pessoa parar de digitar e volta para a página 1', () => {
    tela({ ordens: { pagina: { data: [ordem()], current_page: 2, last_page: 3, total: 60 }, total: 0 } });
    fireEvent.change(screen.getByRole('searchbox'), { target: { value: 'TST1' } });
    expect(get).not.toHaveBeenCalled();
    act(() => { vi.advanceTimersByTime(300); });
    expect(get).toHaveBeenCalledTimes(1);
    expect(pedido()).toMatchObject({ q: 'TST1', page: undefined });
  });

  it('UC-OOS-03 · o rodapé traz a quantidade e o total do servidor; sem item, "a orçar"', () => {
    tela({ ordens: { pagina: { data: [ordem(), ordem({ id: 102, total: 1234.5 })], current_page: 1, last_page: 2, total: 27 }, total: 5000 } });
    expect(screen.getByText('27 ordens')).toBeTruthy();
    expect(screen.getByTestId('ordens-total').textContent).toMatch(/5\.000,00/);
    expect(screen.getByTestId('ordem-101').textContent).toContain('a orçar');
    expect(screen.getByTestId('ordem-102').textContent).toMatch(/1\.234,50/);
    cleanup();
    tela({ ordens: { pagina: { data: [ordem({ tem_itens: true })], current_page: 1, last_page: 2, total: 27 }, total: 5000 } });
    expect(screen.getByTestId('ordem-101').textContent).toMatch(/R\$\s0,00/); // retorno em garantia
    fireEvent.click(screen.getByRole('button', { name: 'Próxima página' }));
    expect(pedido()).toMatchObject({ page: 2 });
  });

  it('UC-OOS-04 · "A receber" some para quem não vê contas a receber', () => {
    tela({ contagens: { abertas: 7, atrasadas: 2, receber: null, entregues: 40, todas: 48 } });
    expect(screen.queryByText('A receber')).toBeNull();
  });

  it('UC-OOS-07 · a linha e o número abrem a OS; a entregue não aparece como atrasada', () => {
    tela({ ordens: { pagina: { data: [ordem({ aberta: false, etapa: 'Entregue', saida: new Date(2026, 11, 20, 12).toISOString(), expected_completion: new Date(2026, 11, 1).toISOString() })], current_page: 1, last_page: 1, total: 1 }, total: 0 } });
    const linha = screen.getByTestId('ordem-101');
    expect(linha.textContent).toContain('20/12/26');
    expect(linha.textContent).not.toContain('Atrasada');
    fireEvent.click(screen.getByRole('button', { name: 'Abrir OS 101' }));
    expect(screen.getByRole('dialog').textContent).toContain('OS aberta 101');
  });

  it('sem resultado, oferece ver todas', () => {
    tela({ filters: { situacao: 'atrasadas', q: 'xyz', mecanico: 3 }, ordens: { pagina: { data: [], current_page: 1, last_page: 1, total: 0 }, total: 0 } });
    expect(screen.getByText('Nenhuma OS nesta situação')).toBeTruthy();
    fireEvent.click(screen.getByRole('button', { name: 'Ver todas' }));
    expect(pedido()).toEqual({ situacao: 'todas', q: undefined, mecanico: undefined, page: undefined });
  });
});

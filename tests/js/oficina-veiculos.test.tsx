// Aba Veículos e ficha (Vehicles/Index.casos.md, Vehicles/Show.casos.md). Nomes, placas e valores fictícios.
import { act, cleanup, fireEvent, render, screen, within } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import type { ComponentProps, ReactNode } from 'react';

const get = vi.fn();
const visit = vi.fn();
vi.mock('@inertiajs/react', () => ({
  Head: () => null,
  Link: ({ children, href, ...r }: { children: ReactNode; href: string }) => <a href={href} {...r}>{children}</a>,
  router: { get: (...a: unknown[]) => get(...a), visit: (...a: unknown[]) => visit(...a), reload: vi.fn(), on: () => () => undefined },
  usePage: () => ({ url: '/oficina-auto/veiculos', props: {} }),
}));
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: { children: ReactNode }) => <div>{children}</div> }));
vi.mock('@/Components/shared/ModuleTabs', () => ({ default: () => null }));
vi.mock('@/Components/shared/DeferredComErro', () => ({ default: ({ children }: { children: ReactNode }) => <>{children}</> }));
vi.mock('@/Pages/OficinaAuto/ProducaoOficina/_components/ServiceOrderRichSheet', () => ({
  default: ({ serviceOrderId, open }: { serviceOrderId: number | null; open: boolean }) => (open ? <div role="dialog">OS aberta {serviceOrderId}</div> : null),
}));

import Index from '@/Pages/OficinaAuto/Vehicles/Index';
import Show from '@/Pages/OficinaAuto/Vehicles/Show';

type PropsLista = ComponentProps<typeof Index>;
type Linha = NonNullable<PropsLista['veiculos']>['data'][number];
type PropsFicha = ComponentProps<typeof Show>;
type Ficha = PropsFicha['veiculo'];
type Os = Ficha['historico'][number];

const linha = (x: Partial<Linha> = {}): Linha => ({
  id: 5, placa: 'TST1A23', placa2: null, veiculo: 'Volvo FMX 460 2019', cliente: 'Cliente Teste', km: 97300, ultima_visita: null, revisao: null, agora: null, ...x,
});
const lista = (p: Partial<PropsLista> = {}) => render(
  <Index
    filters={{ mostrar: 'todos', q: '' }}
    pode={{ cadastrar: true }}
    veiculos={{ data: [linha()], current_page: 1, last_page: 1, total: 1 }}
    contagens={{ todos: 91, oficina: 7, vencida: 3, sem: 60 }}
    {...p}
  />,
);
const pedido = () => get.mock.calls.at(-1)?.[1] as Record<string, unknown>;

const os = (x: Partial<Os> = {}): Os => ({ id: 101, servico: 'Freio traseiro', etapa: 'Entregue', cor: null, aberta: false, entrada: null, km: null, total: 0, ...x });
const ficha = (x: Partial<Ficha> = {}, pode: Partial<PropsFicha['pode']> = {}) => render(
  <Show
    veiculo={{
      id: 5, placa: 'TST1A23', placa2: null, nome: 'Volvo FMX 460 2019', tipo: 'Caminhão', ano: '2019', km: 97300, motor: null, combustivel: null, cor: null,
      chassi: null, chassi2: null, renavam: null, observacoes: null, codigo_antigo: null, revisao: null, dono: null, historico: [], ...x,
    }}
    pode={{ editar: true, ver_os: true, abrir_os: true, ...pode }}
  />,
);

beforeEach(() => { get.mockClear(); visit.mockClear(); vi.useFakeTimers(); });
afterEach(() => { cleanup(); vi.useRealTimers(); });

describe('Veículos · lista', () => {
  it('UC-OVI-05 · mostra a contagem e troca a opção sem perder a busca digitada', () => {
    lista();
    const grupo = screen.getByRole('group', { name: 'Mostrar' });
    expect(within(grupo).getAllByRole('button').map((b) => b.textContent)).toEqual(['Todos91', 'Na oficina agora7', 'Com revisão vencida3', 'Sem próxima revisão60']);
    fireEvent.change(screen.getByRole('searchbox'), { target: { value: 'volvo' } });
    fireEvent.click(screen.getByTestId('veiculos-mostrar-oficina'));
    expect(pedido()).toMatchObject({ mostrar: 'oficina', q: 'volvo' });
  });

  it('UC-OVI-05 · diz a etapa de quem está na oficina e "Fora da oficina" para os demais', () => {
    lista({ veiculos: { data: [linha(), linha({ id: 6, agora: { id: 101, etapa: 'Em execução', cor: null } })], current_page: 1, last_page: 1, total: 2 } });
    expect(within(screen.getByTestId('veiculo-5')).getByText('Fora da oficina')).toBeTruthy();
    expect(screen.getByTestId('veiculo-6').textContent).toContain('Em execução');
  });

  it('UC-OVI-06 · revisão vencida vem escrita; sem km mostra a data, sem marcação mostra "Não definida"', () => {
    lista({ veiculos: { data: [
      linha(),
      linha({ id: 6, revisao: { km: 95000, data: null, falta: -2300, situacao: 'vencida' } }),
      linha({ id: 7, revisao: { km: null, data: '2027-01-10', falta: null, situacao: 'perto' } }),
    ], current_page: 1, last_page: 1, total: 3 } });
    expect(screen.getByTestId('veiculo-5').textContent).toContain('Não definida');
    expect(screen.getByTestId('veiculo-6').textContent).toContain('95.000 km · vencida');
    expect(screen.getByTestId('veiculo-7').textContent).toContain('10/01/2027');
  });

  it('UC-OVI-07 · a busca espera a pessoa parar de digitar e volta para a página 1', () => {
    lista({ veiculos: { data: [linha()], current_page: 2, last_page: 3, total: 60 } });
    fireEvent.change(screen.getByRole('searchbox'), { target: { value: 'TST1' } });
    expect(get).not.toHaveBeenCalled();
    act(() => { vi.advanceTimersByTime(300); });
    expect(get).toHaveBeenCalledTimes(1);
    expect(pedido()).toMatchObject({ q: 'TST1', page: undefined });
  });

  it('UC-OVI-04 · "/" leva à busca e não rouba a tecla de quem está digitando', () => {
    lista();
    const busca = screen.getByRole('searchbox');
    fireEvent.keyDown(document.body, { key: '/' });
    expect(document.activeElement).toBe(busca);
    expect(busca.getAttribute('aria-keyshortcuts')).toBe('/');
    expect(fireEvent.keyDown(busca, { key: '/' })).toBe(true); // não foi cancelada: a barra é digitada
    fireEvent.keyDown(busca, { key: 'n' });
    expect(visit).not.toHaveBeenCalled();
  });

  it('UC-OVI-09 · a linha abre a ficha, a placa é um link, e sem permissão não há "Novo veículo"', () => {
    lista({ pode: { cadastrar: false } });
    fireEvent.click(screen.getByText('Cliente Teste'));
    expect(visit).toHaveBeenCalledWith('/oficina-auto/veiculos/5');
    expect(screen.getByRole('link', { name: /TST1A23/ }).getAttribute('href')).toBe('/oficina-auto/veiculos/5');
    expect(screen.queryByText('Novo veículo')).toBeNull();
  });
});

describe('Veículos · ficha', () => {
  it('UC-OVS-03 · fora da oficina, "Abrir OS" já leva este veículo; dentro, vai para a OS aberta', () => {
    ficha();
    // O Create lê ?vehicle= para pré-selecionar; ?vehicle_id= nunca preenchia.
    expect(screen.getByRole('link', { name: 'Abrir OS' }).getAttribute('href')).toBe('/oficina-auto/ordens-servico/create?vehicle=5');
    cleanup();
    ficha({ historico: [os({ id: 120, aberta: true, etapa: 'Em execução' }), os()] });
    expect(screen.queryByRole('link', { name: 'Abrir OS' })).toBeNull();
    expect(screen.getByRole('link', { name: 'Ver OS #120' }).getAttribute('href')).toBe('/oficina-auto/ordens-servico/120');
  });

  it('UC-OVS-04 · histórico longo mostra as mais recentes e "Ver todas" abre o resto', () => {
    ficha({ historico: Array.from({ length: 12 }, (_, i) => os({ id: i + 1 })) });
    const itens = () => screen.getByTestId('historico-os').querySelectorAll('li').length;
    expect(itens()).toBe(8);
    expect(screen.getByRole('heading', { name: 'Serviços feitos aqui 12' })).toBeTruthy();
    fireEvent.click(screen.getByRole('button', { name: 'Ver todas as 12 OS' }));
    expect(itens()).toBe(12);
  });

  it('UC-OVS-01 · cada OS traz serviço, número e valor, e abre na gaveta', () => {
    ficha({ historico: [os({ total: 1234.5, km: 5000 }), os({ id: 102, aberta: true, servico: null }), os({ id: 103, aberta: true, tem_itens: true })] });
    const [a, b, c] = Array.from(screen.getByTestId('historico-os').querySelectorAll('li'));
    expect(a?.textContent).toMatch(/Freio traseiro.*OS #101 · 5\.000 km.*1\.234,50/);
    expect(b?.textContent).toContain('a orçar');
    expect(c?.textContent).toMatch(/R\$\s0,00/); // retorno em garantia
    fireEvent.click(within(a!).getByRole('button'));
    expect(screen.getByRole('dialog').textContent).toContain('101');
  });

  it('UC-OVS-05 · sem permissão de OS, o histórico aparece sem valor e não abre', () => {
    ficha({ historico: [os({ total: null, aberta: true })] }, { ver_os: false, abrir_os: false, editar: false });
    const item = screen.getByTestId('historico-os');
    expect(item.textContent).toContain('Freio traseiro');
    expect(item.textContent).not.toContain('a orçar');
    expect(within(item).queryByRole('button')).toBeNull();
    expect(screen.queryByRole('link', { name: /OS/ })).toBeNull();
    expect(screen.queryByRole('link', { name: 'Editar' })).toBeNull();
  });

  it('UC-OVS-06 · a próxima revisão diz quanto falta, quanto passou, ou que ninguém marcou', () => {
    ficha({ revisao: { km: 100000, data: '2027-01-10', falta: 2700, situacao: 'perto' } });
    expect(screen.getByText('ou em 10/01/2027. Faltam 2.700 km.')).toBeTruthy();
    cleanup();
    ficha({ revisao: { km: 95000, data: null, falta: -2300, situacao: 'vencida' } });
    expect(screen.getByText('Passou 2.300 km.')).toBeTruthy();
    cleanup();
    ficha({ revisao: { km: null, data: '2026-12-01', falta: null, situacao: 'vencida' } });
    expect(screen.getByText('A data já passou.')).toBeTruthy();
    cleanup();
    ficha();
    expect(screen.getByText(/Defina os quilômetros ou a data/)).toBeTruthy();
  });
});

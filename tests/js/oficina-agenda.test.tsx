// Aba Agenda da oficina (Agenda.casos.md). Nomes e placas fictícios.
import { cleanup, fireEvent, render, screen, within } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import type { ComponentProps, ReactNode } from 'react';

type Visita = { only?: string[]; onSuccess?: () => void; onError?: (e: Record<string, string>) => void; onFinish?: () => void };
const { post } = vi.hoisted(() => ({ post: vi.fn() }));
vi.mock('@inertiajs/react', () => ({
  Head: () => null,
  Link: ({ children, href, className }: { children: ReactNode; href: string; className?: string }) => <a href={href} className={className}>{children}</a>,
  router: { post, reload: vi.fn(), visit: vi.fn(), on: () => () => undefined },
  usePage: () => ({ url: '/oficina-auto/agenda', props: {} }),
}));
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: { children: ReactNode }) => <div>{children}</div> }));
vi.mock('@/Components/shared/ModuleTabs', () => ({ default: () => null }));
vi.mock('@/Components/shared/DeferredComErro', () => ({ default: ({ children }: { children: ReactNode }) => <>{children}</> }));

import Agenda from '@/Pages/OficinaAuto/Agenda';

type Props = ComponentProps<typeof Agenda>;
type Entrada = NonNullable<Props['entradas']>[number];
const HOJE = '2026-12-29'; // terça; a semana atravessa o ano
const e = (x: Partial<Entrada> = {}): Entrada => ({
  id: 1, dia: HOJE, hora: '14:00', vehicle_id: 7, placa: 'TST1A23', veiculo: 'Volvo FMX 460', motivo: 'Revisão', cliente: 'Cliente Teste', confirmado: false, ...x,
});
const tela = (entradas: Entrada[], x: Partial<Props> = {}) => render(
  <Agenda hoje={HOJE} pode_agir pode_ver_veiculo entradas={entradas} veiculos={[{ id: 7, placa: 'TST1A23', nome: 'Volvo FMX 460' }]} {...x} />,
);
const dias = () => within(screen.getByRole('group', { name: 'Dias' })).getAllByRole('button').map((b) => b.textContent);
const dia = (n: RegExp) => within(screen.getByRole('group', { name: 'Dias' })).getByRole('button', { name: n });
const linha = (id: number) => within(screen.getByTestId(`entrada-${id}`));
const servidorAceita = () => post.mockImplementation((_u: string, _d: unknown, v: Visita) => { v.onSuccess?.(); v.onFinish?.(); });

beforeEach(() => {
  vi.clearAllMocks(); servidorAceita();
  vi.stubGlobal('ResizeObserver', class { observe() {} unobserve() {} disconnect() {} });
  Element.prototype.scrollIntoView = vi.fn();
});
afterEach(() => { cleanup(); vi.unstubAllGlobals(); });

const escolherVeiculo = () => {
  fireEvent.click(screen.getByRole('button', { name: 'Marcar entrada' }));
  fireEvent.click(screen.getByRole('combobox', { name: 'Veículo' }));
  fireEvent.click(screen.getByText('TST1A23 · Volvo FMX 460'));
};

describe('Agenda', () => {
  it('UC-OAG-01 · mostra a semana a partir de hoje, os dias adiante com entrada e o total de cada um', () => {
    tela([e(), e({ id: 2, hora: '16:00' }), e({ id: 3, dia: '2027-01-02' }), e({ id: 4, dia: '2027-02-10' })]);
    expect(dias()).toEqual([
      'Hoje29/122 veículos', 'Qua30/12livre', 'Qui31/12livre', 'Sex01/01livre', 'Sáb02/011 veículo', 'Dom03/01livre', 'Seg04/01livre', 'Qua10/021 veículo',
    ]);
    expect(screen.getByText('Chegam hoje')).toBeTruthy();
    expect(screen.queryByTestId('entrada-3')).toBeNull();
    fireEvent.click(dia(/10\/02/));
    expect(screen.getByText('Chegam em 10/02')).toBeTruthy();
    expect(screen.getByTestId('entrada-4')).toBeTruthy();
    fireEvent.click(dia(/30\/12/));
    expect(screen.getByText('Dia livre')).toBeTruthy();
  });

  it('UC-OAG-01 · quem não veio fica num botão à parte, com o dia; sem ninguém, ele não existe', () => {
    tela([e({ id: 9, dia: '2026-12-27' })]);
    expect(screen.queryByTestId('entrada-9')).toBeNull();
    fireEvent.click(dia(/Não vieram/));
    expect(linha(9).getByText('27/12')).toBeTruthy();
    expect(linha(9).getByText('Chegou, abrir OS').getAttribute('href')).toBe('/oficina-auto/ordens-servico/create?agendamento=9');
    cleanup();
    tela([e()]);
    expect(screen.queryByText('Não vieram')).toBeNull();
  });

  it('UC-OAG-01 · carro com placa e sem modelo não aparece como "Sem veículo"', () => {
    tela([e({ veiculo: null }), e({ id: 2, veiculo: null, placa: null })]);
    expect(linha(1).getByText('Veículo')).toBeTruthy();
    expect(linha(2).getByText('Sem veículo')).toBeTruthy();
  });

  it('UC-OAG-02 · marcar envia veículo, dia, hora e motivo, e mostra o dia marcado', () => {
    tela([]);
    escolherVeiculo();
    fireEvent.change(screen.getByLabelText('Dia'), { target: { value: '2027-01-15' } });
    fireEvent.change(screen.getByLabelText('Hora'), { target: { value: '09:30' } });
    fireEvent.change(screen.getByLabelText('Motivo'), { target: { value: 'Barulho' } });
    fireEvent.click(screen.getByRole('button', { name: 'Marcar' }));
    expect(post.mock.calls[0]?.slice(0, 2)).toEqual(['/oficina-auto/agenda', { vehicle_id: 7, inicio: '2027-01-15T09:30', motivo: 'Barulho' }]);
    expect(screen.queryByLabelText('Motivo')).toBeNull();
    expect(screen.getByText('Chegam em 15/01')).toBeTruthy();
  });

  it('UC-OAG-02 · recusado pelo servidor, o motivo aparece e o que foi digitado fica', () => {
    post.mockImplementation((_u: string, _d: unknown, v: Visita) => { v.onError?.({ inicio: 'O agendamento não pode ser num dia que já passou.' }); v.onFinish?.(); });
    tela([]);
    fireEvent.click(screen.getByRole('button', { name: 'Marcar entrada' }));
    expect((screen.getByRole('button', { name: 'Marcar' }) as HTMLButtonElement).disabled).toBe(true);
    cleanup();
    tela([]);
    escolherVeiculo();
    fireEvent.change(screen.getByLabelText('Motivo'), { target: { value: 'Barulho' } });
    fireEvent.click(screen.getByRole('button', { name: 'Marcar' }));
    expect(screen.getByRole('alert').textContent).toContain('já passou');
    expect((screen.getByLabelText('Motivo') as HTMLInputElement).value).toBe('Barulho');
  });

  it('UC-OAG-03 · confirma a de outro dia; a confirmada trava o botão', () => {
    tela([e({ id: 2, dia: '2026-12-30' }), e({ id: 3, dia: '2026-12-30', confirmado: true })]);
    fireEvent.click(dia(/30\/12/));
    fireEvent.click(linha(2).getByRole('button', { name: 'Confirmar' }));
    expect(post.mock.calls[0]?.[0]).toBe('/oficina-auto/agenda/2/confirmar');
    expect((post.mock.calls[0]?.[2] as Visita).only).toEqual(['entradas', 'flash', 'errors']);
    expect(linha(3).getByText('Confirmado')).toBeTruthy();
    expect((linha(3).getByRole('button', { name: 'Confirmar' }) as HTMLButtonElement).disabled).toBe(true);
  });

  it('UC-OAG-03 · cancelar pergunta antes de pedir', () => {
    tela([e()]);
    fireEvent.click(linha(1).getByRole('button', { name: 'Cancelar' }));
    expect(post).not.toHaveBeenCalled();
    fireEvent.click(screen.getByRole('button', { name: 'Cancelar entrada' }));
    expect(post.mock.calls[0]?.[0]).toBe('/oficina-auto/agenda/1/cancelar');
  });

  it('UC-OAG-04 · hoje, a ação é abrir a OS da entrada, e a linha leva ao veículo', () => {
    tela([e()]);
    expect(linha(1).getByText('Chegou, abrir OS').getAttribute('href')).toBe('/oficina-auto/ordens-servico/create?agendamento=1');
    expect(linha(1).getByText('Volvo FMX 460').closest('a')?.getAttribute('href')).toBe('/oficina-auto/veiculos/7');
  });

  it('UC-OAG-07 · quem só consulta vê a lista sem nenhuma ação', () => {
    tela([e()], { pode_agir: false, pode_ver_veiculo: false });
    expect(linha(1).getByText('Cliente Teste')).toBeTruthy();
    expect(linha(1).queryAllByRole('button')).toHaveLength(0);
    expect(linha(1).queryAllByRole('link')).toHaveLength(0);
    expect(screen.queryByRole('button', { name: 'Marcar entrada' })).toBeNull();
  });

  it('UC-OAG-09 · box e mecânico só aparecem com a função ligada', () => {
    tela([e({ box: 'Box 1', mecanico: 'Ana', duracao_min: 90 })], { boxes: null });
    expect(linha(1).queryByRole('button', { name: 'Remarcar' })).toBeNull();
    cleanup();
    tela([e({ box: 'Box 1', mecanico: 'Ana', duracao_min: 90 }), e({ id: 2, dia: '2026-12-28' })], { boxes: ['Box 1'] });
    expect(linha(1).getByText('Box 1 · Ana · 1 h 30 min')).toBeTruthy();
    fireEvent.click(linha(1).getByRole('button', { name: 'Remarcar' }));
    expect(screen.getByRole('dialog', { name: 'Remarcar' })).toBeTruthy();
    fireEvent.click(screen.getByRole('button', { name: 'Voltar' }));
    expect(linha(1).queryByRole('button', { name: 'Não veio' })).toBeNull();
    fireEvent.click(dia(/Não vieram/));
    expect(linha(2).getByRole('button', { name: 'Não veio' })).toBeTruthy();
  });
});

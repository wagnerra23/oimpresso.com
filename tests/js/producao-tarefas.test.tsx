// @covers-us US-PCP-037
// Aba Tarefas da Produção (US-PCP-037). Fonte: UC-PCTAR-01 a 08 de
// Modules/Producao/Resources/js/Pages/Producao/Tarefas/Index.casos.md.
//
// O que mede: como a tela agrupa, avisa e busca, e o que manda ao servidor em cada mudança (um campo por pedido, clique duplo,
// desfazer). O que NÃO prova: quem vê, quem pode e a gravação (ProducaoTarefasContratoTest).
import { act, fireEvent, render, screen, waitFor, within } from '@testing-library/react';
import type { ReactNode } from 'react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

const { json, reload, toast } = vi.hoisted(() => ({ json: vi.fn(), reload: vi.fn(), toast: { success: vi.fn(), error: vi.fn() } }));
vi.mock('sonner', () => ({ toast }));
vi.mock('@inertiajs/react', () => ({ Deferred: ({ children }: { children: ReactNode }) => children, router: { reload, on: () => () => {} } }));
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: { children: ReactNode }) => children }));
vi.mock('@/Components/PageHeader', () => ({ PageHeader: () => null }));
vi.mock('../../Modules/Producao/Resources/js/Pages/Producao/_components/ProducaoAbas', () => ({ default: () => null }));
vi.mock('../../Modules/Producao/Resources/js/Pages/Producao/Quadro/_lib/json', () => ({ json }));

import TarefasIndex from '../../Modules/Producao/Resources/js/Pages/Producao/Tarefas/Index';
import { depoisDaOs, ordem, porOs, type OsDaLinha, type Tarefa } from '../../Modules/Producao/Resources/js/Pages/Producao/Tarefas/_components/tipos';

const H = '2026-10-15';
const tudo = { andar: true, assumir: false, editar: true, pessoas: true };
const os = (extra: Partial<OsDaLinha> = {}): OsDaLinha => ({ tipo: 'cv', id: 3, numero: 'OS-3', cliente: 'Padaria São João', href: '/comunicacao-visual/ordens/3', prazo: '2026-10-20', ...extra });
const tarefa = (id: number, titulo: string, extra: Partial<Tarefa> = {}): Tarefa => ({ id, ref: `T-${id}`, titulo, prazo: H, situacao: 'new', prioridade: 'medium',
  pessoas: [{ id: 2, nome: 'Paula' }], comentarios: 0, os: null, os_oculta: false, pode: tudo, ...extra });
const abrir = (itens: Tarefa[], extra: object = {}, lista: object = {}) => render(<TarefasIndex {...({ hoje: H, eu: 1, coordena: true, disponivel: true, pode: { criar: true, atribuir: true },
  tarefas: { itens, por_os: {}, teto: null, teto_feitas: null, ...lista }, pessoas: [{ id: 1, nome: 'Diego' }, { id: 2, nome: 'Paula' }], ordens: [], ...extra } as any)} />); // eslint-disable-line @typescript-eslint/no-explicit-any
const secao = (nome: string) => within(screen.getByRole('region', { name: nome }));

beforeEach(() => { json.mockReset(); reload.mockReset(); toast.success.mockReset(); toast.error.mockReset(); });
afterEach(() => vi.useRealTimers());

describe('UC-PCTAR-01 · por prazo, por OS e busca', () => {
  it('separa atrasadas, para hoje e próximas, e no mesmo dia a urgente vem antes', () => {
    abrir([tarefa(1, 'Média de hoje'), tarefa(2, 'Urgente de hoje', { prioridade: 'urgent' }), tarefa(3, 'Vencida', { prazo: '2026-10-14' }), tarefa(4, 'Depois', { prazo: '2026-10-16' }), tarefa(5, 'Antiga', { prazo: null, prioridade: null })]);
    expect(secao('Para hoje').getAllByRole('checkbox').map((c) => c.getAttribute('aria-label'))).toEqual(['Concluir Urgente de hoje', 'Concluir Média de hoje']);
    expect(secao('Atrasadas').getByText('Vencida')).toBeTruthy();
    expect(secao('Próximas').getByText('Depois')).toBeTruthy();
    expect(secao('Sem prazo').getByText('Antiga')).toBeTruthy();
  });

  it('por OS mostra quantas foram concluídas e o prazo, a que vence antes primeiro e as sem OS no fim', () => {
    const g = porOs([tarefa(1, 'a', { os: os() }), tarefa(2, 'b'), tarefa(3, 'c', { os: os({ id: 4, numero: 'OS-4', prazo: '2026-10-18' }) }), tarefa(4, 'd', { os_oculta: true })], { 'cv:3': { feitas: 2, total: 5 } });
    expect(g.map((x) => x.titulo)).toEqual(['OS-4', 'OS-3', 'Em OS que você não pode abrir', 'Sem OS']);
    expect(g[1]?.nota).toBe('2 de 5 concluídas · prazo da OS 20/10');
  });

  it('o aviso da OS só aparece quando a tarefa em aberto vence depois do prazo dela', () => {
    expect(depoisDaOs(tarefa(1, 'x', { os: os(), prazo: '2026-10-20' }))).toBeNull();
    expect(depoisDaOs(tarefa(1, 'x', { os: os(), prazo: '2026-10-21' }))).toBe('2026-10-20');
    expect(depoisDaOs(tarefa(1, 'x', { os: os(), prazo: '2026-10-21', situacao: 'completed' }))).toBeNull();
    abrir([tarefa(1, 'Instalar', { os: os(), prazo: '2026-10-21' })]);
    expect(screen.getByText('Vence depois do prazo da OS, 20/10')).toBeTruthy();
  });

  it('a busca acha pela tarefa, pela OS e pelo cliente sem acento', () => {
    abrir([tarefa(1, 'Separar chapas', { os: os() }), tarefa(2, 'Comprar fita')]);
    const campo = screen.getByRole('searchbox');
    for (const q of ['sao joao', 'os-3', 'SEPARAR']) {
      fireEvent.change(campo, { target: { value: q } });
      expect(screen.getByText('Separar chapas')).toBeTruthy();
      expect(screen.queryByText('Comprar fita')).toBeNull();
    }
    fireEvent.change(campo, { target: { value: 'zzz' } });
    expect(screen.getByText('Nada com "zzz"')).toBeTruthy();
  });

  it('a lista cortada diz isso, e a OS que a pessoa não vê não mostra número', () => {
    abrir([tarefa(1, 'x', { os_oculta: true })], {}, { teto: 300 });
    expect(screen.getByRole('note').textContent).toContain('300');
    expect(screen.getByText('Em uma OS que você não pode abrir')).toBeTruthy();
    expect(ordem(tarefa(1, 'a', { prazo: null }), tarefa(2, 'b'))).toBeGreaterThan(0);
  });
});

describe('UC-PCTAR-03 · concluir e desfazer', () => {
  it('clique duplo conclui uma vez; Desfazer volta à situação de antes sem pedir motivo', async () => {
    const parada = tarefa(7, 'Soldar', { situacao: 'on_hold' });
    json.mockResolvedValue({ tarefa: { ...parada, situacao: 'completed', descricao: null, notas: [] } });
    abrir([parada]);
    const c = screen.getByRole('checkbox', { name: 'Concluir Soldar' });
    fireEvent.click(c); fireEvent.click(c);
    await waitFor(() => expect(toast.success).toHaveBeenCalled());
    expect(json.mock.calls).toEqual([['PUT', '/producao/tarefas/7/situacao', { situacao: 'completed' }]]);
    expect(screen.queryByText('Soldar')).toBeNull(); // foi para as concluídas, recolhidas
    json.mockResolvedValue({ tarefa: { ...parada, descricao: null, notas: [] } });
    await act(async () => { toast.success.mock.calls[0]?.[1].action.onClick(); });
    expect(json).toHaveBeenLastCalledWith('PUT', '/producao/tarefas/7/situacao', { situacao: 'on_hold', desfazer: true });
    expect(await screen.findByText('Soldar')).toBeTruthy();
  });

  it('a recusa do servidor aparece e a tarefa fica como estava', async () => {
    json.mockRejectedValue(new Error('Você não tem permissão para mudar esta tarefa.'));
    abrir([tarefa(7, 'Soldar')]);
    fireEvent.click(screen.getByRole('checkbox', { name: 'Concluir Soldar' }));
    await waitFor(() => expect(toast.error).toHaveBeenCalledWith('Você não tem permissão para mudar esta tarefa.'));
    expect(screen.getByText('Soldar')).toBeTruthy();
    expect(reload).toHaveBeenCalledWith({ only: ['tarefas'] });
  });
});

describe('UC-PCTAR-05 · o prazo grava sozinho', () => {
  it('digitar a data grava uma vez, com o dia final, e ano pela metade não grava', async () => {
    vi.useFakeTimers();
    json.mockResolvedValue({ tarefa: null });
    abrir([tarefa(7, 'Soldar')]);
    const campo = screen.getByLabelText('Prazo de Soldar');
    for (const v of ['0202-10-18', '2026-10-01', '2026-10-18']) fireEvent.change(campo, { target: { value: v } });
    expect(json).not.toHaveBeenCalled();
    await act(async () => { vi.advanceTimersByTime(800); });
    expect(json.mock.calls).toEqual([['PUT', '/producao/tarefas/7/prazo', { prazo: '2026-10-18' }]]);
  });

  it('sair do campo grava na hora; sem permissão não há campo', async () => {
    json.mockResolvedValue({ tarefa: null });
    abrir([tarefa(7, 'Soldar'), tarefa(8, 'Colar', { pode: { ...tudo, editar: false, pessoas: false } })]);
    expect(screen.queryByLabelText('Prazo de Colar')).toBeNull();
    fireEvent.change(screen.getByLabelText('Prazo de Soldar'), { target: { value: '2026-10-19' } });
    fireEvent.blur(screen.getByLabelText('Prazo de Soldar'));
    await waitFor(() => expect(json).toHaveBeenCalledTimes(1));
  });
});

describe('UC-PCTAR-06 · quem não coordena', () => {
  const orfa = tarefa(9, 'Varrer', { pessoas: [], pode: { andar: false, assumir: true, editar: false, pessoas: false } });
  it('vê as sem responsável à parte e assume; não tem filtro de responsável', async () => {
    json.mockResolvedValue({ tarefa: { ...orfa, pessoas: [{ id: 1, nome: 'Diego' }], pode: { ...tudo, editar: false, pessoas: false }, descricao: null, notas: [] } });
    abrir([orfa, tarefa(1, 'Minha', { pessoas: [{ id: 1, nome: 'Diego' }], pode: { ...tudo, editar: false, pessoas: false } })], { coordena: false, pode: { criar: false, atribuir: false } });
    expect(screen.queryByRole('combobox', { name: 'Responsável' })).toBeNull();
    expect(screen.queryByRole('button', { name: 'Nova tarefa' })).toBeNull();
    expect(secao('Sem responsável').queryByRole('checkbox')).toBeNull();
    fireEvent.click(secao('Sem responsável').getByRole('button', { name: 'Eu faço Varrer' }));
    await waitFor(() => expect(json).toHaveBeenCalledWith('POST', '/producao/tarefas/9/assumir', {}));
    expect(await screen.findByRole('checkbox', { name: 'Concluir Varrer' })).toBeTruthy();
    expect(screen.queryByRole('region', { name: 'Sem responsável' })).toBeNull();
  });
});

describe('UC-PCTAR-04 · a tarefa aberta', () => {
  it('parar pede o motivo antes de gravar; comentar manda uma chave', async () => {
    const t = tarefa(7, 'Soldar', { os: os() });
    json.mockResolvedValue({ tarefa: { ...t, descricao: 'Com solda fria', notas: [{ id: 1, quem: 'Paula', quando: `${H} 09:30`, texto: 'Falta gás' }] } });
    abrir([t]);
    fireEvent.click(screen.getByRole('button', { name: 'Soldar' }));
    const f = within(await screen.findByRole('dialog'));
    expect(await f.findByText('Falta gás')).toBeTruthy();
    expect(f.getByText('Com solda fria')).toBeTruthy();
    fireEvent.click(f.getByRole('radio', { name: 'Parada' }));
    expect(json).toHaveBeenCalledTimes(1);
    const marcar = f.getByRole('button', { name: 'Marcar como parada' });
    expect((marcar as HTMLButtonElement).disabled).toBe(true);
    fireEvent.change(f.getByLabelText('Por que parou?'), { target: { value: 'Sem gás' } });
    await act(async () => { fireEvent.click(marcar); });
    expect(json).toHaveBeenLastCalledWith('PUT', '/producao/tarefas/7/situacao', { situacao: 'on_hold', motivo: 'Sem gás' });
    fireEvent.change(f.getByLabelText('Escrever um comentário'), { target: { value: 'Chega amanhã' } });
    await act(async () => { fireEvent.click(f.getByRole('button', { name: 'Comentar' })); });
    expect(json).toHaveBeenLastCalledWith('POST', '/producao/tarefas/7/comentarios', { texto: 'Chega amanhã', chave: expect.stringMatching(/^[0-9a-f-]{36}$/) });
  });
});

describe('UC-PCTAR-02 e 08 · criar e empresa sem o módulo', () => {
  it('clique duplo manda um pedido só, e o reenvio depois da falha leva a mesma chave', async () => {
    json.mockRejectedValue(new Error('Não foi possível concluir.'));
    abrir([]);
    fireEvent.click(screen.getByRole('button', { name: 'Nova tarefa' }));
    fireEvent.change(screen.getByLabelText('O que precisa ser feito'), { target: { value: 'Separar chapas' } });
    const f = screen.getByRole('form', { name: 'Nova tarefa' });
    fireEvent.submit(f); fireEvent.submit(f);
    await screen.findByText('Não foi possível concluir.');
    expect(json).toHaveBeenCalledTimes(1);
    expect(json.mock.calls[0]?.[2]).toMatchObject({ titulo: 'Separar chapas', prazo: H, responsavel_id: null, os: null });
    json.mockResolvedValue({ tarefa: { ...tarefa(20, 'Separar chapas'), descricao: null, notas: [] } });
    await act(async () => { fireEvent.submit(f); });
    expect(json.mock.calls[1]?.[2].chave).toBe(json.mock.calls[0]?.[2].chave);
    expect(await screen.findByText('Separar chapas')).toBeTruthy();
    expect(screen.queryByRole('form', { name: 'Nova tarefa' })).toBeNull();
  });

  it('sem o módulo de tarefas no plano, a aba explica', () => {
    abrir([], { disponivel: false, tarefas: undefined });
    expect(screen.getByText('As tarefas não estão no seu plano')).toBeTruthy();
    expect(screen.queryByRole('button', { name: 'Nova tarefa' })).toBeNull();
  });
});

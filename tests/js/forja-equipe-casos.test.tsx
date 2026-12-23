/**
 * Equipe · prazo recusado no Planejamento (UC-RGT-14) e lista cortada em 500 (UC-TRAB-20).
 *
 * Âncora: Gantt.casos.md e Trabalho/Index.casos.md. O Gantt da lib é trocado por um que só entrega o
 * evento de arrastar; os props têm a forma que os controllers da Forja entregam, escrita à mão.
 */
import { afterEach, describe, expect, it, vi } from 'vitest';
import { cleanup, render, screen } from '@testing-library/react';

const { patch, reload, erro, eventos } = vi.hoisted(() => ({
  patch: vi.fn(), reload: vi.fn(), erro: vi.fn(),
  eventos: {} as Record<string, (ev: unknown) => void>,
}));

vi.mock('@inertiajs/react', () => ({
  Head: () => null,
  Link: ({ children, href }: { children: React.ReactNode; href: string }) => <a href={href}>{children}</a>,
  Deferred: ({ children }: { children: React.ReactNode }) => <>{children}</>,
  router: { patch, reload, get: vi.fn(), on: vi.fn(() => () => {}) },
  usePage: () => ({ props: { errors: {}, shell: { menu: [] } }, url: '/forja/trabalho' }),
}));
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: { children: React.ReactNode }) => <div>{children}</div> }));
vi.mock('sonner', () => ({ toast: { error: erro, success: vi.fn() } }));
vi.mock('@svar-ui/react-gantt/style.css', () => ({}));
vi.mock('@svar-ui/react-gantt', () => ({
  Gantt: ({ init }: { init?: (api: unknown) => void }) => {
    init?.({ on: (nome: string, fn: (ev: unknown) => void) => { eventos[nome] = fn; }, exec: vi.fn(), getState: () => ({}) });
    return <div data-testid="gantt" />;
  },
}));

import Gantt from '../../Modules/Forja/Resources/js/Pages/Forja/Roadmap/Gantt';
import Trabalho from '../../Modules/Forja/Resources/js/Pages/Forja/Trabalho/Index';

afterEach(() => { cleanup(); patch.mockReset(); reload.mockReset(); erro.mockReset(); });

const tarefa = {
  id: 7, task_id: 'EQT-7', identifier: 'EQT-7', module: 'Forja', title: 'Tarefa', description: null, status: 'todo',
  owner: null, priority: 'p2', type: 'story', estimate_h: null, story_points: null, parent_task_id: null,
  cycle_id: null, project_id: null, blocked_by: [], due_date: '2027-03-10', started_at: '2027-03-01',
  completed_at: null, created_at: '2027-03-01', updated_at: '2027-03-01',
};

describe('Planejamento · prazo recusado', () => {
  it('UC-RGT-14 · avisa com o motivo do servidor e relê o prazo gravado', () => {
    const props = {
      cycles: [], tasks: [tarefa], owners: [], modules: [], active_cycle_id: null, can_edit: true,
      filters: { cycle: null, owner: null, priority: null, module: null },
    };
    render(<Gantt {...(props as unknown as React.ComponentProps<typeof Gantt>)} />);

    eventos['update-task']!({ id: 7, task: { end: new Date(2040, 0, 1) } });
    expect(patch).toHaveBeenCalledTimes(1);
    expect(erro).not.toHaveBeenCalled();

    patch.mock.calls[0]![2].onError({ due_date: 'O prazo precisa ficar entre 2000 e 2037.' });
    expect(erro).toHaveBeenCalledWith('O prazo precisa ficar entre 2000 e 2037.');
    expect(reload).toHaveBeenCalledWith({ only: ['tasks'] });
  });
});

describe('Lista · corte em 500', () => {
  const montar = (total: number, mostradas: number) => {
    const props = {
      titulo: 'Trabalho', subtitle: '', filtros: {}, sorts: ['rank'], statuses: [], grupos: ['prioridade'], papeis: [],
      tasks: [], frentes: {}, filtrosGantt: [],
      kpis: { total, mostradas, ativas: 0, p0: 0, fazendo: 0, bloqueadas: 0, sem_dono: 0, atrasadas: 0 },
    };
    render(<Trabalho {...(props as unknown as React.ComponentProps<typeof Trabalho>)} />);
  };

  it('UC-TRAB-20 · com 501 tarefas a tela diz que mostra 500', () => {
    montar(501, 500);
    expect(screen.getByTestId('trabalho-corte').textContent).toBe('Mostrando as primeiras 500 de 501 tarefas. Busque para ver as outras.');
  });

  it('UC-TRAB-20 · com 500 não há aviso', () => {
    montar(500, 500);
    expect(screen.queryByTestId('trabalho-corte')).toBeNull();
  });
});

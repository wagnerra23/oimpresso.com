// Essentials — "hoje" é o dia de Brasília, também depois das 21h.
//
// Cobre UC-EHOL-06, UC-HRM-36, UC-EREM-06 e UC-ETDC-04. Feriado, licença, lembrete e tarefa nasciam com a data de amanhã.
// O relógio e o porquê estão em ./apoio/noite-em-brasilia.
//
// Comando: npx vitest run tests/js/essentials-hoje-no-fuso-do-brasil.test.tsx

import { describe, expect, it, vi } from 'vitest';
import { fireEvent, render, screen, waitFor, within } from '@testing-library/react';
import { HOJE, campo, noiteEmBrasilia, ultimoEnvio } from './apoio/noite-em-brasilia';

vi.mock('@inertiajs/react', async () => (await import('./apoio/noite-em-brasilia')).inertiaFalso());
vi.mock('@/Layouts/AppShellV2', async () => (await import('./apoio/noite-em-brasilia')).shellFalso());
vi.mock('@/Pages/Essentials/_components/EssentialsFalhaDeCarga', () => ({ default: ({ children }: { children: React.ReactNode }) => <>{children}</> }));
vi.mock('sonner', () => ({ toast: { success: vi.fn(), error: vi.fn() } }));

import HolidaysIndex from '@/Pages/Essentials/Holidays/Index';
import LicencasIndex from '@/Pages/Essentials/Licencas/Index';
import RemindersIndex from '@/Pages/Essentials/Reminders/Index';
import TodoCreate from '@/Pages/Essentials/Todo/Create';

const datasDoDialogo = () => [...screen.getByRole('dialog').querySelectorAll<HTMLInputElement>('input[type="date"]')].map((i) => i.value);

describe('Essentials · às 22h de Brasília, "hoje" ainda é hoje', () => {
  noiteEmBrasilia('UC-EHOL-06');

  it('UC-EHOL-06 o feriado novo começa e termina hoje', () => {
    render(<HolidaysIndex holidays={[]} locations={[]} filtros={{ location_id: null, start_date: null, end_date: null }} can_manage />);
    fireEvent.click(screen.getByRole('button', { name: /Cadastrar o primeiro feriado/ }));
    expect(datasDoDialogo()).toEqual([HOJE, HOJE]);
  });

  it('UC-EREM-06 o lembrete novo nasce com a data de hoje', () => {
    render(<RemindersIndex reminders={[]} repeats={[{ value: 'one_time', label: 'Uma vez' }]} />);
    fireEvent.click(screen.getByRole('button', { name: /Criar o primeiro lembrete/ }));
    expect(datasDoDialogo()[0]).toBe(HOJE);
  });

  it('UC-HRM-36 o pedido de licença sugere e envia a data de hoje', async () => {
    const pedidos: Record<string, unknown>[] = [];
    vi.stubGlobal('fetch', vi.fn(async (_u: string, init?: RequestInit) => {
      pedidos.push(JSON.parse(String(init?.body ?? '{}')));
      return { ok: true, status: 200, json: async () => ({ success: true }) };
    }));
    render(
      <LicencasIndex
        licencas={{ data: [], total: 0, current_page: 1, last_page: 1, links: [] }} tipos={[{ id: 1, label: 'Férias', limite: 30, intervalo: 'year' }]}
        colaboradores={[]} kpis={{ pendentes: 0, aprovadas: 0, tipos: 1 }} saldos={[]}
        filtros={{ busca: null, status: null, leave_type: null, user_id: null, start_date: null, end_date: null }}
        permissoes={{ ver_todos: true, aprovar: true, excluir: true, criar_para_terceiros: false }}
        situacoes={[]} hoje={HOJE} date_format="d/m/Y"
      />,
    );
    fireEvent.click(screen.getAllByRole('button', { name: /Pedir licença/ })[0]!);
    expect(datasDoDialogo()).toEqual([HOJE, HOJE]);
    fireEvent.keyDown(within(screen.getByRole('dialog')).getAllByRole('combobox')[0]!, { key: 'ArrowDown' });
    fireEvent.click(screen.getByRole('option', { name: /Férias/ }));
    fireEvent.click(within(screen.getByRole('dialog')).getByRole('button', { name: /Registrar|Enviar|Pedir/ }));
    await waitFor(() => expect(pedidos).toHaveLength(1));
    expect(pedidos[0]).toMatchObject({ start_date: '20/12/2026', end_date: '20/12/2026' });
  });

  it('UC-ETDC-04 a tarefa nova é enviada com a data de hoje', () => {
    const { container } = render(<TodoCreate users={[]} statuses={[]} priorities={[]} can={{ add: true, edit: true, delete: true, assign: true }} />);
    fireEvent.change(campo('todo-task'), { target: { value: 'Tarefa de teste' } });
    fireEvent.submit(container.querySelector('form')!);
    expect(ultimoEnvio()).toMatchObject({ url: '/essentials/todo', dados: { date: HOJE } });
  });
});

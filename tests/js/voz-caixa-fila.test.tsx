// /voz-do-cliente — fila de chamados e chamado aberto (UC-VOZ-19 a UC-VOZ-25, [W] 2026-12-22).

import { afterEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen, within } from '@testing-library/react';

const { reload, post, pagina } = vi.hoisted(() => ({
  reload: vi.fn(), post: vi.fn(), pagina: { ghosts: [] as { key: string; label: string; href: string }[] },
}));

vi.mock('@inertiajs/react', async (original) => ({
  ...(await original<typeof import('@inertiajs/react')>()),
  Head: () => null,
  Deferred: ({ children }: { children: React.ReactNode }) => <>{children}</>,
  Link: ({ children, href, role, 'aria-selected': sel }: Record<string, unknown> & { children?: React.ReactNode }) => (
    <a href={href as string} role={role as string} aria-selected={sel as boolean}>{children}</a>
  ),
  router: { reload, post, get: vi.fn() },
  usePage: () => ({ url: '/voz-do-cliente', props: { shell: { menu: [{ label: 'Chamados', ghosts: pagina.ghosts }] } } }),
}));
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: { children: React.ReactNode }) => <>{children}</> }));

import Caixa from '@/Pages/VozDoCliente/Caixa';

const chamado = (id: number, extra = {}) => ({
  id, empresa: 'Empresa A', quando: new Date(Date.now() - 50 * 36e5).toISOString(), autor: 'Ana', texto: `texto ${id}`,
  onde: '/sells/create', tela: null, tipo: 'problema', canal: 'sistema', severidade: 1, status: 'pending' as 'pending' | 'triaged' | 'closed', us: null as string | null, ...extra,
});
const abrir = (data: ReturnType<typeof chamado>[], extra = {}) =>
  render(
    <Caixa
      filtro={null}
      todas_empresas
      limiar_alta={3}
      contagem={{ total: data.length, pending: data.length, triaged: 0, closed: 0, alta: 1 }}
      mais_antigo={data[0].quando}
      sinais={{ data, total: data.length, current_page: 1, last_page: 1, from: 1, to: data.length, links: [], ...extra }}
    />,
  );

afterEach(() => { cleanup(); post.mockClear(); pagina.ghosts = []; });

describe('UC-VOZ-20 · fila e chamado aberto', () => {
  it('abre o primeiro da fila e troca ao clicar em outro', () => {
    abrir([chamado(1), chamado(2)]);
    expect(within(screen.getByRole('article', { name: 'Chamado 1' })).getByText('texto 1')).toBeTruthy();
    fireEvent.click(screen.getByRole('button', { name: /texto 2/ }));
    expect(within(screen.getByRole('article', { name: 'Chamado 2' })).getByText('texto 2')).toBeTruthy();
    expect(screen.queryByRole('article', { name: 'Chamado 1' })).toBeNull();
  });

  it.each(['javascript:alert(1)', '//fora.example/x', '/\\fora.example', 'https://fora.example'])(
    'não transforma %s em link',
    (onde) => {
      abrir([chamado(1, { onde })]);
      expect(screen.queryByRole('link', { name: /Abrir esta tela/ })).toBeNull();
    },
  );

  it('caminho do próprio sistema vira link', () => {
    abrir([chamado(1)]);
    expect(screen.getByRole('link', { name: /Abrir esta tela/ }).getAttribute('href')).toBe('/sells/create');
  });

  it('pagina a fila sem recarregar o resto', () => {
    abrir([chamado(1)], { last_page: 2 });
    fireEvent.click(screen.getByRole('button', { name: 'Próxima' }));
    expect(reload).toHaveBeenCalledWith({ data: { page: 2 }, only: ['sinais'] });
  });
});

describe('UC-VOZ-19 · o topo', () => {
  it('diz quantos esperam, há quanto tempo e quantos são graves', () => {
    abrir([chamado(1), chamado(2)]);
    expect(screen.getByText('2 pendentes · o mais antigo há 2 dias · 1 de gravidade alta')).toBeTruthy();
  });
});

describe('UC-VOZ-21 · aceitar', () => {
  it('pede o título e manda aceitar com ele', () => {
    abrir([chamado(1)]);
    fireEvent.click(screen.getByRole('button', { name: 'Aceitar' }));
    const caixa = within(screen.getByRole('dialog', { name: 'Aceitar o chamado 1' }));
    const confirmar = caixa.getByRole('button', { name: 'Aceitar chamado' }) as HTMLButtonElement;
    expect(confirmar.disabled).toBe(true);
    fireEvent.change(caixa.getByRole('textbox'), { target: { value: 'Corrigir o total' } });
    fireEvent.click(confirmar);
    expect(post.mock.calls[0]!.slice(0, 2)).toEqual(['/voz-do-cliente/1/aceitar', { titulo: 'Corrigir o total' }]);
  });

  it.each([
    [true, 'Espera aprovação', 'Ver em Aprovar', '/forja/aprovacoes'],
    [false, 'Em andamento', 'Ver em andamento', '/forja/trabalho?q=CHAM-1'],
  ])('aceito (espera aprovação: %s) diz onde está e leva até lá', (espera, selo, texto, href) => {
    pagina.ghosts = [{ key: 'andamento', label: 'Em andamento', href: '/forja/trabalho' }];
    abrir([chamado(1, { status: 'triaged', us: 'CHAM-1', espera_aprovacao: espera })]);
    const aberto = within(screen.getByRole('article', { name: 'Chamado 1' }));
    expect(aberto.getByText(selo)).toBeTruthy();
    expect(aberto.getByRole('link', { name: texto }).getAttribute('href')).toBe(href);
    expect(aberto.queryByRole('button', { name: 'Fechar' })).toBeNull();
  });

  it('quem não abre as telas da equipe não recebe link para elas', () => {
    abrir([chamado(1, { status: 'triaged', us: 'CHAM-1' })]);
    expect(screen.queryByRole('link', { name: 'Ver em andamento' })).toBeNull();
    expect(screen.queryByText('Da equipe')).toBeNull();
  });
});

describe('UC-VOZ-24 · fechar e reabrir', () => {
  it('fechar manda o motivo, e fechado só oferece reabrir', () => {
    abrir([chamado(1)]);
    fireEvent.click(screen.getByRole('button', { name: 'Fechar' }));
    const caixa = within(screen.getByRole('dialog', { name: 'Fechar o chamado 1' }));
    fireEvent.click(caixa.getByRole('radio', { name: 'Duplicado' }));
    fireEvent.click(caixa.getByRole('button', { name: 'Fechar chamado' }));
    expect(post.mock.calls[0]!.slice(0, 2)).toEqual(['/voz-do-cliente/1/fechar', { motivo: 'duplicado' }]);
    cleanup();

    abrir([chamado(2, { status: 'closed' })]);
    expect(screen.queryByRole('button', { name: 'Aceitar' })).toBeNull();
    fireEvent.click(screen.getByRole('button', { name: 'Reabrir' }));
    expect(post.mock.calls[1]![0]).toBe('/voz-do-cliente/2/reabrir');
  });
});

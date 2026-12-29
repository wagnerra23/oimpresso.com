/**
 * UC-SB-22 · UC-JPAIN-38 — a Jana e "Decisões do dia" não brigam mais no menu.
 *
 * Origem: produção em 2026-12-14. As duas entradas são do grupo `ia`; a de "Decisões do dia"
 * vem antes e não tem abas. Resultado medido: a Jana sem barra de abas e nenhum link ao Gerente.
 * Contratos: `Components/cockpit/Sidebar.casos.md` e `Pages/Jana/Index.casos.md`.
 */
import { afterEach, describe, expect, it, vi } from 'vitest';
import { cleanup, render } from '@testing-library/react';

const DECISOES = { label: 'Decisões do dia', href: '/forja/motor', group: 'ia' };
const JANA = {
  label: 'Jana',
  group: 'ia',
  ghosts: [
    { key: 'dashboard', label: 'Painel', href: '/ia' },
    { key: 'decisoes', label: 'Decisões', href: '/forja/motor' },
    { key: 'copiloto', label: 'Conversa', href: '/ia/conversa' },
    { key: 'alertas', label: 'Alertas', href: '/ia/alertas' },
    { key: 'acoes', label: 'Ações', href: '/ia/acoes' },
    { key: 'memorias', label: 'Memória', href: '/ia/memoria' },
    { key: 'plataforma', label: 'Plataforma', href: '/ia/superadmin/metas' },
  ],
};
const VISAO = { label: 'Visão geral', href: '/home', group: 'landing' };

const shell = vi.hoisted(() => ({ atual: {} as Record<string, unknown> }));
vi.mock('@inertiajs/react', () => ({
  usePage: () => ({ url: '/ia', props: { shell: shell.atual } }),
  router: { reload: vi.fn(), get: vi.fn(), visit: vi.fn() },
  Link: ({ href, children, ...rest }: { href: string; children?: React.ReactNode }) => (
    <a href={href} {...rest}>{children}</a>
  ),
}));

import { SidebarMenu } from '@/Components/cockpit/Sidebar';
import JanaSubNav from '@/Pages/Jana/_shared/JanaSubNav';

afterEach(cleanup);

const topoAberto = () =>
  Array.from(document.querySelectorAll<HTMLAnchorElement>('.sb-shortcuts .sb-shortcut')).map(
    (a) => [a.querySelector('.label')?.textContent, a.getAttribute('href')]
  );
const topoRecolhido = () =>
  Array.from(document.querySelectorAll<HTMLAnchorElement>('.sb-menu-rail > a.sb-rail-btn')).map(
    (a) => [a.getAttribute('data-tip'), a.getAttribute('href')]
  );

describe('UC-SB-23 · a Jana mostra quantas decisões esperam', () => {
  const abrir = (counts: object, mode?: 'rail') => {
    shell.atual = { shortcuts: { ia: true, atendimento: false }, sidebar_counts: { atendimento: 0, tarefas: 0, chat: 5, ...counts } };
    render(<SidebarMenu items={[VISAO, JANA]} mode={mode} />);
  };

  it('UC-SB-23: número no menu aberto, bolinha no recolhido; avisos internos não entram na conta', () => {
    abrir({ jana: 3 });
    expect(document.querySelector('.sb-shortcuts .badge')?.textContent).toBe('3');
    cleanup();
    abrir({ jana: 3 }, 'rail');
    expect(document.querySelectorAll('.sb-rail-dot-badge')).toHaveLength(1);
  });

  it('UC-SB-23: sem decisão esperando, ou sem ser dono, não há número', () => {
    abrir({ jana: 0 });
    expect(document.querySelector('.sb-shortcuts .badge')).toBeNull();
    cleanup();
    abrir({});
    expect(document.querySelector('.sb-shortcuts .badge')).toBeNull();
  });
});

describe('UC-SB-22 · atalho da Jana no topo do menu', () => {
  it('UC-SB-22: com a Jana, "Decisões do dia" não vira segundo atalho', () => {
    shell.atual = { shortcuts: { ia: true, tarefas: true, atendimento: false } };
    const esperado = [['Jana', '/ia/dashboard'], ['Visão geral', '/home']];

    render(<SidebarMenu items={[VISAO, DECISOES, JANA]} />);
    expect(topoAberto()).toEqual(esperado);
    cleanup();
    render(<SidebarMenu items={[VISAO, DECISOES, JANA]} mode="rail" />);
    expect(topoRecolhido()).toEqual(esperado);
  });

  it('UC-SB-22: sem a Jana, o dono acha "Decisões do dia" no topo', () => {
    shell.atual = { shortcuts: { ia: false, tarefas: true, atendimento: false } };
    const esperado = [['Visão geral', '/home'], ['Decisões do dia', '/forja/motor']];

    render(<SidebarMenu items={[VISAO, DECISOES]} />);
    expect(topoAberto()).toEqual(esperado);
    cleanup();
    render(<SidebarMenu items={[VISAO, DECISOES]} mode="rail" />);
    expect(topoRecolhido()).toEqual(esperado);
  });
});

describe('UC-JPAIN-38 · barra de abas da Jana', () => {
  it('UC-JPAIN-38: aparece inteira mesmo com "Decisões do dia" antes dela no menu', () => {
    shell.atual = { menu: [DECISOES, JANA] };
    render(<JanaSubNav active="dashboard" hidePrimary />);

    const abas = Array.from(document.querySelectorAll<HTMLElement>('[role="tab"]'));
    expect(abas.map((a) => a.textContent?.trim())).toEqual([
      'Painel', 'Decisões', 'Conversa', 'Alertas', 'Ações', 'Memória', 'Plataforma',
    ]);
    expect(abas[1]?.getAttribute('href')).toBe('/forja/motor');
  });
});

describe('UC-SB-25 · na tela única, o atalho Jana é o item atual', () => {
  afterEach(() => window.history.replaceState(null, '', '/'));

  it('UC-SB-25: em /ia/unica só o atalho Jana leva aria-current; em /ia/alertas o atalho não marca', () => {
    shell.atual = { shortcuts: { ia: true, atendimento: false }, sidebar_counts: {} };
    window.history.replaceState(null, '', '/ia/unica');
    render(<SidebarMenu items={[VISAO, JANA]} />);
    const marcados = document.querySelectorAll('[aria-current="page"]');
    expect(marcados).toHaveLength(1);
    expect(marcados[0]?.querySelector('.label')?.textContent).toBe('Jana');
    expect(marcados[0]?.classList.contains('active')).toBe(true);
    cleanup();
    window.history.replaceState(null, '', '/ia/alertas');
    render(<SidebarMenu items={[VISAO, JANA]} />);
    expect(document.querySelector('.sb-shortcuts .sb-shortcut[aria-current]')).toBeNull();
  });
});

/**
 * As telas da equipe são abas de Chamados e têm um topo só (ADR 0507, [W] 2026-12-22). Nas
 * Decisões do dia, que são da Jana, os cartões a decidir vêm logo depois do resumo da manhã.
 *
 * Cita: UC-FORJA-21 (Modules/Forja/Resources/js/Pages/team-mcp/Forja/Cockpit.casos.md) e
 * UC-MOTOR-508 (Modules/Forja/Resources/js/Pages/Forja/Motor/Index.casos.md).
 */
import * as React from 'react';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { render, screen, within } from '@testing-library/react';

const ABAS = [
  { key: 'entrada', label: 'Entrada', href: '/voz-do-cliente' },
  { key: 'aprovar', label: 'Aprovar', href: '/forja/aprovacoes' },
  { key: 'andamento', label: 'Em andamento', href: '/forja/trabalho' },
  { key: 'concluidos', label: 'Concluídos', href: '/forja/changelog' },
  { key: 'planejamento', label: 'Planejamento', href: '/forja/roadmap-gantt' },
  { key: 'tecnico', label: 'Técnico', href: '/forja/saude' },
];
let props: Record<string, unknown> = {};

vi.mock('@inertiajs/react', () => ({
  Head: () => null,
  Link: ({ children, href, as: _as, preserveScroll: _p, preserveState: _s, ...r }: Record<string, unknown> & { children?: React.ReactNode }) => (
    <a href={href as string} {...r}>{children}</a>
  ),
  router: { post: vi.fn(), visit: vi.fn(), reload: vi.fn(), on: vi.fn(() => () => {}) },
  usePage: () => ({ props, url: '/' }),
}));
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: { children: React.ReactNode }) => <div>{children}</div> }));

import ForjaHub from '../../Modules/Forja/Resources/js/Pages/team-mcp/Forja/_components/ForjaHub';
import MotorIndex from '../../Modules/Forja/Resources/js/Pages/Forja/Motor/Index';

const motor = (extra: object = {}) => ({
  resumo: { texto: 'Bom dia.', novo: false }, objetivos: [], propostas: [], decididas: [],
  caixa: { ciclo_data: null, inadimplencia: null, clientes: null, desvio: null, faturamento30: null },
  aprendizado: { tratado: { medidas: 0, sucessos: 0, recuperado: 0 }, controle: { medidas: 0, sucessos: 0, recuperado: 0 } },
  envioLigado: false,
  envio: { ligado: false, sistema: true, empresa: false, acoes: [], horario: '8h às 18h', intervalo_horas: 72, controle_percent: 10, por_regra: false, min_titulos: 3 },
  regrasCliente: [], regrasEnvio: [], motivosRecusa: [], conversa: [], relatorio: null, ...extra,
}) as unknown as React.ComponentProps<typeof MotorIndex>;

const nomesDasAbas = () => screen.getAllByRole('tab').map((t) => t.getAttribute('href') ?? t.querySelector('a')?.getAttribute('href'));

beforeEach(() => {
  props = { errors: {}, shell: { menu: [{ label: 'Chamados', group: 'plataforma', ghosts: ABAS }] } };
  vi.stubGlobal('fetch', vi.fn(async () => new Response('{}', { status: 200 })));
});

const nav = (nome: string) => within(screen.getByRole('tablist', { name: nome }));

describe('UC-FORJA-21 · todas as telas da equipe têm o topo de Chamados', () => {
  it.each([
    ['triagem', 'Entrada'], ['aprovacoes', 'Aprovar'], ['trabalho', 'Em andamento'], ['tarefas', 'Em andamento'],
    ['backlog', 'Em andamento'], ['quadro', 'Em andamento'], ['changelog', 'Concluídos'],
    ['roadmap-gantt', 'Planejamento'], ['saude', 'Técnico'], ['mcp', 'Técnico'], ['equipe', 'Técnico'], ['cc', 'Técnico'],
  ])('a tela %s acende a aba %s', (tela, aba) => {
    render(<ForjaHub active={tela} />);
    expect(screen.getByRole('heading', { level: 1, name: 'Chamados' })).toBeTruthy();
    expect(nomesDasAbas()).toEqual(expect.arrayContaining(ABAS.map((a) => a.href)));
    expect(screen.getAllByRole('tab', { selected: true }).map((t) => t.textContent)).toContain(aba);
  });

  it('o número do que espera decisão vem da página e aparece em qualquer tela; zero não aparece', () => {
    props = { ...props, pendencias: 2 };
    const a = render(<ForjaHub active="trabalho" />);
    expect(screen.getAllByRole('tab').some((t) => t.textContent === 'Aprovar2')).toBe(true);
    a.unmount();
    render(<ForjaHub active="aprovacoes" pendencias={0} />);
    expect(screen.getByRole('tab', { selected: true }).textContent).toBe('Aprovar');
  });

  it('dentro da Entrada, quem não lê os chamados de clientes não recebe o atalho para eles', () => {
    const a = render(<ForjaHub active="triagem" />);
    expect(nav('Telas desta aba').getAllByRole('tab').map((t) => t.textContent)).toEqual(['Dos clientes', 'Da equipe']);
    a.unmount();
    props = { errors: {}, shell: { menu: [{ label: 'Chamados', ghosts: ABAS.slice(1) }] } };
    render(<ForjaHub active="triagem" />);
    expect(screen.queryByText('Dos clientes')).toBeNull();
  });
});

describe('UC-MOTOR-508 · os cartões vêm logo depois do resumo da manhã', () => {
  it('resumo, cartões, números e só então os ajustes', () => {
    const { container } = render(<MotorIndex {...motor()} />);
    const ordem = [...container.querySelectorAll('[data-contract]')].map((e) => e.getAttribute('data-contract'));
    const pos = (c: string) => {
      const i = ordem.indexOf(c);
      expect(i, `bloco "${c}" sumiu da tela`).toBeGreaterThanOrEqual(0);
      return i;
    };
    expect(pos('propostas')).toBeGreaterThan(pos('resumo'));
    expect(pos('caixa')).toBeGreaterThan(pos('propostas'));
    expect(pos('envio-cliente')).toBeGreaterThan(pos('caixa'));
    // Entre o resumo e os cartões só cabe o aviso de envio desligado e o "dá para desfazer".
    expect(ordem.slice(pos('resumo') + 1, pos('propostas'))).toEqual(['aviso-envio']);
  });
});

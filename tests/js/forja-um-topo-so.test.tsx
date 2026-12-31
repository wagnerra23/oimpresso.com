/**
 * Equipe e Manutenção têm cada uma o seu topo (ADR 0507, [W] 2026-12-22). Nas
 * Decisões do dia, que são da Jana, os cartões a decidir vêm logo depois do resumo da manhã.
 *
 * Cita: UC-FORJA-21 (Modules/Forja/Resources/js/Pages/team-mcp/Forja/Cockpit.casos.md) e
 * UC-MOTOR-508 (Modules/Forja/Resources/js/Pages/Forja/Motor/Index.casos.md).
 */
import * as React from 'react';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { render, screen, within } from '@testing-library/react';
import { AbasDoShell } from '@/Components/cockpit/menu-por-ramo/menu';

const ABAS = [
  { key: 'lista', label: 'Lista', href: '/forja/trabalho' },
  { key: 'quadro', label: 'Quadro', href: '/forja/trabalho?visao=quadro' },
  { key: 'planejamento', label: 'Planejamento', href: '/forja/roadmap-gantt' },
  { key: 'entregas', label: 'Entregas', href: '/forja/changelog' },
];
const TELAS_TECNICAS = [
  { area: 'Manutenção', key: 'saude', label: 'Saúde do sistema', href: '/forja/saude' },
  { area: 'Manutenção', key: 'mcp', label: 'MCP', href: '/forja/mcp' },
];
let url = '/';
let props: Record<string, unknown> = {};

vi.mock('@inertiajs/react', () => ({
  Head: () => null,
  Link: ({ children, href, as: _as, preserveScroll: _p, preserveState: _s, ...r }: Record<string, unknown> & { children?: React.ReactNode }) => (
    <a href={href as string} {...r}>{children}</a>
  ),
  router: { post: vi.fn(), visit: vi.fn(), reload: vi.fn(), on: vi.fn(() => () => {}) },
  usePage: () => ({ props, url }),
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

beforeEach(() => {
  url = '/';
  props = { errors: {}, shell: { menu: [{ label: 'Equipe', group: 'plataforma', ghosts: ABAS }, { label: 'Super Admin', group: 'plataforma', ghosts: TELAS_TECNICAS }] } };
  vi.stubGlobal('fetch', vi.fn(async () => new Response('{}', { status: 200 })));
});

const abas = () => within(screen.getByRole('tablist', { name: 'Seções da Equipe' }));

describe('UC-FORJA-21 · as telas da equipe têm o topo de Equipe, e as técnicas o da Manutenção', () => {
  it.each([
    ['triagem', 'Lista'], ['aprovacoes', 'Lista'], ['trabalho', 'Lista'], ['tarefas', 'Lista'], ['backlog', 'Lista'],
    ['quadro', 'Quadro'], ['roadmap-gantt', 'Planejamento'], ['changelog', 'Entregas'],
  ])('a tela %s acende a aba %s', (tela, aba) => {
    render(<ForjaHub active={tela} />);
    expect(screen.getByRole('heading', { level: 1, name: 'Equipe' })).toBeTruthy();
    expect(abas().getAllByRole('tab').map((t) => t.textContent)).toEqual(['Lista', 'Quadro', 'Planejamento', 'Entregas']);
    expect(abas().getAllByRole('tab', { selected: true }).map((t) => t.textContent)).toEqual([aba]);
  });

  it.each([['saude', 'Saúde do sistema'], ['mcp', 'MCP'], ['equipe', 'Acesso ao MCP'], ['cc', 'Sessões do Claude'], ['integrador', 'Integrador']])(
    'a tela técnica %s se chama %s e não mostra as abas da Equipe',
    (tela, titulo) => {
      url = '/forja/saude';
      render(<ForjaHub active={tela} />);
      expect(screen.getByRole('heading', { level: 1, name: titulo })).toBeTruthy();
      expect(screen.queryByRole('tablist', { name: 'Seções da Equipe' })).toBeNull();
      expect(screen.getAllByText('Saúde do sistema').length).toBeGreaterThan(0);
    },
  );

  it('trocar de aba leva o filtro; o Planejamento só recebe o que ele lê', () => {
    url = '/forja/trabalho?visao=lista&q=lona&owner=ana';
    props = { ...props, filtrosGantt: ['owner'] };
    render(<ForjaHub active="trabalho" />);
    expect(abas().getAllByRole('tab').map((t) => t.getAttribute('href'))).toEqual([
      '/forja/trabalho?q=lona&owner=ana', '/forja/trabalho?q=lona&owner=ana&visao=quadro', '/forja/roadmap-gantt?owner=ana', '/forja/changelog',
    ]);
  });

  it('o que espera aprovação aparece em qualquer tela da equipe; zero não aparece', () => {
    props = { ...props, pendencias: 2 };
    const a = render(<ForjaHub active="trabalho" />);
    expect(screen.getByRole('link', { name: 'Aprovar (2)' }).getAttribute('href')).toBe('/forja/aprovacoes');
    a.unmount();
    props = { ...props, pendencias: 0 };
    render(<ForjaHub active="trabalho" />);
    expect(screen.queryByRole('link', { name: /Aprovar/ })).toBeNull();
  });
});

describe('UC-FORJA-22 · as abas não se repetem quando a barra do alto já as mostra', () => {
  it.each(['/forja/trabalho', '/forja/trabalho?saude=bloqueadas', '/forja/trabalho?q=CHAM-'])('%s', (endereco) => {
    url = endereco;
    props = { shell: { menu: [{ label: 'Equipe', href: '/forja/trabalho', ghosts: ABAS }] } };
    const noAlto = { enderecos: new Set(ABAS.map((a) => a.href)), tela: endereco, anotar: () => undefined };
    const comBarra = render(<AbasDoShell.Provider value={noAlto}><ForjaHub active="trabalho" /></AbasDoShell.Provider>);
    expect(screen.queryByRole('tablist', { name: 'Seções da Equipe' })).toBeNull();
    comBarra.unmount();
    // Sem a barra do alto (menu anterior), a faixa da tela continua.
    render(<ForjaHub active="trabalho" />);
    expect(screen.getByRole('tablist', { name: 'Seções da Equipe' })).toBeTruthy();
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

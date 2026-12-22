/**
 * Forja com um topo só ([W] 2026-12-22): "Decisões do dia" e "Aprovações" mostram o mesmo
 * cabeçalho e as mesmas abas, e os cartões a decidir vêm logo depois do resumo da manhã.
 *
 * Cita: UC-FORJA-21 (Modules/Forja/Resources/js/Pages/team-mcp/Forja/Cockpit.casos.md) e
 * UC-MOTOR-508 (Modules/Forja/Resources/js/Pages/Forja/Motor/Index.casos.md).
 */
import * as React from 'react';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { render, screen, within } from '@testing-library/react';

const ABAS = [
  { key: 'dashboard', label: 'Painel', href: '/ia?classico=1' },
  { key: 'decisoes', label: 'Decisões', href: '/forja/motor' },
  { key: 'aprovacoes', label: 'Aprovações', href: '/forja/aprovacoes' },
  { key: 'copiloto', label: 'Conversa', href: '/ia/conversa' },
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
  props = { errors: {}, shell: { menu: [{ label: 'Jana', group: 'ia', ghosts: ABAS }] } };
  vi.stubGlobal('fetch', vi.fn(async () => new Response('{}', { status: 200 })));
});

describe('UC-FORJA-21 · Decisões e Aprovações têm o mesmo topo', () => {
  it('as duas telas mostram as mesmas abas, cada uma com a sua acesa', () => {
    const a = render(<ForjaHub active="aprovacoes" pendencias={4} />);
    const daMesa = nomesDasAbas();
    expect(screen.getByRole('heading', { level: 1, name: 'Aprovações' })).toBeTruthy();
    expect(screen.getByRole('tab', { selected: true }).textContent).toBe('Aprovações4');
    a.unmount();

    render(<MotorIndex {...motor()} />);
    expect(nomesDasAbas()).toEqual(daMesa);
    expect(daMesa).toContain('/forja/aprovacoes');
    expect(screen.getByRole('tab', { selected: true }).textContent).toBe('Decisões');
  });

  it('tela do time sem aba própria mostra o mesmo topo sem aba acesa, e o número vem da página', () => {
    props = { ...props, pendencias: 2 };
    render(<ForjaHub active="triagem" />);
    expect(screen.queryByRole('tab', { selected: true })).toBeNull();
    expect(screen.getAllByRole('tab').some((t) => t.textContent === 'Aprovações2')).toBe(true);
    expect(within(screen.getByTestId('forja-hub')).getByTestId('forja-novo-issue').getAttribute('href')).toBe('/forja/triagem');
  });

  it('sem nada esperando, a aba não mostra zero', () => {
    render(<ForjaHub active="aprovacoes" pendencias={0} />);
    expect(screen.getByRole('tab', { selected: true }).textContent).toBe('Aprovações');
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

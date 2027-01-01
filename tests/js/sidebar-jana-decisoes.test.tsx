/**
 * UC-JPAIN-38 — a Jana e "Decisões do dia" não brigam mais no menu.
 *
 * Origem: produção em 2026-12-14. As duas entradas são do grupo `ia`; a de "Decisões do dia"
 * vem antes e não tem abas. Resultado medido: a Jana sem barra de abas e nenhum link ao Gerente.
 * Contrato: `Pages/Jana/Acoes.casos.md`.
 */
import { afterEach, describe, expect, it, vi } from 'vitest';
import { cleanup, render } from '@testing-library/react';

const DECISOES = { label: 'Decisões do dia', href: '/forja/motor', group: 'ia' };
const JANA = {
  label: 'Jana',
  group: 'ia',
  ghosts: [
    { key: 'decisoes', label: 'Decisões', href: '/forja/motor' },
    { key: 'copiloto', label: 'Conversa', href: '/ia/conversa' },
    { key: 'alertas', label: 'Alertas', href: '/ia/alertas' },
    { key: 'acoes', label: 'Ações', href: '/ia/acoes' },
    { key: 'memorias', label: 'Memória', href: '/ia/memoria' },
  ],
};

const shell = vi.hoisted(() => ({ atual: {} as Record<string, unknown> }));
vi.mock('@inertiajs/react', () => ({
  usePage: () => ({ url: '/ia', props: { shell: shell.atual } }),
  router: { reload: vi.fn(), get: vi.fn(), visit: vi.fn() },
  Link: ({ href, children, ...rest }: { href: string; children?: React.ReactNode }) => (
    <a href={href} {...rest}>{children}</a>
  ),
}));

import JanaSubNav from '@/Pages/Jana/_shared/JanaSubNav';

afterEach(cleanup);

describe('UC-JPAIN-38 · barra de abas da Jana', () => {
  it('UC-JPAIN-38: aparece inteira mesmo com "Decisões do dia" antes dela no menu', () => {
    shell.atual = { menu: [DECISOES, JANA] };
    render(<JanaSubNav active="copiloto" hidePrimary />);

    const abas = Array.from(document.querySelectorAll<HTMLElement>('[role="tab"]'));
    expect(abas.map((a) => a.textContent?.trim())).toEqual([
      'Decisões', 'Conversa', 'Alertas', 'Ações', 'Memória',
    ]);
    expect(abas[0]?.getAttribute('href')).toBe('/forja/motor');
  });
});

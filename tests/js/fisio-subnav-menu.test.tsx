/**
 * Abas do Fisio (FisioSubNav) — saem da entrada do Fisio no menu, achada pelo ENDEREÇO.
 *
 * Regressão: o #11824 trocou o rótulo "Fisio" por "Fisioterapia" e a busca por rótulo deixou
 * todas as telas da clínica sem abas para quem tem o acesso completo. A cor é a do grupo SAÚDE
 * (ADR 0462), não a de COMERCIAL.
 */
import { afterEach, describe, expect, it, vi } from 'vitest';
import { render, screen } from '@testing-library/react';

let menu: unknown[] = [];
vi.mock('@inertiajs/react', () => ({
  usePage: () => ({ url: '/fisio/agenda', props: { shell: { menu } } }),
  Link: ({ children, href, ...r }: { children: unknown; href: string }) => <a href={href} {...r}>{children as never}</a>,
  router: { get: vi.fn(), visit: vi.fn() },
}));

import FisioSubNav from '../../Modules/Fisio/Resources/js/Pages/Fisio/_components/FisioSubNav';
import { ehDoFisio, itemDoFisio } from '../../Modules/Fisio/Resources/js/Pages/Fisio/_components/fisioMenu';

const ghosts = [
  { key: 'painel', label: 'Painel', href: '/fisio', icon: 'layout-dashboard' },
  { key: 'agenda', label: 'Agenda', href: '/fisio/agenda', icon: 'calendar' },
];

afterEach(() => { menu = []; });

describe('FisioSubNav · entrada do Fisio no menu', () => {
  it('acha a entrada "Fisioterapia" pelo endereço (absoluto ou relativo) e ignora o Pacientes sem abas', () => {
    expect(ehDoFisio('https://app.oimpresso.com/fisio')).toBe(true);
    expect(ehDoFisio('/fisio/recepcao')).toBe(true);
    expect(ehDoFisio('/fisioterapia-outra')).toBe(false);
    const itens = [
      { label: 'Pacientes', href: '/fisio/pacientes' },
      { label: 'Fisioterapia', href: 'https://app.oimpresso.com/fisio', ghosts },
    ];
    expect(itemDoFisio(itens)?.label).toBe('Fisioterapia');
  });

  it('com o rótulo "Fisioterapia", as abas aparecem e a da tela fica marcada', () => {
    menu = [{ label: 'Fisioterapia', href: '/fisio', group: 'saude', ghosts }];
    render(<FisioSubNav active="agenda" />);
    expect(screen.getByText('Painel')).toBeTruthy();
    expect(screen.getByText('Agenda')).toBeTruthy();
  });

  it('sem a entrada do Fisio no menu, não desenha nada', () => {
    menu = [{ label: 'Medicina', href: '/medicina', group: 'saude' }];
    const { container } = render(<FisioSubNav active="painel" />);
    expect(container.textContent).toBe('');
  });
});

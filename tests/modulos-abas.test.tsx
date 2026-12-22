// /modulos — abas do Superadmin e entrada sem diálogo (UC-MOD-22).
//
// Achado [W] 2026-12-22: a aba "Instalação" levava a /superadmin/install, que redireciona para
// /modulos?instalar=Superadmin. Quem só queria ver os módulos caía no diálogo "Reinstalar
// Superadmin?", numa tela sem as abas do módulo.

import { afterEach, describe, expect, it, vi } from 'vitest';
import { cleanup, render, screen } from '@testing-library/react';

vi.mock('@inertiajs/react', async (original) => ({
  ...(await original<typeof import('@inertiajs/react')>()),
  usePage: () => ({
    url: '/modulos',
    props: {
      shell: {
        menu: [
          {
            label: 'Super Admin',
            href: '/superadmin',
            ghosts: [
              { key: 'visao', label: 'Visão geral', href: '/superadmin' },
              { key: 'pacotes', label: 'Pacotes', href: '/superadmin/packages' },
              { key: 'modulos', label: 'Módulos', href: '/modulos' },
            ],
          },
        ],
      },
    },
  }),
}));

import ModulesIndex from '@/Pages/Modules/Index';

type ModuleRow = React.ComponentProps<typeof ModulesIndex>['modules'][number];

const superadmin: ModuleRow = {
  name: 'Superadmin',
  alias: 'superadmin',
  version: '4.0',
  description: 'Módulo de fixture.',
  area: 'Administração',
  active: true,
  registered: true,
  has_migrations: true,
  migration_count: 14,
  has_datacontroller: true,
  installed_version: '4.0',
  has_installer: false,
  install_warning: null,
  error: null,
};

afterEach(() => {
  cleanup();
  window.history.replaceState(null, '', '/');
});

describe('UC-MOD-22 · /modulos', () => {
  it('mostra as abas do Superadmin, com Módulos marcada', () => {
    render(<ModulesIndex modules={[superadmin]} />);

    expect(screen.getByRole('tab', { name: 'Visão geral' })).toBeTruthy();
    expect(screen.getByRole('tab', { name: 'Pacotes' })).toBeTruthy();
    expect(screen.getByRole('tab', { name: 'Módulos' }).getAttribute('aria-selected')).toBe('true');
  });

  it('entrar em /modulos não abre diálogo', () => {
    window.history.replaceState(null, '', '/modulos');
    render(<ModulesIndex modules={[superadmin]} />);

    expect(screen.queryByRole('alertdialog')).toBeNull();
  });

  it('?instalar=<Nome> continua abrindo o diálogo (link antigo de instalação)', () => {
    window.history.replaceState(null, '', '/modulos?instalar=Superadmin');
    render(<ModulesIndex modules={[superadmin]} />);

    expect(screen.getByRole('alertdialog').textContent).toContain('Reinstalar Superadmin?');
  });
});

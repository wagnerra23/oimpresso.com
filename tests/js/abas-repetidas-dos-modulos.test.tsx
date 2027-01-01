/**
 * UC-SHELL-22 — a faixa de abas do CMS e a das listas (Fontes, Departamentos) somem quando o menu já as mostra,
 * e continuam quando não mostra.
 */
import { afterEach, describe, expect, it, vi } from 'vitest';
import { cleanup, render, screen } from '@testing-library/react';
import type { ReactNode } from 'react';

vi.mock('@inertiajs/react', () => ({
  Link: ({ href, children }: { href: string; children: ReactNode }) => <a href={href}>{children}</a>,
  Deferred: ({ fallback }: { fallback: ReactNode }) => <>{fallback}</>,
  router: { reload: vi.fn() },
}));
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: { children: ReactNode }) => <>{children}</> }));
vi.mock('@/Components/PageHeader', () => ({ PageHeader: () => null }));

import { AbasDoShell } from '@/Components/cockpit/menu-por-ramo/menu';
import CmsAbas from '../../Modules/Cms/Resources/js/Pages/Admin/_shared/CmsAbas';
import Taxonomias from '@/Pages/Configuracoes/Taxonomias/Index';

const comMenu = (enderecos: string[], tela: string, filho: ReactNode) =>
  render(<AbasDoShell.Provider value={{ enderecos: new Set(enderecos), tela, anotar: () => undefined }}>{filho}</AbasDoShell.Provider>);

const CMS = ['/cms/cms-page?type=page', '/cms/cms-page?type=blog', '/cms/cms-page?type=testimonial', '/cms/site-details'];
const listas = (
  <Taxonomias tipo="source" titulo="Fontes" rotulo="Fonte" subtitulo="" com_codigo={false} rotulo_codigo=""
    abas={[{ tipo: 'source', titulo: 'Fontes' }, { tipo: 'life_stage', titulo: 'Estágios' }]} />
);

afterEach(cleanup);

describe('UC-SHELL-22 · a tela não repete as abas que o menu já mostra', () => {
  it('CMS: com as quatro no menu a faixa some; sem menu ela fica, com a contagem', () => {
    comMenu(CMS, CMS[0]!, <CmsAbas ativa="page" contagens={{ page: 5 }} />);
    expect(screen.queryByRole('navigation')).toBeNull();
    cleanup();
    render(<CmsAbas ativa="page" contagens={{ page: 5 }} />);
    expect(screen.getAllByRole('link')).toHaveLength(4);
    expect(screen.getByText('5')).toBeTruthy();
  });

  it('listas dos módulos: a mesma regra', () => {
    comMenu(['/taxonomies?type=source', '/taxonomies?type=life_stage'], '/taxonomies?type=source', listas);
    expect(screen.queryByRole('navigation', { name: 'Listas do módulo' })).toBeNull();
    cleanup();
    render(listas);
    expect(screen.getByRole('link', { name: 'Estágios' }).getAttribute('href')).toBe('/taxonomies?type=life_stage');
  });
});

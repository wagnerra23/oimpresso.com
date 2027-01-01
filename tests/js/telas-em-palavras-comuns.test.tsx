// UC-DASH-08 (Pages/Home/Index.casos.md) e UC-RIA-06 (Pages/Relatorios/ItensPorAtendente/Index.casos.md): o que a tela diz à pessoa.
import { cleanup, render } from '@testing-library/react';
import type { ReactNode } from 'react';
import { afterEach, expect, it, vi } from 'vitest';

vi.mock('@inertiajs/react', () => ({
  router: { get: vi.fn(), reload: vi.fn(), on: () => () => undefined }, Head: () => null, Deferred: ({ children }: { children: ReactNode }) => children,
  Link: ({ children, href }: { children: ReactNode; href: string }) => <a href={href}>{children}</a>, usePage: () => ({ props: {}, url: '/home' }),
}));
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: { children: ReactNode }) => children }));

import Home from '@/Pages/Home/Index';
import ItensPorAtendente from '@/Pages/Relatorios/ItensPorAtendente/Index';

afterEach(cleanup);

it('UC-DASH-08 · quem não tem o painel lê o que fazer, sem nome de permissão', () => {
  render(<Home {...({ can_dashboard_data: false, all_locations: {}, period: { from: '2031-06-01', to: '2031-06-30' }, abas: [], is_admin: false } as unknown as Parameters<typeof Home>[0])} />);
  expect(document.body.textContent).toContain('fale com quem cuida dos acessos da empresa');
  expect(document.body.textContent).not.toMatch(/dashboard\.data|permissão/);
});

it('UC-RIA-06 · as duas leituras de Atendentes têm o mesmo nome', () => {
  const props = { linhas: [], rodape: { quantidade: 0, preco: 0, desconto: 0, imposto: 0, preco_com_imposto: 0, total: 0, por_unidade: [] }, paginacao: { atual: 1, ultima: 1, total: 0, por_pagina: 25 },
    filtros: { service_staff_id: '', location_id: '', start_date: '', end_date: '' }, atendentes: [], locais: [], moeda: { simbolo: 'R$', casas: 2 } };
  render(<ItensPorAtendente {...(props as unknown as Parameters<typeof ItensPorAtendente>[0])} />);
  expect(document.querySelector('h1')?.textContent).toBe('Relatórios · Atendentes');
});

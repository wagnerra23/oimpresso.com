// @covers-us US-SUPER-011
/**
 * Visão geral do Superadmin, desenho aprovado por [W] em 2026-12-22: medido no RENDER.
 *
 * UC-SADASH-09 · a tendência fala português e não finge valor.
 * UC-SADASH-10 · só ganha cor o número que pede ação; cadastros com etiqueta e Ver todos.
 */
import { describe, expect, it, vi } from 'vitest';
import { render, screen, within } from '@testing-library/react';
import type { ReactNode } from 'react';

vi.mock('@inertiajs/react', () => ({
  usePage: () => ({ props: { shell: { menu: [] } }, url: '/superadmin' }),
  router: { reload: vi.fn() },
  Link: ({ href, children }: { href: string; children: ReactNode }) => <a href={href}>{children}</a>,
  Deferred: ({ children }: { children: ReactNode }) => <>{children}</>,
}));
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: { children: ReactNode }) => <>{children}</> }));

import Index from '../../Modules/Superadmin/Resources/js/Pages/superadmin/Dashboard/Index';

const montar = (valores: number[], semAssinatura = 2) =>
  render(
    <Index
      periodo="mes"
      janela={{ inicio: '', fim: '', rotulo: 'Janela rolante' }}
      statsPeriodo={{ new_subscriptions: 100, new_registrations: 3 }}
      semAssinatura={semAssinatura}
      mrr={{ mrr: 50, assinaturas: 1, canceladas: 0, fonte: 'rb' }}
      tendencia={['Dec-2025', 'Jan-2026', 'Feb-2026'].map((label, i) => ({ label, value: valores[i] ?? 0 }))}
      recentes={[{ id: 9, nome: 'Gráfica Exemplo', criado: '20/12/2026', assinatura: 'Vencida' }]}
    />,
  );

describe('UC-SADASH-09 · tendência mensal', () => {
  it('mostra o mês em português e mantém no eixo, sem barra, o mês zerado', () => {
    montar([10, 0, 40]);
    const meses = screen.getAllByRole('listitem');
    expect(meses.map((m) => m.getAttribute('title')?.split(':')[0])).toEqual(['dez/2025', 'jan/2026', 'fev/2026']);
    expect(meses.map((m) => m.querySelectorAll('[style]').length)).toEqual([1, 0, 1]);
    expect(screen.queryByText(/Dec|Feb/)).toBeNull();
  });

  it('diz em texto quando a série inteira é zero', () => {
    montar([0, 0, 0]);
    expect(screen.getByText('nenhum valor registrado em 3 meses')).toBeTruthy();
    expect(screen.getAllByRole('listitem')).toHaveLength(3);
  });
});

describe('UC-SADASH-10 · cor só onde pede ação', () => {
  it('destaca a nota de sem assinatura acima de zero e volta ao cinza em zero', () => {
    const { unmount } = montar([1, 1, 1], 2);
    expect(screen.getByText('cadastraram e não assinaram').className).toContain('text-warning-fg');
    expect(screen.getByText('soma do valor contratado na janela').className).not.toContain('text-warning-fg');
    unmount();
    montar([1, 1, 1], 0);
    expect(screen.getByText('todos os negócios já assinaram').className).not.toContain('text-warning-fg');
  });

  it('leva à lista de clientes e mostra a situação em etiqueta', () => {
    montar([1, 1, 1]);
    expect(screen.getByRole('link', { name: 'Ver todos' }).getAttribute('href')).toBe('/superadmin/business');
    expect(within(screen.getByRole('table')).getByText('Vencida').getAttribute('data-slot')).toBe('badge');
  });
});

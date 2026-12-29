// @covers-us US-OI-011
/**
 * Ficha da empresa Office Impresso: situação da mensalidade (pedido [W] 2026-12-21).
 * Medido no RENDER. Valores escritos à mão (§5 2026-06-05).
 *
 * UC-EMP-28 · a ficha mostra só a palavra — "Em dia", "Em atraso" ou "Sem mensalidade vinculada" —
 *             e nada de valor; sem a prop (ainda carregando) não inventa situação.
 */
import { describe, expect, it, vi } from 'vitest';
import { render, screen, within } from '@testing-library/react';
import type { ReactNode } from 'react';

vi.mock('@inertiajs/react', () => ({
  usePage: () => ({ props: { shell: { sidebar_counts: null, shortcuts: { ia: false, tarefas: false, atendimento: false } } }, url: '/officeimpresso/licenca_computado/licencas/99' }),
  router: { reload: vi.fn(), get: vi.fn(), visit: vi.fn(), post: vi.fn() },
  useForm: (inicial: Record<string, unknown>) => ({ data: inicial, setData: vi.fn(), post: vi.fn(), processing: false, errors: {}, clearErrors: vi.fn() }),
  Link: ({ href, children }: { href: string; children: ReactNode }) => <a href={href}>{children}</a>,
  Head: () => null,
  Deferred: ({ children }: { children: ReactNode }) => <>{children}</>,
}));
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: { children: ReactNode }) => <>{children}</> }));

import EmpresaShow from '../../Modules/Officeimpresso/Resources/js/Pages/Officeimpresso/Empresa/Show';

const empresa = {
  id: 99, name: 'Empresa Ficticia', razao_social: null, rua: null, telefone: null,
  versao_obrigatoria: null, versao_disponivel: null, caminho_banco_servidor: null,
  ultimo_acesso: null, bloqueado: false, pacote_url: '/superadmin/subscription/99',
};
const permissions = { empresa: false, gerenciar: false };
const bloco = (c: HTMLElement) => c.querySelector('[data-contract="mensalidade"]') as HTMLElement;

describe('Officeimpresso · ficha da empresa · mensalidade', () => {
  it.each([
    ['em_dia', 'Em dia'],
    ['em_atraso', 'Em atraso'],
    ['sem_vinculo', 'Sem mensalidade vinculada'],
  ] as const)('UC-EMP-28 %s aparece como "%s"', (situacao, texto) => {
    const { container } = render(<EmpresaShow empresa={empresa} permissions={permissions} computadores={[]} mensalidade={{ situacao }} />);
    expect(within(bloco(container)).getByText(texto)).toBeTruthy();
    expect(bloco(container).textContent).not.toMatch(/R\$|\d/);
  });

  it('UC-EMP-28 sem a prop não mostra situação nenhuma', () => {
    const { container } = render(<EmpresaShow empresa={empresa} permissions={permissions} computadores={[]} />);
    expect(bloco(container).textContent).toBe('Mensalidade');
    expect(screen.queryByText('Em dia')).toBeNull();
  });
});

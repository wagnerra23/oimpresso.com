// @covers-us US-OI-011
/**
 * Ficha da empresa Office Impresso: cartão de licenças e "Último contato" (pedido [W] 2026-12-21).
 * Medido no RENDER. Valores escritos à mão (§5 2026-06-05).
 *
 * UC-EMP-25 · o cartão mostra em uso, limite, livres e bloqueadas; limite 0 = Ilimitado; sem
 *             assinatura diz "Sem assinatura ativa"; mais liberadas que o limite gera aviso.
 * UC-EMP-26 · a coluna é "Último contato" e a máquina bloqueada com contato aparece como "recusado".
 */
import { describe, expect, it, vi } from 'vitest';
import { render, screen, within } from '@testing-library/react';
import type { ReactNode } from 'react';

vi.mock('@inertiajs/react', () => ({
  usePage: () => ({ props: { shell: { sidebar_counts: null, shortcuts: { ia: false, tarefas: false, atendimento: false } } }, url: '/officeimpresso/licenca_computado/licencas/98' }),
  router: { reload: vi.fn(), get: vi.fn(), visit: vi.fn(), post: vi.fn() },
  useForm: (inicial: Record<string, unknown>) => ({ data: inicial, setData: vi.fn(), post: vi.fn(), processing: false, errors: {}, clearErrors: vi.fn() }),
  Link: ({ href, children }: { href: string; children: ReactNode }) => <a href={href}>{children}</a>,
  Head: () => null,
  Deferred: ({ children }: { children: ReactNode }) => <>{children}</>,
}));
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: { children: ReactNode }) => <>{children}</> }));

import EmpresaShow from '../../Modules/Officeimpresso/Resources/js/Pages/Officeimpresso/Empresa/Show';

const empresa = {
  id: 98, name: 'Empresa Ficticia', razao_social: null, rua: null, telefone: null,
  versao_obrigatoria: null, versao_disponivel: null, caminho_banco_servidor: null,
  ultimo_acesso: null, bloqueado: false, pacote_url: '/superadmin/subscription/98',
};
const permissions = { empresa: false, gerenciar: false };
const maquina = (id: number, bloqueado: boolean, contato: string | null) => ({
  id, dt_cadastro: null, user_win: `MAQ${id}`, pasta_instalacao: null, versao_exe: null,
  ip_interno: null, caminho_banco: null, dt_ultimo_acesso: contato, bloqueado,
});
const assinatura = (limite: number | null, emUso: number, bloqueadas: number) => ({
  limite_maquinas: limite, fim: null, dias_restantes: null, em_uso: emUso, bloqueadas,
});

const cartao = () => within(screen.getByRole('region', { name: 'Licenças' }));
const valorDe = (rotulo: string) => cartao().getByText(rotulo).nextElementSibling?.textContent;

describe('Officeimpresso · ficha da empresa · licenças', () => {
  it('UC-EMP-25 limite 5 com 3 em uso mostra 2 livres e as bloqueadas à parte', () => {
    render(<EmpresaShow empresa={empresa} permissions={permissions} computadores={[]} assinatura={assinatura(5, 3, 1)} />);
    expect(valorDe('Em uso')).toBe('3');
    expect(valorDe('Limite do pacote')).toBe('5');
    expect(valorDe('Livres')).toBe('2');
    expect(valorDe('Bloqueadas')).toBe('1');
    expect(cartao().queryByText(/acima do limite/)).toBeNull();
  });

  it('UC-EMP-25 limite 0 é Ilimitado e sem assinatura diz que não há assinatura', () => {
    const { unmount } = render(<EmpresaShow empresa={empresa} permissions={permissions} computadores={[]} assinatura={assinatura(0, 4, 0)} />);
    expect(valorDe('Limite do pacote')).toBe('Ilimitado');
    expect(valorDe('Livres')).toBe('—');
    unmount();
    render(<EmpresaShow empresa={empresa} permissions={permissions} computadores={[]} assinatura={assinatura(null, 2, 0)} />);
    expect(valorDe('Limite do pacote')).toBe('Sem assinatura ativa');
  });

  it('UC-EMP-25 mais liberadas que o limite avisa quantas passaram', () => {
    render(<EmpresaShow empresa={empresa} permissions={permissions} computadores={[]} assinatura={assinatura(3, 5, 0)} />);
    expect(valorDe('Livres')).toBe('0');
    expect(cartao().getByText('2 máquinas liberadas acima do limite do pacote.')).toBeTruthy();
  });

  it('UC-EMP-26 a coluna é Último contato e só a bloqueada com contato aparece como recusado', () => {
    render(
      <EmpresaShow empresa={empresa} permissions={permissions} assinatura={assinatura(5, 1, 2)}
        computadores={[maquina(1, true, '2026-12-21 09:12:00'), maquina(2, false, '2026-12-21 08:00:00'), maquina(3, true, null)]} />,
    );
    expect(screen.getByRole('columnheader', { name: 'Último contato' })).toBeTruthy();
    expect(screen.queryByRole('columnheader', { name: 'Último acesso' })).toBeNull();
    const linha = (nome: string) => within(screen.getByText(nome).closest('tr') as HTMLElement);
    expect(linha('MAQ1').queryByText('recusado')).toBeTruthy();
    expect(linha('MAQ2').queryByText('recusado')).toBeNull();
    expect(linha('MAQ3').queryByText('recusado')).toBeNull();
  });
});

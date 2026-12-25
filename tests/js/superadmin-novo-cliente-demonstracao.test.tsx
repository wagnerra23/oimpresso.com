// @covers-us US-SUPER-001
/** UC-SANEG-20 · "Empresa de demonstração" no drawer Novo cliente: sem e-mail e senha, com pacote obrigatório. */
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { fireEvent, render, screen } from '@testing-library/react';
import { useState, type ReactNode } from 'react';

const post = vi.fn();
vi.mock('@inertiajs/react', () => ({
  useForm: (inicial: Record<string, unknown>) => {
    const [data, set] = useState({ ...inicial, sistema: 'online', name: 'Clinica Exemplo', first_name: 'Demonstração', username: 'demo-clinica', city: 'Tubarão', zip_code: '88700000' } as Record<string, unknown>);
    return {
      data, errors: {}, processing: false, clearErrors: vi.fn(),
      setData: (k: unknown, v?: unknown) => set((a) => (typeof k === 'function' ? k(a) : { ...a, [k as string]: v })),
      post: (url: string) => post(url, data),
    };
  },
}));
vi.mock('../../Modules/Superadmin/Resources/js/Pages/superadmin/Negocios/_components/Gaveta', () => ({ Casca: ({ children }: { children: ReactNode }) => <>{children}</> }));

import { NovoNegocio } from '../../Modules/Superadmin/Resources/js/Pages/superadmin/Negocios/_components/NovoNegocio';

const opcoes = { moedas: [{ id: 1, nome: 'Real' }], moeda_padrao: 1, fusos: ['America/Sao_Paulo'], fuso_padrao: 'America/Sao_Paulo', pacotes: [{ id: 7, nome: 'Essencial', usuarios: 0, locais: 0 }], gateways: [{ id: 'offline', nome: 'Offline' }] };
const criar = () => screen.getByRole('button', { name: 'Criar cliente' }) as HTMLButtonElement;

beforeEach(() => post.mockClear());

describe('UC-SANEG-20 · empresa de demonstração', () => {
  it('sem a marca pede e-mail e senha, como antes', () => {
    render(<NovoNegocio opcoes={opcoes} onFechar={() => undefined} />);
    expect(screen.getByLabelText('E-mail')).toBeTruthy();
    expect(screen.getByLabelText('Senha')).toBeTruthy();
    expect(criar().disabled).toBe(true);
  });

  it('com a marca some com e-mail e senha e só cria com o pacote', () => {
    render(<NovoNegocio opcoes={opcoes} onFechar={() => undefined} />);
    fireEvent.click(screen.getByRole('checkbox', { name: /Empresa de demonstração/ }));
    expect(screen.queryByLabelText('E-mail')).toBeNull();
    expect(screen.queryByLabelText('Senha')).toBeNull();
    expect(criar().disabled).toBe(true);
    fireEvent.click(screen.getByLabelText('Pacote'));
    fireEvent.click(screen.getByRole('option', { name: 'Essencial' }));
    expect(screen.queryByLabelText('Pago via')).toBeNull();
    fireEvent.click(criar());
    expect(post).toHaveBeenCalledWith('/superadmin/business', expect.objectContaining({ demonstracao: true, package_id: '7', email: '', password: '' }));
  });
});

// O estado do cliente é escolhido na lista (UC-CCRE-07, UC-CEDI-10). Antes o campo tinha 2 letras: "Santa Catarina" virava "Sa".
//
// Lane: Vitest do `Frontend / Vite build` (.github/workflows/ci.yml).

import { afterEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { useState, type ReactNode } from 'react';

vi.mock('@inertiajs/react', () => ({
  router: { reload: vi.fn(), visit: vi.fn(), on: vi.fn(() => () => {}) },
  Link: ({ children }: { children: ReactNode }) => <a href="#">{children}</a>,
  usePage: () => ({ props: { auth: { user: { id: 1 } } }, url: '/cliente' }),
  Head: () => null,
  useForm: (inicial: Record<string, unknown>) => {
    const [data, set] = useState(inicial);
    return { data, setData: (campo: string, valor: unknown) => set((d) => ({ ...d, [campo]: valor })), post: vi.fn(), put: vi.fn(), processing: false, errors: {}, transform: vi.fn(), isDirty: false };
  },
}));
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: { children: ReactNode }) => <>{children}</> }));
vi.mock('@/Pages/Cliente/_form/DadosFiscaisBRSection', () => ({ default: () => null }));

import ClienteCreate from '@/Pages/Cliente/Create';
import ClienteEdit from '@/Pages/Cliente/Edit';
import { EstadoSelect } from '@/Pages/Cliente/_form/EstadoSelect';
import { foraDoBrasil, siglaDoEstado } from '@/Pages/Cliente/_form/estados';

afterEach(cleanup);

const uf = () => screen.getByRole('combobox', { name: 'UF' });
const abrir = () => fireEvent.keyDown(uf(), { key: 'Enter' });

describe('UC-CEDI-10 · o estado do cliente', () => {
  it('UC-CEDI-10 · lê o nome e a sigla, e devolve inteiro o que não é estado', () => {
    expect(['Santa Catarina', 'sc', ' SAO  PAULO ', 'Paraná', 'Sa', ''].map(siglaDoEstado)).toEqual(['SC', 'SC', 'SP', 'PR', 'Sa', '']);
  });

  it('UC-CCRE-07 · Novo cliente não tem mais o campo de 2 letras: a pessoa escolhe na lista', () => {
    render(<ClienteCreate {...({ types: { customer: 'Cliente' }, customer_groups: [], selected_type: 'customer', prefill_name: '', permissions: { create_customer: true } } as never)} />);
    expect(document.querySelector('input[maxlength="2"]')).toBeNull();
    abrir();
    fireEvent.click(screen.getByRole('option', { name: 'SC · Santa Catarina' }));
    expect(uf().textContent).toContain('SC');
  });

  it('UC-CEDI-10 · Editar cliente mostra "Santa Catarina" gravado como SC, e diz quando o gravado não é um estado', () => {
    const tela = (state: string) => <ClienteEdit {...({ contact: { id: 5, type: 'customer', name: 'Cliente', state }, types: { customer: 'Cliente' }, customer_groups: [], permissions: {}, opening_balance: '0' } as never)} />;
    render(tela('Santa Catarina'));
    expect(uf().textContent).toBe('SC · Santa Catarina');
    cleanup();
    render(tela('Sa'));
    expect(uf().textContent).toBe('"Sa" não é um estado');
  });

  it('UC-CEDI-10 · cliente de outro país: o estado é digitado, e a tela não diz que "Florida" não é um estado', () => {
    render(<ClienteEdit {...({ contact: { id: 5, type: 'customer', name: 'Cliente', state: 'Florida', country: 'Estados Unidos' }, types: { customer: 'Cliente' }, customer_groups: [], permissions: {}, opening_balance: '0' } as never)} />);
    const campo = screen.getByRole('textbox', { name: 'Estado' }) as HTMLInputElement;
    expect(campo.value).toBe('Florida');
    expect(document.body.textContent).not.toContain('não é um estado');
    fireEvent.change(campo, { target: { value: 'Georgia' } });
    expect(campo.value).toBe('Georgia');
    expect(['', null, 'Brasil', ' brazil', 'BR'].map(foraDoBrasil)).toEqual([false, false, false, false, false]);
  });

  it('UC-CEDI-10 · mostrar não muda o que está gravado, e "Sem estado" limpa', () => {
    const escolher = vi.fn();
    render(<EstadoSelect valor="Santa Catarina" aoEscolher={escolher} podeFicarSem />);
    expect(escolher).not.toHaveBeenCalled();
    abrir();
    fireEvent.click(screen.getByRole('option', { name: 'Sem estado' }));
    expect(escolher).toHaveBeenCalledWith('');
  });
});

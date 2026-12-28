// Lista da vez (/loja/lista-da-vez). A fila e a conta são do servidor: tests/Feature/Domain/Loja/ListaDaVezTest.php.
import { afterEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';

const reload = vi.fn();
vi.mock('@inertiajs/react', () => ({ Head: () => null, router: { reload: (...a: unknown[]) => reload(...a), get: vi.fn() }, usePage: () => ({ props: {} }), Link: 'a' }));
vi.mock('@/Layouts/AppShellV2', () => ({ default: 'div' }));

import ListaDaVez, { type ListaDaVezProps } from '@/Pages/Loja/ListaDaVez/Index';

const F = (user_id: number, nome: string, situacao: 'fila' | 'atendendo' | 'pausa') => ({ user_id, nome, situacao, desde: '2026-11-10 10:05:00', preferencia: false });
const PROPS: ListaDaVezProps = {
  loja: 7, lojas: { 7: 'Centro' }, eu: 4, vendedoras: [1, 2, 3, 4].map((id) => ({ id, nome: ['Ana', 'Bia', 'Caren', 'Duda'][id - 1]! })),
  fila: [F(1, 'Ana', 'fila'), F(2, 'Bia', 'atendendo'), F(3, 'Caren', 'fila')],
  vendas: [{ id: 90, numero: '0090', hora: '10:20', total: 80, vendedora: 1 }, { id: 89, numero: '0089', hora: '10:10', total: 50, vendedora: 2 }],
  motivos: { tamanho: 'Não tinha o tamanho', preco: 'Achou caro' }, periodo: { de: '2026-11-01', ate: '2026-11-10' }, resultado: null,
};
const responder = (ok: boolean, corpo: unknown) => {
  const f = vi.fn().mockImplementation((url: string) => Promise.resolve({ ok: url.includes('/pecas') || ok, status: ok ? 200 : 422, json: () => Promise.resolve(url.includes('/pecas') ? [{ id: 5, nome: 'Vestido', tamanhos: ['P', 'GG'] }] : corpo) }));
  vi.stubGlobal('fetch', f);
  return f;
};
const corpo = (f: ReturnType<typeof vi.fn>, i = -1) => JSON.parse(f.mock.calls.at(i)![1].body) as Record<string, unknown>;
afterEach(() => { cleanup(); vi.unstubAllGlobals(); reload.mockReset(); });

describe('Lista da vez', () => {
  it('UC-VEZ-01 · só a primeira atende direto; a outra, só porque a cliente pediu; a recusa aparece e a fila é relida', async () => {
    const f = responder(false, { message: 'Esta vendedora não está esperando na fila.' });
    render(<ListaDaVez {...PROPS} />);
    expect(screen.getByText('É a vez dela')).toBeTruthy();
    expect(screen.queryByRole('button', { name: 'Atender: Caren' })).toBeNull();
    fireEvent.click(screen.getByRole('button', { name: 'A cliente pediu: Caren' }));
    await waitFor(() => expect(screen.getByRole('alert').textContent).toContain('não está esperando'));
    expect(f.mock.calls[0]![0]).toBe('/loja/lista-da-vez/atender');
    expect(corpo(f)).toEqual({ loja: 7, user_id: 3, preferencia: true });
    expect(reload).toHaveBeenCalled();
    // Quem está logada já vem escolhida para entrar.
    fireEvent.click(screen.getByRole('button', { name: 'Entrar na fila' }));
    await waitFor(() => expect(corpo(f)).toEqual({ loja: 7, user_id: 4 }));
  });

  it('UC-VEZ-02 · termina com a venda dela, que vem primeiro na lista', async () => {
    const f = responder(true, { fila: [] });
    render(<ListaDaVez {...PROPS} />);
    fireEvent.click(screen.getByRole('button', { name: 'Terminar: Bia' }));
    const fim = await screen.findByRole('button', { name: 'Terminar' });
    expect((fim as HTMLButtonElement).disabled).toBe(true);
    expect(screen.getAllByRole('radio')[0]!.id).toBe('fim-89');
    fireEvent.click(screen.getByLabelText(/Venda 0089, 10:10/));
    fireEvent.click(fim);
    await waitFor(() => expect(corpo(f)).toMatchObject({ user_id: 2, vendeu: true, transaction_id: 89, motivo: null, product_id: null }));
    await waitFor(() => expect(screen.queryByText(/Terminar o atendimento/)).toBeNull());
  });

  it('UC-VEZ-03 · sem venda pede o motivo e, se faltou tamanho, aceita a peça e o tamanho', async () => {
    const f = responder(true, { fila: [] });
    render(<ListaDaVez {...PROPS} />);
    fireEvent.click(screen.getByRole('button', { name: 'Terminar: Bia' }));
    fireEvent.click(await screen.findByLabelText('Achou caro'));
    expect(screen.queryByLabelText(/Qual peça faltou/)).toBeNull();
    fireEvent.click(screen.getByLabelText('Não tinha o tamanho'));
    fireEvent.change(screen.getByLabelText(/Qual peça faltou/), { target: { value: 'vest' } });
    fireEvent.click(await screen.findByRole('button', { name: 'Vestido' }));
    fireEvent.change(screen.getByLabelText(/Que tamanho/), { target: { value: 'GG' } });
    fireEvent.click(screen.getByRole('button', { name: 'Terminar' }));
    await waitFor(() => expect(corpo(f)).toMatchObject({ vendeu: false, motivo: 'tamanho', product_id: 5, tamanho: 'GG', transaction_id: null }));
  });

  it('UC-VEZ-04 · o resultado só aparece para quem administra', () => {
    const { rerender } = render(<ListaDaVez {...PROPS} />);
    expect(screen.queryByText('Conversão')).toBeNull();
    rerender(<ListaDaVez {...PROPS} resultado={{ atendimentos: 4, vendas: 1, conversao: 25, motivos: [{ motivo: 'tamanho', nome: 'Não tinha o tamanho', vezes: 3 }],
      vendedoras: [{ nome: 'Ana', atendimentos: 4, vendas: 1, conversao: 25 }], faltou: [{ peca: 'Vestido', tamanho: 'GG', vezes: 2 }] }} />);
    expect(screen.getByText('Conversão')).toBeTruthy();
    expect(screen.getByText('1 de 4 · 25%')).toBeTruthy();
    expect(screen.getByText('Vestido, GG')).toBeTruthy();
  });
});

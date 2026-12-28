// Troca de presente (/vendas/troca-de-presente) e o item "Cupom de presente" do menu Imprimir.
// Servidor: tests/Feature/Domain/Loja/TrocaDePresenteTest.php.
import { afterEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';

vi.mock('@inertiajs/react', () => ({ Head: () => null, router: {}, usePage: () => ({ props: {} }), Link: 'a' }));
vi.mock('@/Layouts/AppShellV2', () => ({ default: 'div' }));
vi.mock('@/Pages/Sells/_components/CustomerSearchAutocomplete', () => ({
  default: ({ onSelect }: { onSelect: (c: { id: number; text: string }) => void }) => <button type="button" onClick={() => onSelect({ id: 5, text: 'Ana' })}>Escolher Ana</button>,
}));

import TrocaDePresente from '@/Pages/SellReturn/Presente';
import ImprimirCupomDePresente from '@/Pages/Sells/_components/ImprimirCupomDePresente';

const ACHADA = { venda: { id: 31, numero: '0042', data: '2026-12-20' }, pecas: [{ linha: 8, nome: 'Blusa', tamanho: 'P', sku: 'BL-P', quantidade: 2, podem_voltar: 1 }] };
const responde = (respostas: Record<string, [number, unknown]>) => vi.fn((url: string, _opcoes?: RequestInit) => {
  const [status, corpo] = respostas[url] ?? [404, {}];
  return Promise.resolve({ ok: status < 300, status, json: () => Promise.resolve(corpo) });
});

afterEach(() => { cleanup(); vi.unstubAllGlobals(); });

describe('Troca de presente', () => {
  it('UC-TROCP-01 · lê o cupom, escolhe a peça até o que pode voltar e só então dá o vale a quem trouxe', async () => {
    const fetch = responde({
      '/vendas/troca-de-presente/achar': [200, ACHADA], '/vendas/troca-de-presente/31/credito': [200, { credito: 72 }],
      '/vendas/troca-de-presente/31': [200, { numero: 'DV-0009', credito: 72, cliente: 'Ana' }],
    });
    vi.stubGlobal('fetch', fetch);
    render(<TrocaDePresente codigo="P31" />);
    fireEvent.click(screen.getByRole('button', { name: 'Procurar' }));
    const quantas = await screen.findByLabelText('Quantas de Blusa P voltam');
    const dar = screen.getByRole('button', { name: 'Receber a peça e dar o vale' }) as HTMLButtonElement;
    expect(dar.disabled).toBe(true);
    fireEvent.change(quantas, { target: { value: '5' } });
    fireEvent.blur(quantas);
    await waitFor(() => expect(screen.getByRole('status').textContent).toMatch(/Vale de R\$\s72,00/));
    fireEvent.click(screen.getByRole('button', { name: 'Escolher Ana' }));
    expect(dar.disabled).toBe(false);
    fireEvent.click(dar);
    await waitFor(() => expect(screen.getByTestId('troca-feita').textContent).toMatch(/Ana tem R\$\s72,00 de vale/));
    const ultimo = fetch.mock.calls[fetch.mock.calls.length - 1]!;
    expect(JSON.parse(ultimo[1]!.body as string)).toEqual({ pecas: [{ linha: 8, quantidade: 1 }], contact_id: 5 });
  });

  it('UC-TROCP-02 · código errado mostra o motivo e não abre os outros passos', async () => {
    vi.stubGlobal('fetch', responde({ '/vendas/troca-de-presente/achar': [422, { message: 'Nenhuma venda com este código.' }] }));
    render(<TrocaDePresente codigo="X" />);
    fireEvent.click(screen.getByRole('button', { name: 'Procurar' }));
    expect((await screen.findByRole('alert')).textContent).toBe('Nenhuma venda com este código.');
    expect(screen.queryByText('3. Quem trouxe o presente')).toBeNull();
  });

  it('UC-TROCP-03 · o menu Imprimir só ganha o item com a chave ligada', () => {
    const { container } = render(<ImprimirCupomDePresente url={null} />);
    expect(container.innerHTML).toBe('');
  });
});

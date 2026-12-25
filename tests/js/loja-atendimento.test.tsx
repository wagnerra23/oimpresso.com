// Ajuda no atendimento (/loja/atendimento). A conta é do servidor: tests/Feature/Domain/Loja/AjudaNoAtendimentoTest.php.
import { afterEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';

vi.mock('@inertiajs/react', () => ({ Head: () => null, router: {}, usePage: () => ({ props: {} }), Link: 'a' }));
vi.mock('@/Layouts/AppShellV2', () => ({ default: 'div' }));

import Atendimento from '@/Pages/Loja/Atendimento/Index';

const fetch = vi.fn((url: string) => {
  const corpo = url.startsWith('/loja/atendimento/pecas') ? [{ product_id: 4, variation_id: 7, peca: 'Saia', nome: 'Saia P' }]
    : { combina: { base: 'vendas', pecas: [{ product_id: 8, peca: 'Blusa', vendas: 3, tamanhos: ['P', 'M'] }] }, tamanho: null };
  return Promise.resolve({ ok: true, json: () => Promise.resolve(corpo) });
});
afterEach(() => { cleanup(); vi.unstubAllGlobals(); fetch.mockClear(); });

describe('Ajuda no atendimento', () => {
  it('UC-ATEL-01 · escolhe a peça, vê o que combina com os tamanhos que tem, e segue para a outra', async () => {
    vi.stubGlobal('fetch', fetch);
    render(<Atendimento lojas={{ 1: 'Centro' }} combina tamanho />);
    fireEvent.change(screen.getByLabelText('Peça'), { target: { value: 'sai' } });
    fireEvent.click(await screen.findByRole('button', { name: 'Saia' }));
    expect(await screen.findByText('Tem: P, M · saiu junto em 3 vendas')).toBeTruthy();
    expect(screen.getByText('Escolha a cliente para ver o tamanho dela.')).toBeTruthy();
    fireEvent.click(screen.getByRole('button', { name: 'Ver Blusa' }));
    await waitFor(() => expect(fetch.mock.calls.at(-1)![0]).toBe('/loja/atendimento/sugestao?product_id=8'));
  });

  it('UC-ATEL-02 · sem a chave do tamanho, a tela nem pergunta quem é a cliente', () => {
    render(<Atendimento lojas={{ 1: 'Centro' }} combina tamanho={false} />);
    expect(screen.queryByText('Cliente (para o tamanho)')).toBeNull();
  });
});

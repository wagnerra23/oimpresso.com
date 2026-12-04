// Grupo 5 (2026-11-30) — gaveta Endereço do Cliente: o endereço da nota fiscal (o cadastro do cliente) vira o
// cartão "Principal" no topo da lista, como o protótipo (clientes-page.jsx · CliEnderecoSection). Decisão do dono:
// o "Principal" é o endereço que vai na nota, não o `is_default` da lista — que perde o selo pra não haver dois.
// O lápis abre os mesmos campos de antes (mesmo autosave). O que NÃO prova: px e cores (jsdom não resolve CSS).

import { describe, it, expect, vi, afterEach, beforeEach } from 'vitest';
import { render, screen, cleanup, fireEvent, waitFor, within } from '@testing-library/react';
import EnderecoTab from '@/Pages/Cliente/_drawer/EnderecoTab';

const LISTA = [{ id: 9, label: 'Galpão', one_line: 'Rua A, 100', is_default: true, is_shipping: true }];

beforeEach(() => {
  vi.stubGlobal('fetch', vi.fn(async () => new Response(JSON.stringify({ success: true, data: LISTA, addresses: LISTA }), {
    status: 200, headers: { 'Content-Type': 'application/json' },
  })));
});
afterEach(() => { cleanup(); vi.unstubAllGlobals(); });

const CADASTRO = { id: 5, address_line_1: 'Rua B', numero: '200', neighborhood: 'Centro', city: 'Jaú', state: 'SP', zip_code: '17201000' };

describe('Cliente · endereço principal em cartão', () => {
  it('UC-CIDX-29 · o cadastro aparece como cartão Principal fechado; o lápis abre os mesmos campos', async () => {
    render(<EnderecoTab contact={CADASTRO as never} />);
    const cartao = screen.getByTestId('endereco-principal');
    expect(within(cartao).getByText('Principal')).toBeTruthy();
    expect(within(cartao).getByText('Rua B, 200')).toBeTruthy();
    expect(within(cartao).getByText(/Jaú\/SP/)).toBeTruthy();
    expect(screen.queryByLabelText('CEP')).toBeNull();
    fireEvent.click(within(cartao).getByRole('button', { name: 'Editar endereço do cadastro' }));
    expect(within(cartao).getByLabelText('CEP')).toBeTruthy();
    fireEvent.click(within(cartao).getByRole('button', { name: 'Concluir' }));
    expect(screen.queryByLabelText('CEP')).toBeNull();
  });

  // 2026-12-04: o cartão do cadastro é o da nota fiscal, e o protótipo destaca o de entrega
  // (`.cli-addr-card.is-entrega`) com faixa roxa de 3px à esquerda. jsdom não calcula cor, mas guarda o estilo
  // declarado: o teste confere que o destaque existe, não o tom final.
  it('UC-CIDX-29 · o cartão da nota fiscal tem a faixa roxa do cartão de entrega do protótipo', () => {
    render(<EnderecoTab contact={CADASTRO as never} />);
    const cartao = screen.getByTestId('endereco-principal');
    expect(cartao.style.boxShadow).toContain('inset 3px 0');
    expect(cartao.style.boxShadow).toContain('var(--accent)');
  });

  it('UC-CIDX-29 · cliente sem endereço: o cartão nasce aberto para digitar', () => {
    render(<EnderecoTab contact={{ id: 6 } as never} />);
    expect(within(screen.getByTestId('endereco-principal')).getByLabelText('CEP')).toBeTruthy();
  });

  it('UC-CIDX-29 · o is_default da lista perde o selo Principal: só o cartão do cadastro o tem', async () => {
    render(<EnderecoTab contact={CADASTRO as never} />);
    await waitFor(() => expect(screen.getByText('Galpão')).toBeTruthy());
    expect(screen.getAllByText('Principal')).toHaveLength(1);
  });
});

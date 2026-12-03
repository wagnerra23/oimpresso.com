// 2026-12-02 — formulários da aba Endereço no desenho do protótipo (prototipo-ui/cowork/Wagner/clientes-page.jsx ·
// `.cli-addr-form`): campos aos pares CEP · Logradouro + Número · Complemento + Bairro · Cidade + UF, no endereço do
// cadastro e no "Adicionar" da lista (que tem também o Rótulo ao lado do CEP).
// O que NÃO prova: px e cores (jsdom não resolve CSS). Mesmos campos e mesmo autosave de antes.

import { describe, it, expect, vi, afterEach, beforeEach } from 'vitest';
import { render, screen, cleanup, fireEvent, waitFor, within } from '@testing-library/react';
import EnderecoTab from '@/Pages/Cliente/_drawer/EnderecoTab';

beforeEach(() => {
  vi.stubGlobal('fetch', vi.fn(async () => new Response(JSON.stringify({ success: true, data: [], addresses: [] }), {
    status: 200, headers: { 'Content-Type': 'application/json' },
  })));
});
afterEach(() => { cleanup(); vi.unstubAllGlobals(); });

const rotulosDe = (el: HTMLElement) => [...el.querySelectorAll('label')].map((l) => l.textContent?.trim());

describe('Cliente · aba Endereço como o protótipo', () => {
  it('UC-CIDX-34 · endereço do cadastro: CEP, Logradouro, Número, Complemento, Bairro, Cidade, UF', () => {
    render(<EnderecoTab contact={{ id: 6 } as never} />);
    expect(rotulosDe(screen.getByTestId('endereco-principal'))).toEqual([
      'CEP', 'Logradouro', 'Número', 'Complemento', 'Bairro', 'Cidade', 'UF',
    ]);
  });

  it('UC-CIDX-34 · "Adicionar" da lista: CEP e Rótulo, depois Logradouro e Número, como o protótipo', async () => {
    render(<EnderecoTab contact={{ id: 7, address_line_1: 'Rua B', city: 'Jaú', state: 'SP', zip_code: '17201000' } as never} />);
    fireEvent.click(await screen.findByRole('button', { name: /Adicionar/ }));
    await waitFor(() => expect(document.getElementById('ea-cep')).toBeTruthy());
    const form = document.getElementById('ea-cep')!.closest('[data-slot="grid"]') as HTMLElement;
    expect(rotulosDe(form).slice(0, 8)).toEqual([
      'CEP', 'Rótulo', 'Logradouro', 'Número', 'Complemento', 'Bairro', 'Cidade', 'UF',
    ]);
    expect(within(form).getByLabelText('CEP')).toBeTruthy();
  });
});

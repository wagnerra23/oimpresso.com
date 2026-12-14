// UC-CIDX-41 · Cliente — "Novo cliente" abre no último tipo (PF/PJ) escolhido, não sempre em PJ.
//
// Pedido [W] 2026-12-07 para a ROTA LIVRE (loja de roupas, vende para pessoa física): a gaveta do
// cadastro novo abria sempre em "Pessoa jurídica" (protótipo `cliente-drawer760.jsx`). Agora abre no
// último tipo que a pessoa escolheu neste navegador (localStorage); sem histórico, abre em PF (UC-CIDX-48,
// atrito T5 da medição por tarefa de 2026-12-14).
// Cadastro novo = o que `POST /cliente/draft` cria: nome vazio e sem tipo. Cadastro existente sem tipo
// não muda (segue PJ). Aberto em PF pela memória, o tipo é gravado (PATCH), como se a pessoa tivesse
// clicado, para não reabrir em PJ com CPF no campo de CNPJ.
//
// Mede o componente REAL (IdentificacaoTab); o fetch é stub e registra os corpos enviados.

import { describe, it, expect, vi, afterEach, beforeEach } from 'vitest';
import { render, screen, cleanup, fireEvent, waitFor } from '@testing-library/react';
import IdentificacaoTab from '@/Pages/Cliente/_drawer/IdentificacaoTab';
import { TIPO_LEMBRADO_KEY } from '@/Pages/Cliente/_drawer/tipo-lembrado';

let corpos: Array<Record<string, unknown>> = [];

beforeEach(() => {
  corpos = [];
  window.localStorage.clear();
  vi.stubGlobal('fetch', vi.fn(async (_url: string, init?: RequestInit) => {
    corpos.push(JSON.parse(String(init?.body ?? '{}')));
    return new Response(JSON.stringify({ success: true, contact: {} }), {
      status: 200, headers: { 'Content-Type': 'application/json' },
    });
  }));
});
afterEach(() => { cleanup(); vi.unstubAllGlobals(); window.localStorage.clear(); });

const marcado = () => screen.getAllByRole('radio').find((b) => b.getAttribute('aria-checked') === 'true')?.textContent?.trim();
const novo = { id: 501, name: '', tipo: null };

describe('Cliente · Novo cliente lembra o último tipo', () => {
  it('UC-CIDX-48 · sem histórico, o cadastro novo abre em Pessoa física e grava o tipo PF', async () => {
    render(<IdentificacaoTab contact={novo} />);
    expect(marcado()).toBe('Pessoa física');
    await waitFor(() => expect(corpos).toContainEqual({ tipo: 'PF' }));
  });

  it('UC-CIDX-41 · Pessoa jurídica lembrada: o cadastro novo abre em PJ e não grava nada', async () => {
    window.localStorage.setItem(TIPO_LEMBRADO_KEY, 'PJ');
    render(<IdentificacaoTab contact={novo} />);
    expect(marcado()).toBe('Pessoa jurídica');
    await new Promise((r) => setTimeout(r, 0));
    expect(corpos).toEqual([]);
  });

  it('UC-CIDX-41 · escolher Pessoa física fica lembrado e o próximo cadastro novo abre em PF, gravando o tipo', async () => {
    const { unmount } = render(<IdentificacaoTab contact={{ id: 500, name: 'Maria', tipo: 'PJ' }} />);
    fireEvent.click(screen.getByRole('radio', { name: /Pessoa física/ }));
    expect(window.localStorage.getItem(TIPO_LEMBRADO_KEY)).toBe('PF');
    unmount();
    corpos = [];

    render(<IdentificacaoTab contact={novo} />);
    expect(marcado()).toBe('Pessoa física');
    await waitFor(() => expect(corpos).toContainEqual({ tipo: 'PF' }));
  });

  it('UC-CIDX-41 · cadastro existente sem tipo não muda pela memória (segue PJ)', () => {
    window.localStorage.setItem(TIPO_LEMBRADO_KEY, 'PF');
    render(<IdentificacaoTab contact={{ id: 502, name: 'Cliente antigo', tipo: null }} />);
    expect(marcado()).toBe('Pessoa jurídica');
  });

  it('UC-CIDX-48 · localStorage que lança erro não quebra a gaveta (cadastro novo abre em PF)', () => {
    const spy = vi.spyOn(Storage.prototype, 'getItem').mockImplementation(() => { throw new Error('bloqueado'); });
    render(<IdentificacaoTab contact={novo} />);
    expect(marcado()).toBe('Pessoa física');
    spy.mockRestore();
  });
});

// 2026-12-02 — aba Identificação da gaveta do Cliente no desenho do protótipo
// (prototipo-ui/cowork/Wagner/cliente-drawer760.jsx · CdIdentificacao): seletor "Pessoa jurídica | Pessoa física"
// nessa ordem, "Como é conhecido", "Contato principal" e "Cargo do contato" também na pessoa física,
// "Inscrição municipal" na jurídica, e a dica embaixo do campo em vez de "(opcional)" no rótulo.
// O que NÃO prova: px e cores (jsdom não resolve CSS) — isso foi medido nos dois lados com getComputedStyle.

import { describe, it, expect, vi, afterEach, beforeEach } from 'vitest';
import { render, screen, cleanup, fireEvent, waitFor } from '@testing-library/react';
import IdentificacaoTab from '@/Pages/Cliente/_drawer/IdentificacaoTab';

let corpos: Array<Record<string, unknown>> = [];

beforeEach(() => {
  corpos = [];
  vi.stubGlobal('fetch', vi.fn(async (_url: string, init?: RequestInit) => {
    corpos.push(JSON.parse(String(init?.body ?? '{}')));
    return new Response(JSON.stringify({ success: true, contact: {} }), {
      status: 200, headers: { 'Content-Type': 'application/json' },
    });
  }));
});
afterEach(() => { cleanup(); vi.unstubAllGlobals(); });

describe('Cliente · aba Identificação como o protótipo', () => {
  it('UC-CIDX-30 · o seletor mostra Pessoa jurídica primeiro, depois Pessoa física', () => {
    render(<IdentificacaoTab contact={{ id: 1, name: 'Gráfica Teste', tipo: 'PJ' }} />);
    const opcoes = screen.getAllByRole('radio').map((b) => b.textContent?.trim());
    expect(opcoes).toEqual(['Pessoa jurídica', 'Pessoa física']);
  });

  it('UC-CIDX-30 · pessoa física: Como é conhecido, Contato principal e Cargo do contato aparecem', () => {
    render(<IdentificacaoTab contact={{ id: 2, name: 'Marina Costa', tipo: 'PF' }} />);
    expect(screen.getByLabelText('Como é conhecido')).toBeTruthy();
    expect(screen.getByLabelText('Contato principal')).toBeTruthy();
    expect(screen.getByLabelText('Cargo do contato')).toBeTruthy();
    expect(screen.queryByLabelText('Inscrição municipal')).toBeNull();
  });

  it('UC-CIDX-30 · pessoa jurídica: Inscrição municipal aparece com o valor do cadastro e grava ao sair do campo', async () => {
    render(<IdentificacaoTab contact={{ id: 3, name: 'Gráfica Teste', tipo: 'PJ', inscricao_municipal: '12345' }} />);
    const campo = screen.getByLabelText('Inscrição municipal') as HTMLInputElement;
    expect(campo.value).toBe('12345');
    fireEvent.change(campo, { target: { value: '67890' } });
    fireEvent.blur(campo);
    await waitFor(() => expect(corpos).toContainEqual({ inscricao_municipal: '67890' }));
  });

  it('UC-CIDX-30 · a dica fica embaixo do campo e o rótulo não leva "(opcional)"', () => {
    render(<IdentificacaoTab contact={{ id: 4, name: 'Gráfica Teste', tipo: 'PJ' }} />);
    expect(screen.getByText('Contato principal').textContent).toBe('Contato principal');
    expect(screen.getByText('Busca na Receita preenche razão social e endereço')).toBeTruthy();
    expect(screen.queryByText('(opcional)')).toBeNull();
  });
});

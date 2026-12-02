// 2026-12-02 — aba Classificação da gaveta do Cliente no desenho do protótipo
// (prototipo-ui/cowork/Wagner/cliente-drawer760.jsx · CdClassificacao): "Segmento" passa a ser lista (não mais
// 6 botões), e os rótulos de campo e de bloco vêm em caixa alta, com "clique pra alternar" sem parênteses.
// O que NÃO prova: px e cores (jsdom não resolve CSS) — isso foi medido nos dois lados com getComputedStyle.

import { describe, it, expect, vi, afterEach, beforeEach } from 'vitest';
import { render, screen, cleanup } from '@testing-library/react';
import ClassificacaoTab from '@/Pages/Cliente/_drawer/ClassificacaoTab';

beforeEach(() => {
  vi.stubGlobal('fetch', vi.fn(async () => new Response(JSON.stringify({ success: true, contact: {} }), {
    status: 200, headers: { 'Content-Type': 'application/json' },
  })));
});
afterEach(() => { cleanup(); vi.unstubAllGlobals(); });

describe('Cliente · aba Classificação como o protótipo', () => {
  it('UC-CIDX-32 · Segmento é uma lista (não mais 6 botões) e mostra o segmento gravado', () => {
    render(<ClassificacaoTab contact={{ id: 1, name: 'Gráfica Teste', segmento: 'atacado', is_customer: true } as never} />);
    expect(screen.queryByRole('radiogroup', { name: 'Segmento do cliente' })).toBeNull();
    const lista = document.getElementById('cl-segmento');
    expect(lista?.getAttribute('role')).toBe('combobox');
    expect(lista?.textContent).toContain('Atacado / distribuição');
  });

  it('UC-CIDX-32 · ordem: Papéis, Segmento, Status, Tags', () => {
    const { container } = render(<ClassificacaoTab contact={{ id: 2, name: 'Gráfica Teste', is_customer: true } as never} />);
    const rotulos = [...container.querySelectorAll('label')].map((l) => l.textContent?.trim()).slice(0, 4);
    expect(rotulos).toEqual(['Papéis clique pra alternar', 'Segmento', 'Status', 'Tags clique pra alternar']);
  });
});

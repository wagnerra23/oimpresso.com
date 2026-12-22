// Comunicação Visual · orçamento — "hoje" é o dia de Brasília, também depois das 21h.
//
// Cobre UC-CVSAL-09 (ComunicacaoVisual/Index.casos.md). O orçamento salvo à noite ia com a data de emissão de amanhã.
// O relógio e o porquê estão em ./apoio/noite-em-brasilia.
//
// Comando: npx vitest run tests/js/cv-hoje-no-fuso-do-brasil.test.tsx

import { describe, expect, it, vi } from 'vitest';
import { fireEvent, render, screen, waitFor } from '@testing-library/react';
import { HOJE, noiteEmBrasilia } from './apoio/noite-em-brasilia';

vi.mock('@inertiajs/react', async () => (await import('./apoio/noite-em-brasilia')).inertiaFalso());
vi.mock('@/Layouts/AppShellV2', async () => (await import('./apoio/noite-em-brasilia')).shellFalso());
vi.mock('@/Pages/Sells/_components/CustomerSearchAutocomplete', () => ({ default: () => null }));

import Index from '@/Pages/ComunicacaoVisual/Index';

describe('UC-CVSAL-09 · às 22h de Brasília, "hoje" ainda é hoje', () => {
  noiteEmBrasilia('UC-CVSAL-09');

  it('UC-CVSAL-09 o orçamento é conferido e gravado com a data de emissão de hoje', async () => {
    const pedidos: { url: string; corpo: Record<string, unknown> }[] = [];
    vi.stubGlobal('fetch', vi.fn(async (url: string, init?: RequestInit) => {
      pedidos.push({ url: String(url), corpo: JSON.parse(String(init?.body ?? '{}')) });
      const salvar = String(url).endsWith('/orcamentos');
      return { ok: true, status: salvar ? 201 : 200, json: async () => (salvar ? { id: 10, numero: 'ORC-1', status: 'rascunho' } : { subtotal: 120, total: 120, itens: [] }) };
    }));
    render(<Index podeCriar bizName="Gráfica Teste" recentes={[]} />);
    fireEvent.change(screen.getByLabelText('Preço por metro quadrado'), { target: { value: '60' } });
    fireEvent.click(screen.getByRole('button', { name: /Salvar orçamento/ }));
    await waitFor(() => expect(pedidos.filter((p) => p.url.includes('/comunicacao-visual/api/'))).toHaveLength(2));
    for (const p of pedidos.filter((x) => x.url.includes('/comunicacao-visual/api/'))) expect(p.corpo.data_emissao).toBe(HOJE);
  });
});

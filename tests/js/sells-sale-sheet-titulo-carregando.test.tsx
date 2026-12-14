// Consulta de vendas — a gaveta da venda tem título também enquanto carrega.
//
// Cobre UC-SIDX-11 (resources/js/Pages/Sells/Index.casos.md). Fonte: teste de usabilidade por
// tarefa, T6 (memory/requisitos/_DesignSystem/USABILIDADE-POR-TAREFA.md §5): "DialogContent sem
// DialogTitle" no console ao abrir a venda. Enquanto a venda carrega (ou se a carga falha) a
// gaveta não tinha título: o Radix acusa no console e o leitor de tela anuncia janela sem nome.
//
// Lane: Vitest do `Frontend / Vite build` (.github/workflows/ci.yml).
// Comando: npx vitest run tests/js/sells-sale-sheet-titulo-carregando.test.tsx

import { describe, it, expect, afterEach, beforeEach, vi } from 'vitest';
import { render, screen, cleanup, waitFor } from '@testing-library/react';

import SaleSheet from '@/Pages/Sells/_components/SaleSheet';

let erros: ReturnType<typeof vi.spyOn>;

beforeEach(() => {
  erros = vi.spyOn(console, 'error').mockImplementation(() => {});
});

afterEach(() => {
  cleanup();
  vi.unstubAllGlobals();
  vi.restoreAllMocks();
});

const avisouSemTitulo = () =>
  erros.mock.calls.some((args) => args.some((a) => String(a).includes('DialogTitle')));

describe('UC-SIDX-11 · Gaveta da venda tem título enquanto carrega', () => {
  it('UC-SIDX-11 carregando: a gaveta se chama "Carregando a venda" e o console não acusa', async () => {
    // A venda nunca chega: a gaveta fica no estado de carga.
    vi.stubGlobal('fetch', vi.fn(() => new Promise(() => {})));

    render(<SaleSheet saleId={42} open onOpenChange={() => {}} />);

    const gaveta = await screen.findByRole('dialog');
    expect(gaveta.getAttribute('aria-labelledby')).toBeTruthy();
    expect(screen.getByText('Carregando a venda')).toBeTruthy();
    expect(avisouSemTitulo()).toBe(false);
  });

  it('UC-SIDX-11 carga falhou: a gaveta se chama "Não foi possível carregar a venda"', async () => {
    vi.stubGlobal('fetch', vi.fn(async () => ({ ok: false, status: 500, json: async () => ({}) })));

    render(<SaleSheet saleId={42} open onOpenChange={() => {}} />);

    await waitFor(() =>
      expect(screen.getAllByText('Não foi possível carregar a venda').length).toBeGreaterThan(0),
    );
    const titulo = document.getElementById(screen.getByRole('dialog').getAttribute('aria-labelledby') ?? '');
    expect(titulo?.textContent).toBe('Não foi possível carregar a venda');
    expect(avisouSemTitulo()).toBe(false);
  });
});

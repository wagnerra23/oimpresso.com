// Vendas — a prévia da NF-e é a real antes de transmitir.
//
// Cobre UC-VSHOW-41 (resources/js/Pages/Sells/Show.casos.md). Antes a janela mostrava um XML feito na tela.
// Lane: Vitest do `Frontend / Vite build` (.github/workflows/ci.yml).

import { afterEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen } from '@testing-library/react';

vi.mock('@inertiajs/react', () => ({ router: { visit: vi.fn(), reload: vi.fn() } }));
vi.mock('@/Pages/Sells/_components/naturezaLancamento', () => ({
  NATUREZA_PADRAO: 'padrao', operacaoIdDaEscolha: () => null, useNaturezasLancamento: () => [],
}));

import VdNfeEmitModal from '@/Pages/Sells/_components/VdNfeEmitModal';

afterEach(() => { cleanup(); vi.unstubAllGlobals(); });

const resposta = (corpo: unknown, status = 200) => new Response(JSON.stringify(corpo), { status, headers: { 'Content-Type': 'application/json' } });

describe('UC-VSHOW-41 · prévia da NF-e', () => {
  const daVenda = { id: 42, invoice_no: 'V-42', customer_name: 'Cliente Fictício', total: 100, uf_emitente: 'SC', uf_destinatario: 'SC',
    itemsList: [{ id: 1, produto: 'Lona', ncm: '39219019', cfop: '5102', cst: '102', qtd: 1, unit: 100, subtotal: 100 }] };

  it('UC-VSHOW-41 mostra o XML do servidor e o aviso, e só então deixa avançar', async () => {
    vi.stubGlobal('fetch', vi.fn(async () => resposta({ xml: '<NFe><nNF>77</nNF></NFe>', avisos: ['Este cliente já tem a nota 41 do mesmo valor.'] })));
    render(<VdNfeEmitModal open venda={daVenda} onClose={() => {}} />);
    fireEvent.click(screen.getByRole('button', { name: /Avançar/ }));
    expect((screen.getByRole('button', { name: /Transmitir/ }) as HTMLButtonElement).disabled).toBe(true);
    await screen.findByText(/<nNF>77<\/nNF>/);
    expect(screen.getByText(/já tem a nota 41/)).toBeTruthy();
    expect((screen.getByRole('button', { name: /Transmitir/ }) as HTMLButtonElement).disabled).toBe(false);
    expect(fetch).toHaveBeenCalledWith('/nfe-brasil/api/transactions/42/previa', expect.anything());
  });

  it('UC-VSHOW-41 com erro na montagem diz o motivo e não deixa transmitir', async () => {
    vi.stubGlobal('fetch', vi.fn(async () => resposta({ xml: null, avisos: [], message: 'Falta o município do emitente.', acao: { label: 'Abrir os dados da empresa', url: '/fiscal/config' } }, 422)));
    render(<VdNfeEmitModal open venda={daVenda} onClose={() => {}} />);
    fireEvent.click(screen.getByRole('button', { name: /Avançar/ }));
    await screen.findByText(/Falta o município do emitente\./);
    expect(screen.getByRole('link', { name: 'Abrir os dados da empresa' }).getAttribute('href')).toBe('/fiscal/config');
    expect((screen.getByRole('button', { name: /Transmitir/ }) as HTMLButtonElement).disabled).toBe(true);
  });
});

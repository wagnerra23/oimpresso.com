// A prévia da nota que não chega diz o que houve e oferece "Tentar de novo" (UC-VSHOW-48). Antes era "Não foi possível montar a prévia", e só.
//
// Lane: Vitest do `Frontend / Vite build` (.github/workflows/ci.yml).

import { afterEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen } from '@testing-library/react';

vi.mock('@inertiajs/react', () => ({ router: { visit: vi.fn(), reload: vi.fn() }, usePage: () => ({ props: {} }) }));
vi.mock('@/Pages/Sells/_components/naturezaLancamento', async (original) => ({
  ...(await original<object>()), operacaoIdDaEscolha: () => null, useNaturezasLancamento: () => [],
}));
vi.mock('@/Hooks/useEmissoesPorTransaction', () => ({ useEmissoesPorTransaction: () => ({ emissoes: [], loading: false, error: null, isPolling: false, refetch: vi.fn() }) }));

import { pedirPrevia } from '@/Components/NfeBrasil/pedirPrevia';
import FiscalSection from '@/Pages/Sells/_components/FiscalSection';
import VdNfeEmitModal from '@/Pages/Sells/_components/VdNfeEmitModal';

afterEach(() => { cleanup(); vi.unstubAllGlobals(); });

const json = (corpo: unknown, status = 200) => new Response(JSON.stringify(corpo), { status, headers: { 'Content-Type': 'application/json' } });
const pagina = (status = 200) => new Response('<html>Checking your browser</html>', { status });
const CERTA = { xml: '<NFe/>', avisos: [], resumo: { cliente: 'Cliente Ficticio', total: 10, troco: 0, pagamentos: [], duplicatas: [] } };

describe('UC-VSHOW-48 · a prévia que não chega', () => {
  it.each([
    ['sem conexão', () => Promise.reject(new TypeError('Failed to fetch')), /sem conexão/],
    ['outra página no lugar', () => Promise.resolve(pagina()), /outra página no lugar da prévia \(código 200\)/],
    ['hospedagem fora', () => Promise.resolve(pagina(503)), /código 503/],
    ['entrada vencida', () => Promise.resolve(json({ message: 'Unauthenticated.' }, 401)), /entrada no sistema venceu/],
    ['sem permissão', () => Promise.resolve(json({}, 403)), /não tem permissão/],
    ['venda que a pessoa não alcança', () => Promise.resolve(json({ error: 'transaction_not_found' }, 404)), /não foi encontrada/],
    ['recusa sem texto', () => Promise.resolve(json({ xml: null, avisos: [] }, 500)), /não disse o motivo \(código 500\)/],
  ])('UC-VSHOW-48 · %s: diz o que houve, que nada foi enviado, e deixa tentar de novo', async (_nome, resposta, motivo) => {
    vi.stubGlobal('fetch', vi.fn(resposta));
    const p = await pedirPrevia('/x');
    expect(p.message).toMatch(motivo);
    expect(p.message).toMatch(/Nada foi enviado\.$/);
    expect(p).toMatchObject({ xml: null, deNovo: true });
  });

  it('UC-VSHOW-48 · a recusa com motivo do servidor passa como veio, com o botão dela e sem "Tentar de novo"', async () => {
    vi.stubGlobal('fetch', vi.fn(async () => json({ xml: null, avisos: [], message: 'Falta a rua.', acao: { label: 'Abrir', url: '/contacts/1' } }, 422)));
    expect(await pedirPrevia('/x')).toMatchObject({ message: 'Falta a rua.', acao: { url: '/contacts/1' }, deNovo: false });
  });

  it('UC-VSHOW-48 · na venda, "Tentar de novo" pede outra vez e mostra a prévia', async () => {
    let vez = 0;
    vi.stubGlobal('fetch', vi.fn(async (url: string) => (url.includes('/previa') ? (vez++ === 0 ? pagina() : json(CERTA)) : json({ separavel: false }))));
    render(<FiscalSection saleId={42} />);
    fireEvent.click(screen.getByRole('button', { name: /Emitir NF-e$/ }));
    await screen.findByText(/outra página no lugar/);
    expect((screen.getByRole('button', { name: 'Confirmar e emitir' }) as HTMLButtonElement).disabled).toBe(true);
    fireEvent.click(screen.getByRole('button', { name: 'Tentar de novo' }));
    await screen.findByText(/Cliente Ficticio/);
    expect(screen.queryByRole('button', { name: 'Tentar de novo' })).toBeNull();
  });

  it('UC-VSHOW-48 · na janela de emitir, também', async () => {
    let vez = 0;
    vi.stubGlobal('fetch', vi.fn(async () => (vez++ === 0 ? pagina(503) : json(CERTA))));
    render(<VdNfeEmitModal open onClose={() => {}} venda={{ id: 42, invoice_no: 'V-42', customer_name: 'Cliente', total: 100, uf_emitente: 'SC', uf_destinatario: 'SC',
      itemsList: [{ id: 1, produto: 'Lona', ncm: '39219019', cfop: '5102', cst: '102', qtd: 1, unit: 100, subtotal: 100 }] }} />);
    fireEvent.click(screen.getByRole('button', { name: /Avançar/ }));
    fireEvent.click(await screen.findByRole('button', { name: 'Tentar de novo' }));
    await screen.findByText('<NFe/>');
  });
});

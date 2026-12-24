// Vendas — emitir NF-e de várias vendas de uma vez e ver a prévia real antes de transmitir.
//
// Cobre UC-SIDX-41 (resources/js/Pages/Sells/Index.casos.md) e UC-VSHOW-41 (Show.casos.md). As duas janelas
// inventavam o resultado: o lote sorteava autorização e protocolo, e a prévia mostrava um XML feito na tela.
// Lane: Vitest do `Frontend / Vite build` (.github/workflows/ci.yml).

import { afterEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';

vi.mock('@inertiajs/react', () => ({ router: { visit: vi.fn(), reload: vi.fn() } }));
vi.mock('@/Pages/Sells/_components/naturezaLancamento', () => ({
  NATUREZA_PADRAO: 'padrao', operacaoIdDaEscolha: () => null, useNaturezasLancamento: () => [],
}));

import VdBulkEmitModal from '@/Pages/Sells/_components/VdBulkEmitModal';
import VdNfeEmitModal from '@/Pages/Sells/_components/VdNfeEmitModal';

afterEach(() => { cleanup(); vi.unstubAllGlobals(); });

const resposta = (corpo: unknown, status = 200) => new Response(JSON.stringify(corpo), { status, headers: { 'Content-Type': 'application/json' } });
const venda = (id: number) => ({ id, invoice_no: `V-${id}`, customer_name: 'Cliente Fictício', kind: 'nfe' as const });

describe('UC-SIDX-41 · emitir NF-e de várias vendas', () => {
  it('UC-SIDX-41 chama a emissão de cada venda e mostra o resultado de cada uma', async () => {
    const chamadas: string[] = [];
    vi.stubGlobal('fetch', vi.fn(async (url: string) => {
      chamadas.push(url);
      if (url.includes('/1/')) return resposta({ emissao: { id: 9, status: 'autorizada', numero: 501 } });
      if (url.includes('/2/')) return resposta({ message: 'Cliente sem inscrição estadual.' }, 422);
      return resposta({ emissao: { id: 10, status: 'pendente' } });
    }));
    const fim = vi.fn();
    render(<VdBulkEmitModal open items={[venda(1), venda(2), venda(3)]} onClose={() => {}} onCompleted={fim} />);
    expect(chamadas).toEqual([]);
    fireEvent.click(screen.getByRole('button', { name: 'Emitir 3 notas' }));
    await waitFor(() => expect(fim).toHaveBeenCalledWith(1, 2));
    expect(chamadas).toEqual(['/nfe-brasil/transactions/1/emitir', '/nfe-brasil/transactions/2/emitir', '/nfe-brasil/transactions/3/emitir']);
    expect(screen.getByText('NF-e 501 autorizada')).toBeTruthy();
    expect(screen.getByText('Cliente sem inscrição estadual.')).toBeTruthy();
    expect(screen.getByText(/sem resposta da SEFAZ ainda/)).toBeTruthy();
  });

  it('UC-SIDX-41 parar no meio não emite as que faltam', async () => {
    let soltar: (r: Response) => void = () => {};
    const f = vi.fn(() => new Promise<Response>((ok) => { soltar = ok; }));
    vi.stubGlobal('fetch', f);
    const fim = vi.fn();
    render(<VdBulkEmitModal open items={[venda(1), venda(2)]} onClose={() => {}} onCompleted={fim} />);
    fireEvent.click(screen.getByRole('button', { name: 'Emitir 2 notas' }));
    fireEvent.click(await screen.findByRole('button', { name: /Parar depois desta/ }));
    soltar(resposta({ emissao: { id: 9, status: 'autorizada', numero: 501 } }));
    await waitFor(() => expect(fim).toHaveBeenCalledWith(1, 0));
    expect(f).toHaveBeenCalledTimes(1);
  });
});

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
    vi.stubGlobal('fetch', vi.fn(async () => resposta({ xml: null, avisos: [], message: 'Falta o município do emitente.' }, 422)));
    render(<VdNfeEmitModal open venda={daVenda} onClose={() => {}} />);
    fireEvent.click(screen.getByRole('button', { name: /Avançar/ }));
    await screen.findByText('Falta o município do emitente.');
    expect((screen.getByRole('button', { name: /Transmitir/ }) as HTMLButtonElement).disabled).toBe(true);
  });
});

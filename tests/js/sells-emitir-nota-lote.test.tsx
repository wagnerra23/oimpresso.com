// Vendas — emitir NF-e de várias vendas de uma vez emite de verdade.
//
// Cobre UC-SIDX-41 (resources/js/Pages/Sells/Index.casos.md). A janela sorteava autorização e protocolo.
// Lane: Vitest do `Frontend / Vite build` (.github/workflows/ci.yml).

import { afterEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';

vi.mock('@inertiajs/react', () => ({ router: { visit: vi.fn(), reload: vi.fn() } }));

import VdBulkEmitModal from '@/Pages/Sells/_components/VdBulkEmitModal';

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

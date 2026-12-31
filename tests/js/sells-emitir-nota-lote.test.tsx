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
const venda = (id: number) => ({ id, invoice_no: `V-${id}`, customer_name: 'Cliente Fictício' });

describe('UC-SIDX-41 · emitir NF-e de várias vendas', () => {
  it('UC-SIDX-41 chama a emissão de cada venda e mostra o resultado de cada uma', async () => {
    const chamadas: string[] = [];
    vi.stubGlobal('fetch', vi.fn(async (url: string) => {
      if (url.endsWith('/separacao')) return resposta({ separavel: false }); // só mercadoria
      chamadas.push(url);
      if (url.includes('/1/')) return resposta({ emissao: { id: 9, status: 'autorizada', numero: 501 } });
      if (url.includes('/2/')) return resposta({ message: 'Cliente sem inscrição estadual.' }, 422);
      return resposta({ emissao: { id: 10, status: 'pendente' } });
    }));
    const fim = vi.fn();
    render(<VdBulkEmitModal open items={[venda(1), venda(2), venda(3)]} onClose={() => {}} onCompleted={fim} />);
    expect(chamadas).toEqual([]);
    fireEvent.click(screen.getByRole('button', { name: 'Emitir as notas de 3 vendas' }));
    await waitFor(() => expect(fim).toHaveBeenCalledWith(1, 2));
    expect(chamadas).toEqual(['/nfe-brasil/transactions/1/emitir', '/nfe-brasil/transactions/2/emitir', '/nfe-brasil/transactions/3/emitir']);
    expect(screen.getByText('NF-e 501 autorizada')).toBeTruthy();
    expect(screen.getByText('Cliente sem inscrição estadual.')).toBeTruthy();
    expect(screen.getByText(/sem resposta da SEFAZ ainda/)).toBeTruthy();
  });

  it('UC-SIDX-41 parar no meio não emite as que faltam', async () => {
    let soltar: (r: Response) => void = () => {};
    const f = vi.fn(() => new Promise<Response>((ok) => { soltar = ok; }));
    vi.stubGlobal('fetch', (url: string) => (url.endsWith('/separacao') ? Promise.resolve(resposta({ separavel: false })) : f()));
    const fim = vi.fn();
    render(<VdBulkEmitModal open items={[venda(1), venda(2)]} onClose={() => {}} onCompleted={fim} />);
    fireEvent.click(screen.getByRole('button', { name: 'Emitir as notas de 2 vendas' }));
    fireEvent.click(await screen.findByRole('button', { name: /Parar depois desta/ }));
    await waitFor(() => expect(f).toHaveBeenCalledTimes(1));
    soltar(resposta({ emissao: { id: 9, status: 'autorizada', numero: 501 } }));
    await waitFor(() => expect(fim).toHaveBeenCalledWith(1, 0));
    expect(f).toHaveBeenCalledTimes(1);
  });
});

describe('UC-SIDX-42 · no lote, cada venda recebe a nota dela', () => {
  const parte = (total: number) => ({ total });
  const lote = async (separacao: unknown, emissao: (url: string, corpo: Record<string, unknown>) => Response) => {
    const chamadas: Array<[string, unknown]> = [];
    vi.stubGlobal('fetch', vi.fn(async (url: string, o?: RequestInit) => {
      if (url.endsWith('/separacao')) return resposta(separacao);
      const corpo = JSON.parse(String(o?.body ?? '{}'));
      chamadas.push([url, corpo]);
      return emissao(url, corpo);
    }));
    const fim = vi.fn();
    render(<VdBulkEmitModal open items={[venda(1)]} onClose={() => {}} onCompleted={fim} />);
    fireEvent.click(screen.getByRole('button', { name: 'Emitir as notas de 1 venda' }));
    await waitFor(() => expect(fim).toHaveBeenCalled());
    return { chamadas, fim };
  };

  it('UC-SIDX-42 venda só de serviço vai para a NFS-e, e nenhuma NF-e é pedida', async () => {
    const { chamadas, fim } = await lote({ separavel: false, mercadoria: parte(0), servico: parte(200) }, () => resposta({ status: 'processando', notas: 2 }, 202));
    expect(chamadas).toEqual([['/nfse/transactions/1/emitir', {}]]);
    expect(fim).toHaveBeenCalledWith(1, 0);
    expect(screen.getByText(/2 NFS-e enviadas, uma por código de serviço/)).toBeTruthy();
  });

  it('UC-SIDX-42 venda mista: a NF-e primeiro, a NFS-e depois, as duas separadas', async () => {
    const { chamadas } = await lote({ separavel: true, mercadoria: parte(80), servico: parte(200) }, (url) => (url.startsWith('/nfse') ? resposta({ notas: 1 }, 202) : resposta({ emissao: { id: 1, status: 'autorizada', numero: 77 } })));
    expect(chamadas).toEqual([['/nfe-brasil/transactions/1/emitir', { modelo: '55', separada: true }], ['/nfse/transactions/1/emitir', { separada: true }]]);
    expect(screen.getByText(/NF-e 77 autorizada e NFS-e enviada/)).toBeTruthy();
  });

  it('UC-SIDX-42 NF-e recusada segura a NFS-e, e a linha traz o motivo com o botão que resolve', async () => {
    const { chamadas, fim } = await lote({ separavel: true, mercadoria: parte(80), servico: parte(200) }, () =>
      resposta({ error: 'cliente_sem_documento', message: 'O cliente está sem CPF ou CNPJ válido no cadastro.', acao: { label: 'Abrir o cadastro do cliente', url: '/contacts/5' } }, 422));
    expect(chamadas).toHaveLength(1);
    expect(fim).toHaveBeenCalledWith(0, 1);
    expect(screen.getByRole('link', { name: 'Abrir o cadastro do cliente' }).getAttribute('href')).toBe('/contacts/5');
    expect(screen.getByText(/A NFS-e não foi enviada/)).toBeTruthy();
  });

  it('UC-SIDX-42 produto sem natureza: nada é enviado, e a linha diz qual e onde escolher', async () => {
    const { chamadas } = await lote({ separavel: true, servico: parte(10), aviso_pendentes: { texto: 'Falta dizer se este produto é mercadoria ou serviço: Placa.', acao: { label: 'Dizer se é mercadoria ou serviço', url: '/nfe-brasil/tributacao?aba=produtos' } } }, () => resposta({}));
    expect(chamadas).toEqual([]);
    expect(screen.getByRole('link', { name: 'Dizer se é mercadoria ou serviço' })).toBeTruthy();
  });

  it('UC-SIDX-42 erro do sistema: um toque avisa a equipe com o que o sistema disse', async () => {
    const { chamadas } = await lote({ separavel: false }, (url) => (url.includes('sinal') ? resposta({ ok: true, id: 9, msg: 'Recebido. É o chamado 9. A resposta aparece aqui.' }, 201)
      : resposta({ error: 'emissao_falhou', message: 'O sistema não conseguiu montar a nota.', acao: { label: 'Avisar a equipe', url: null, avisar: 'A nota da venda V-1 não saiu. O sistema disse: x' } }, 500)));
    fireEvent.click(screen.getByRole('button', { name: 'Avisar a equipe' }));
    expect(await screen.findByText(/É o chamado 9/)).toBeTruthy();
    expect(chamadas[1]).toEqual(['/voz-do-cliente/sinal', expect.objectContaining({ texto: 'A nota da venda V-1 não saiu. O sistema disse: x', tipo: 'problema' })]);
  });
});

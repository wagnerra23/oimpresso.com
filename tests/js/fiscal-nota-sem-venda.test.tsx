// Fiscal — a janela "Nota sem venda" confere antes de emitir e manda o mesmo pedido uma vez só.
// Cobre UC-FNFE-119 e UC-FNFE-120 (resources/js/Pages/Fiscal/Nfe.casos.md).
// Lane: Vitest do `Frontend / Vite build` (.github/workflows/ci.yml).

import { afterEach, beforeAll, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';

const post = vi.hoisted(() => vi.fn());
vi.mock('@inertiajs/react', () => ({ router: { post } }));

import NotaDeOperacaoModal from '@/Pages/Fiscal/_components/NotaDeOperacaoModal';

beforeAll(() => {
  // O Select do Radix usa APIs de ponteiro e rolagem que o jsdom não tem.
  Element.prototype.hasPointerCapture = () => false;
  Element.prototype.scrollIntoView = () => {};
});
afterEach(() => { cleanup(); vi.unstubAllGlobals(); post.mockClear(); });

const operacoes = {
  lista: [
    { chave: 'conserto_ida', nome: 'Mandar para conserto', origem: false, filial: false },
    { chave: 'complemento_preco', nome: 'Complementar preço', origem: true, filial: false },
  ],
  filiais: [],
};
const json = (corpo: unknown, status = 200) => new Response(JSON.stringify(corpo), { status, headers: { 'Content-Type': 'application/json' } });
const escolher = async (nome: string) => {
  fireEvent.keyDown(screen.getByRole('combobox', { name: 'O que você vai fazer' }), { key: 'Enter' });
  fireEvent.click(await screen.findByRole('option', { name: nome }));
};

describe('UC-FNFE-120 · nota sem venda', () => {
  it('UC-FNFE-120 busca, confere e só depois emite, com o mesmo pedido', async () => {
    const corpos: Record<string, unknown>[] = [];
    vi.stubGlobal('fetch', vi.fn(async (url: string, init?: RequestInit) => {
      if (url.includes('tipo=contato')) return json([{ id: 5, nome: 'Oficina Fictícia', detalhe: 'SC' }]);
      if (url.includes('tipo=produto')) return json([{ id: 8, nome: 'Impressora', detalhe: 'IMP', valor: 1200.5 }]);
      corpos.push(JSON.parse(String(init?.body)));
      return json({ natureza: 'REMESSA', tipo: 'Saída', para: 'Oficina Fictícia', cfops: ['5915'], total: 1200.5, icms: 0, cobra: false });
    }));
    render(<NotaDeOperacaoModal operacoes={operacoes} onClose={() => {}} />);
    await escolher('Mandar para conserto');
    fireEvent.change(screen.getByLabelText('Para quem vai'), { target: { value: 'ofi' } });
    fireEvent.keyDown(screen.getByLabelText('Para quem vai'), { key: 'Enter' });
    fireEvent.click(await screen.findByRole('button', { name: /Oficina Fictícia/ }));
    fireEvent.change(screen.getByLabelText('Adicionar produto'), { target: { value: 'imp' } });
    fireEvent.keyDown(screen.getByLabelText('Adicionar produto'), { key: 'Enter' });
    fireEvent.click(await screen.findByRole('button', { name: /Impressora/ }));
    fireEvent.change(screen.getByLabelText('Valor unitário'), { target: { value: '1.200,50' } });

    expect(screen.queryByRole('button', { name: 'Emitir nota' })).toBeNull();
    fireEvent.click(screen.getByRole('button', { name: 'Conferir' }));
    await screen.findByRole('status');
    expect(corpos[0]).toMatchObject({ operacao: 'conserto_ida', contact_id: 5, itens: [{ product_id: 8, quantidade: 1, valor: 1200.5 }] });
    expect(post).not.toHaveBeenCalled();

    fireEvent.click(screen.getByRole('button', { name: 'Emitir nota' }));
    expect(post).toHaveBeenCalledTimes(1);
    expect(post.mock.calls[0]![0]).toBe('/fiscal/acoes/operacoes');
    expect(post.mock.calls[0]![1]).toMatchObject({ pedido: corpos[0]!.pedido });
  });

  it('UC-FNFE-120 busca vazia lista os primeiros, e o produto errado sai da nota', async () => {
    const url = vi.fn(async (_: string) => json([{ id: 8, nome: 'Placa com um nome bem comprido', detalhe: 'PL', valor: 10 }]));
    vi.stubGlobal('fetch', url);
    render(<NotaDeOperacaoModal operacoes={operacoes} onClose={() => {}} />);
    await escolher('Mandar para conserto');
    fireEvent.click(screen.getAllByRole('button', { name: 'Buscar' })[1]!);
    const achado = await screen.findByRole('button', { name: /Placa com um nome/ });
    expect(url.mock.calls[0]![0]).toContain('tipo=produto&q=');
    expect(achado.className).toContain('whitespace-normal');
    fireEvent.click(achado);
    fireEvent.click(await screen.findByRole('button', { name: 'Tirar Placa com um nome bem comprido' }));
    expect(screen.queryByLabelText('Quantidade')).toBeNull();
  });

  it('UC-FNFE-120 mudar qualquer campo pede nova conferência', async () => {
    vi.stubGlobal('fetch', vi.fn(async (url: string) => (url.includes('tipo=nota')
      ? json([{ id: 3, nome: 'NF-e 10, série 1', detalhe: '', itens: [{ n_item: 1, nome: 'Lona', quantidade: 2, valor: 50, icms: 17 }] }])
      : json({ natureza: 'COMPLEMENTO', tipo: 'Saída', para: 'Cliente', cfops: ['5102'], total: 10, icms: 1.7, cobra: true }))));
    render(<NotaDeOperacaoModal operacoes={operacoes} onClose={() => {}} />);
    await escolher('Complementar preço');
    fireEvent.change(screen.getByLabelText('Número da nota de origem'), { target: { value: '10' } });
    fireEvent.keyDown(screen.getByLabelText('Número da nota de origem'), { key: 'Enter' });
    fireEvent.click(await screen.findByRole('button', { name: /NF-e 10/ }));
    fireEvent.change(screen.getByLabelText('Valor que faltou'), { target: { value: '10' } });
    fireEvent.click(screen.getByRole('button', { name: 'Conferir' }));
    await screen.findByRole('button', { name: 'Emitir nota' });
    fireEvent.change(screen.getByLabelText('Valor que faltou'), { target: { value: '12' } });
    await waitFor(() => expect(screen.queryByRole('button', { name: 'Emitir nota' })).toBeNull());
  });
});

// Cotação entre fornecedores (US-COM-036) e conferência da mercadoria (US-COM-034). O servidor é
// tests/Feature/Estoque/CotacaoEConferenciaTest.php. Cobre UC-COTA-01 e UC-CONF-01/02.
// @covers-us US-COM-036

import { afterEach, beforeEach, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';

const { post } = vi.hoisted(() => ({ post: vi.fn() }));
vi.mock('@inertiajs/react', () => ({ router: { visit: vi.fn(), post }, usePage: () => ({ props: {}, url: '/compras/cotacoes' }) }));

import Conferencia from '@/Pages/Compras/Conferencia';
import Cotacoes, { type CotacaoAberta } from '@/Pages/Compras/Cotacoes';

const cotacao: CotacaoAberta = {
  id: 4, ref: 'COT-1', status: 'aberta', data: '2026-12-24', local: 'Matriz', pedidos: [],
  fornecedores: [{ id: 1, nome: 'Alfa', frete: 30 }, { id: 2, nome: 'Beta', frete: 0 }],
  itens: [
    { id: 11, produto: 'Lona', unidade: 'm', quantidade: 10, melhor: 1, vencedor: null, ja_pago: [], respostas: [{ fornecedor_id: 1, preco: 9.5, prazo: 5 }, { fornecedor_id: 2, preco: 10, prazo: 2 }] },
    { id: 12, produto: 'Tinta', unidade: 'L', quantidade: 2, melhor: 2, vencedor: null, ja_pago: [], respostas: [{ fornecedor_id: 1, preco: 20, prazo: 5 }, { fornecedor_id: 2, preco: 18, prazo: 2 }] },
  ],
};
const enviados: { url: string; corpo: unknown }[] = [];
beforeEach(() => {
  enviados.length = 0;
  post.mockClear();
  vi.stubGlobal('fetch', vi.fn(async (url: string, init?: RequestInit) => {
    enviados.push({ url, corpo: JSON.parse(String(init?.body)) });
    return { ok: true, status: 200, json: async () => ({ cotacao: { ...cotacao, status: 'fechada', pedidos: [{ id: 90, ref: 'PC90' }] } }) };
  }));
});
afterEach(() => { cleanup(); vi.unstubAllGlobals(); });

it('UC-COTA-01 · soma o frete, avisa quando comprar tudo de um só sai mais barato, e manda a troca do vencedor', async () => {
  render(<Cotacoes cotacoes={[]} cotacao={cotacao} filiais={[]} requisicoes={[]} pode_cotar />);
  // Dividido: Alfa 95 + 30 de frete, Beta 36 = 161. Tudo com Beta: 100 + 36 = 136.
  expect(screen.getByText(/Total com frete/).textContent!.replace(/\s/g, ' ')).toMatch(/R\$ 161,00.*Tudo com Beta sai por R\$ 136,00/);
  fireEvent.click(screen.getByLabelText('Lona com Beta'));
  fireEvent.click(screen.getByRole('button', { name: 'Gerar pedido' }));
  expect(enviados).toHaveLength(0);
  fireEvent.click(screen.getByRole('button', { name: 'Sim' }));
  await waitFor(() => expect(enviados[0]).toEqual({ url: '/compras/cotacoes/4/fechar', corpo: { escolhas: { 11: 2 } } }));
  expect((await screen.findByRole('link', { name: 'PC90' })).getAttribute('href')).toBe('/purchase-order/90/edit');
});

it('UC-SUPRI-09 · o link de resposta só aparece com a regra ligada, e o endereço fica à vista para copiar', async () => {
  const { unmount } = render(<Cotacoes cotacoes={[]} cotacao={cotacao} filiais={[]} requisicoes={[]} pode_cotar />);
  expect(screen.queryByText('Copiar link')).toBeNull();
  unmount();
  vi.stubGlobal('fetch', vi.fn(async (url: string, init?: RequestInit) => {
    enviados.push({ url, corpo: JSON.parse(String(init?.body)) });
    return { ok: true, status: 200, json: async () => ({ link: 'https://exemplo.test/cotacao/abc' }) };
  }));
  Object.defineProperty(navigator, 'clipboard', { configurable: true, value: { writeText: vi.fn().mockRejectedValue(new Error('sem permissão')) } });
  render(<Cotacoes cotacoes={[]} cotacao={cotacao} filiais={[]} requisicoes={[]} pode_cotar pelo_link />);
  fireEvent.click(screen.getByRole('button', { name: 'Copiar o link de resposta de Beta' }));
  expect(((await screen.findByLabelText(/só Beta deve receber/)) as HTMLInputElement).value).toBe('https://exemplo.test/cotacao/abc');
  expect(enviados[0]).toEqual({ url: '/compras/cotacoes/4/link', corpo: { fornecedor_id: 2 } });
});

const compra = { id: 7, ref: 'C7', fornecedor: 'Alfa', recebida: true };
const linha = { id: 70, produto: 'Lona', sku: 'L', unidade: 'm', lote: null, quantidade: 10, conferida: null };

it('UC-CONF-01 · pede o defeito, confirma antes de gravar e manda só o que falta conferir', () => {
  render(<Conferencia compra={compra} cega={false} linhas={[linha, { ...linha, id: 71, conferida: { resultado: 'aprovado', boa: 3, fora: 0, motivo: null } }]} />);
  fireEvent.focus(screen.getByLabelText('Com defeito'));
  fireEvent.change(screen.getByLabelText('Com defeito'), { target: { value: '2' } });
  fireEvent.change(screen.getByLabelText('Qual defeito'), { target: { value: 'rasgada' } });
  fireEvent.click(screen.getByRole('button', { name: 'Terminar conferência' }));
  expect(post).not.toHaveBeenCalled();
  fireEvent.click(screen.getByRole('button', { name: 'Gravar' }));
  expect(post.mock.calls[0]![0]).toBe('/compras/7/conferencia');
  expect(post.mock.calls[0]![1]).toEqual({ linhas: [{ id: 70, boa: 10, defeito: 2, motivo: 'rasgada' }] });
});

it('UC-CONF-02 · cega: não mostra a quantidade e avisa do produto que ficou sem digitar', () => {
  render(<Conferencia compra={compra} cega linhas={[{ ...linha, quantidade: null }]} />);
  expect(screen.queryByText(/na compra/)).toBeNull();
  fireEvent.click(screen.getByRole('button', { name: 'Terminar conferência' }));
  expect(screen.getByText(/1 produto ficou sem quantidade e conta como não recebido/)).toBeTruthy();
});

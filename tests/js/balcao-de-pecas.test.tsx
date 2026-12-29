// @covers-us US-AP-016
// @covers-us US-AP-018
// @covers-us US-AP-019
// Balcão de peças na venda (UC-SUPRI-100 a 107). Servidor: tests/Feature/Estoque/BalcaoDePecasTest.php.
import { afterEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import BalcaoDePecas from '@/Pages/Sells/_components/BalcaoDePecas';
import CascoNaVenda from '@/Pages/Sells/_components/CascoNaVenda';
import { camposDoCasco, contaDoCasco, type CascoNaTela } from '@/Pages/Sells/_components/casco';
import { emFalta } from '@/Pages/Sells/_components/pecasDoBalcao';

const LIGADO = { similares: true, carro: true, perdida: true, casco: true };
const B = { variation_id: 20, product_id: 2, nome: 'Pastilha B', sku: 'PB', preco: 90, saldo: 6 };
const linha = (v: number, quantity: number, qtd: number) => ({ variation_id: v, name: `Peça ${v}`, quantity, saldo_visto: { loja: 1, qtd } });
const responde = (rotas: Record<string, unknown>) => vi.fn((url: string, _o?: RequestInit) => {
  const achou = Object.entries(rotas).find(([k]) => url.includes(k));
  return Promise.resolve({ ok: !!achou, status: achou ? 200 : 404, json: () => Promise.resolve(achou?.[1] ?? {}) });
});
const abrir = (linhas: ReturnType<typeof linha>[], onAdicionar = vi.fn(), ligado = LIGADO) => {
  render(<QueryClientProvider client={new QueryClient()}><BalcaoDePecas ligado={ligado} loja={1} tabela={null} cliente={7} linhas={linhas} onAdicionar={onAdicionar} /></QueryClientProvider>);
  return onAdicionar;
};
afterEach(() => { cleanup(); vi.unstubAllGlobals(); });

describe('Balcão de peças', () => {
  it('UC-SUPRI-100 · oferece a similar quando falta, e só entra na venda com o clique', async () => {
    const achada = { product_id: 2, variation_id: 20, name: 'Pastilha B', selling_price: 88 };
    vi.stubGlobal('fetch', responde({ 'balcao-de-pecas/similares': { similares: { 10: [B] } }, '/products/list': [achada] }));
    const por = abrir([linha(10, 2, 0)]);
    const botao = await screen.findByRole('button', { name: 'Colocar Pastilha B na venda' });
    expect(por).not.toHaveBeenCalled();
    fireEvent.click(botao);
    await waitFor(() => expect(por).toHaveBeenCalledWith(achada)); // com o preço da busca, não o da lista
  });

  it('UC-SUPRI-100 · com saldo não consulta nem oferece; a mesma peça em duas linhas soma', () => {
    const fetch = responde({});
    vi.stubGlobal('fetch', fetch);
    abrir([linha(10, 2, 6)]);
    expect(fetch).not.toHaveBeenCalled();
    expect(emFalta([linha(10, 4, 6), linha(10, 3, 6)], 1)).toEqual([{ peca: 10, nome: 'Peça 10', pedida: 7, falta: 1 }]);
    expect(emFalta([linha(10, 9, 6)], 2)).toEqual([]); // o saldo visto era de outra loja
  });

  it('UC-SUPRI-101 · carro sem peça cadastrada mostra o aviso', async () => {
    vi.stubGlobal('fetch', responde({ 'marca=': { pecas: [], aviso: 'Este carro ainda não tem peça cadastrada.' }, 'pelo-carro': { carros: [{ marca: 'Marca A', modelo: 'X', motor: '1.0' }] } }));
    abrir([]);
    fireEvent.click(screen.getByRole('button', { name: 'Achar pelo carro' }));
    fireEvent.change(await screen.findByLabelText('Marca'), { target: { value: 'Marca B' } });
    fireEvent.click(screen.getByRole('button', { name: 'Procurar' }));
    expect(await screen.findByText('Este carro ainda não tem peça cadastrada.')).toBeTruthy();
  });

  it('UC-SUPRI-106 · anota o que faltou, com o cliente e a quantidade', async () => {
    const fetch = responde({ 'venda-perdida': { novo: true, mensagem: 'Pedido anotado.' } });
    vi.stubGlobal('fetch', fetch);
    abrir([], vi.fn(), { ...LIGADO, similares: false });
    fireEvent.click(screen.getByRole('button', { name: 'Não tem a peça' }));
    const anotar = await screen.findByRole('button', { name: 'Anotar que faltou' }) as HTMLButtonElement;
    expect(anotar.disabled).toBe(true);
    fireEvent.change(screen.getByLabelText(/Ou escreva/), { target: { value: 'Bomba rara' } });
    fireEvent.click(anotar);
    await waitFor(() => expect(fetch).toHaveBeenCalled());
    expect(JSON.parse(fetch.mock.calls[0]![1]!.body as string)).toEqual({ loja: 1, peca: null, descricao: 'Bomba rara', quantidade: 1, cliente: 7 });
  });

  it('UC-SUPRI-103 · 400 da venda + 100 de casco = 500, e quem trouxe a velha não paga', () => {
    const linhas = [{ variation_id: 10, name: 'Alternador', quantity: 1 }, { variation_id: 11, name: 'Filtro', quantity: 3 }];
    const itens = contaDoCasco(linhas, { 10: 100 }, {});
    expect(itens).toEqual([{ peca: 10, nome: 'Alternador', vendidas: 1, trouxe: 0, cobrar: 1, unitario: 100, total: 100 }]);
    expect(contaDoCasco(linhas, { 10: 100 }, { 10: 5 })[0]).toMatchObject({ trouxe: 1, cobrar: 0, total: 0 });
    const casco: CascoNaTela = { itens, total: 100, metodo: 'cash', trouxe: {}, mudarMetodo: vi.fn(), mudarTrouxe: vi.fn() };
    render(<CascoNaVenda casco={casco} formas={{ cash: 'Dinheiro', advance: 'Adiantamento' }} totalDaVenda={400} finalizada />);
    expect(screen.getByRole('status').textContent).toMatch(/500,00/);
    expect(camposDoCasco(true, casco)).toEqual({ casco: { metodo: 'cash', total: 100, trouxe: {} } });
    expect(camposDoCasco(false, casco)).toEqual({}); // desligado, a venda vai como sempre foi
  });
});

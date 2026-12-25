// Orçamento por coleção e previsão de compra. A conta é do servidor: tests/Feature/Domain/Loja/OrcamentoEPrevisaoTest.php.
import { afterEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';
import type { ReactNode } from 'react';

const reload = vi.fn();
vi.mock('@inertiajs/react', () => ({ Head: () => null, router: { reload: (...a: unknown[]) => reload(...a), get: vi.fn() }, usePage: () => ({ props: {} }), Link: 'a' }));
vi.mock('@/Layouts/AppShellV2', () => ({ default: 'div' }));
vi.mock('@/Components/shared/DeferredComErro', () => ({ default: ({ children }: { children: ReactNode }) => <>{children}</> }));

import Orcamento from '@/Pages/Loja/Orcamento/Index';
import PrevisaoDeCompra, { type LinhaPrevista } from '@/Pages/Loja/Previsao/Index';

const ok = (corpo: unknown) => vi.fn((_u: string, _o?: RequestInit) => Promise.resolve({ ok: true, status: 200, json: () => Promise.resolve(corpo) }));
afterEach(() => { cleanup(); vi.unstubAllGlobals(); reload.mockReset(); });

describe('Orçamento de compra', () => {
  it('UC-ORCL-01 · diz quanto ainda pode, ou quanto passou, e grava a verba da linha', async () => {
    const fetch = ok({ ok: true });
    vi.stubGlobal('fetch', fetch);
    render(<Orcamento comColecao colecoes={[]} linhas={[
      { colecao: 'Verão 27', verba: 1000, recebido: 400, comprometido: 380, pode: 220, usado_pct: 78 },
      { colecao: 'Inverno 27', verba: 100, recebido: 150, comprometido: 0, pode: -50, usado_pct: 150 },
    ]} />);
    expect(screen.getByText(/Ainda pode R\$\s220,00/)).toBeTruthy();
    expect(screen.getByText(/Passou R\$\s50,00 da verba/)).toBeTruthy();
    expect((screen.getByRole('progressbar', { name: 'Verba usada em Inverno 27' }).firstChild as HTMLElement).style.width).toBe('100%');
    const campo = screen.getByLabelText('Verba de Verão 27, em reais');
    fireEvent.change(campo, { target: { value: '1.500,00' } });
    fireEvent.blur(campo);
    fireEvent.click(screen.getAllByRole('button', { name: 'Salvar verba' })[0]!);
    await waitFor(() => expect(reload).toHaveBeenCalled());
    expect(JSON.parse(fetch.mock.calls[0]![1]!.body as string)).toEqual({ colecao: 'Verão 27', valor: 1500 });
  });
});

describe('Previsão de compra', () => {
  const linha = (m: Partial<LinhaPrevista>): LinhaPrevista => ({ variation_id: 1, product_id: 9, produto: 'Vestido', grade: 'P', sku: 'V', vendeu: 18, sem_peca: 0, epoca: 1, previsao: 9, saldo: 9, vem: 0, quantidade: 0, ...m });
  const PROPS = { filtros: { loja: null, categoria: null, dias: 45 }, lojas: { 1: 'Centro' }, categorias: {}, podeRequisitar: true };

  it('UC-PREVL-01 · a requisição leva só o que tem a comprar, e a tela avisa quando a lista foi cortada', async () => {
    const fetch = ok({ ref_no: 'RQ-9' });
    vi.stubGlobal('fetch', fetch);
    render(<PrevisaoDeCompra {...PROPS} dados={{ epocas: [{ categoria: 'Vestidos', fator: 1, com_historico: false }], lojas: [{ loja: { id: 1, nome: 'Centro' }, pecas: 25, total: 400, linhas: [linha({}), linha({ variation_id: 2, grade: 'M', quantidade: 25 })] }] }} />);
    expect(screen.getByText(/Mostrando 2 de 400 tamanhos/)).toBeTruthy();
    expect(screen.getByText(/sem histórico do ano passado/)).toBeTruthy();
    fireEvent.click(screen.getByRole('button', { name: 'Gerar requisição para Centro' }));
    expect(await screen.findByText(/Requisição RQ-9 gerada/)).toBeTruthy();
    expect(JSON.parse(fetch.mock.calls[0]![1]!.body as string).purchases).toMatchObject([{ variation_id: 2 }]);
  });

  it('UC-PREVL-02 · peça nova: usa a parecida, os dias do filtro e o ajuste', async () => {
    const fetch = vi.fn((url: string) => Promise.resolve({ ok: true, json: () => Promise.resolve(url.includes('/pecas') ? [{ product_id: 4, variation_id: 7, peca: 'Vestido antigo', nome: 'x' }] : { chegou: '2026-06-01', dias: 45, lojas: [{ loja: 'Centro', pecas: 9, tamanhos: [{ tamanho: 'M', vendeu: 6, comprar: 9, parte: 100 }] }] }) }));
    vi.stubGlobal('fetch', fetch);
    render(<PrevisaoDeCompra {...PROPS} dados={{ epocas: [], lojas: [] }} />);
    fireEvent.click(screen.getByText('Peça nova'));
    fireEvent.change(screen.getByLabelText('Peça parecida'), { target: { value: 'ves' } });
    fireEvent.click(await screen.findByRole('button', { name: 'Vestido antigo' }));
    fireEvent.click(screen.getByRole('button', { name: 'Calcular a grade' }));
    expect(await screen.findByText('Centro: 9 peças')).toBeTruthy();
    expect(fetch.mock.calls.at(-1)![0]).toBe('/loja/previsao/parecida?product_id=4&dias=45&ajuste=100');
  });
});

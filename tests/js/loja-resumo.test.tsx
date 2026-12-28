// Resumo da loja e Mais vendidas. A conta é do servidor: tests/Feature/Domain/Loja/ResumoEMaisVendidasTest.php.
import { afterEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';
import type { ReactNode } from 'react';

const reload = vi.fn();
const get = vi.fn();
vi.mock('@inertiajs/react', () => ({ Head: () => null, router: { reload: (...a: unknown[]) => reload(...a), get: (...a: unknown[]) => get(...a) }, usePage: () => ({ props: {} }), Link: 'a' }));
vi.mock('@/Layouts/AppShellV2', () => ({ default: 'div' }));
vi.mock('@/Components/shared/DeferredComErro', () => ({ default: ({ children }: { children: ReactNode }) => <>{children}</> }));

import MaisVendidas, { type MaisVendidasProps } from '@/Pages/Loja/MaisVendidas/Index';
import ResumoDaLoja, { type LinhaAcabando, type ResumoProps } from '@/Pages/Loja/Resumo/Index';

const linha = (m: Partial<LinhaAcabando>): LinhaAcabando => ({ variation_id: 1, product_id: 9, produto: 'Vestido Sol', grade: 'P', sku: 'V-P', situacao: 'acabou', saldo: 0, vendeu: 6, dura: 0, a_caminho: 0, quantidade: 6, ...m });
const RESUMO: ResumoProps = {
  filtros: { dia: '2026-12-23', loja: null }, lojas: { 1: 'Centro', 2: 'Praia' }, comTamanhos: true, podeRequisitar: true,
  resumo: { dia: '2026-12-23', vendas: 2, vendido: 350, devolvido: 50, ticket: 200, antes: 500, variacao: -30, mais_vendidas: [{ nome: 'Blusa M', pecas: 3 }], pendencias: [], frase: 'Em 23/12…' },
  tamanhos: { acabou: 1, acabando: 1, lojas: [{ loja: { id: 1, nome: 'Centro' }, pecas: 6, linhas: [linha({}), linha({ variation_id: 2, grade: 'M', situacao: 'acabando', dura: 2, quantidade: 0 })] }] },
};
const peca = { variation_id: 1, peca: 'Vestido', tamanho: 'M', cor: 'Azul', sku: 'V', pecas: 0, valor: 0, saldo: 5, desde: '2026-06-01', custo: 100 };
const VENDAS: MaisVendidasProps = {
  filtros: { de: '2026-12-01', ate: '2026-12-24', loja: null, categoria: null }, lojas: { 1: 'Centro' }, categorias: {},
  dados: { vendas: { vendidas: [], encalhadas: [peca], tamanhos: [], cores: [], totais: { pecas: 0, valor: 0, parado: 100, parado_pecas: 5 } }, veste: null },
};
afterEach(() => { cleanup(); vi.unstubAllGlobals(); reload.mockReset(); get.mockReset(); });

describe('Resumo da loja', () => {
  it('UC-RESL-01 · pede a reposição só do que tem o que pedir, na loja da linha', async () => {
    const fetch = vi.fn().mockResolvedValue({ ok: true, status: 200, json: () => Promise.resolve({ ref_no: 'RQ-1' }) });
    vi.stubGlobal('fetch', fetch);
    render(<ResumoDaLoja {...RESUMO} />);
    expect(screen.getByText('Dura 2 dias')).toBeTruthy();
    fireEvent.click(screen.getByRole('button', { name: 'Pedir reposição para Centro' }));
    await waitFor(() => expect(screen.getByRole('status').textContent).toContain('RQ-1'));
    expect(fetch.mock.calls[0]![0]).toBe('/purchase-requisition');
    expect(JSON.parse(fetch.mock.calls[0]![1].body)).toMatchObject({ location_id: 1, purchases: [{ product_id: 9, variation_id: 1 }] });
    expect(JSON.parse(fetch.mock.calls[0]![1].body).purchases).toHaveLength(1);
  });

  it('UC-RESL-02 · quem não cria requisição vê a falta sem o botão, e o dia troca a consulta', () => {
    render(<ResumoDaLoja {...RESUMO} podeRequisitar={false} />);
    expect(screen.queryByRole('button', { name: /Pedir reposição/ })).toBeNull();
    fireEvent.change(screen.getByLabelText('Dia'), { target: { value: '2026-12-22' } });
    expect(get).toHaveBeenCalledWith('/loja/resumo', { dia: '2026-12-22' }, { preserveScroll: true });
  });
});

describe('Mais vendidas e encalhadas', () => {
  it('UC-MAISV-01 · mostra o encalhe com a data de chegada, e sem o custo quando o servidor não manda', () => {
    const { unmount } = render(<MaisVendidas {...VENDAS} />);
    fireEvent.click(screen.getByText('Encalhadas'));
    expect(screen.getByText('01/06/2026')).toBeTruthy();
    expect(screen.getByText('Parado (custo)')).toBeTruthy();
    unmount();
    const v = VENDAS.dados!.vendas!;
    render(<MaisVendidas {...VENDAS} dados={{ vendas: { ...v, totais: { ...v.totais, parado: null } }, veste: [] }} />);
    fireEvent.click(screen.getByText('Encalhadas'));
    expect(screen.queryByText('Parado (custo)')).toBeNull();
    fireEvent.click(screen.getByText('Veste diferente'));
    expect(screen.getByText('Nenhuma peça aponta')).toBeTruthy();
  });

  it('UC-VLOJ-807 · o que não tem linha própria aparece em "Outras", sem saldo; sem nada fora, a linha não existe', () => {
    const v = VENDAS.dados!.vendas!;
    const vendidas = [{ ...peca, pecas: 29, valor: 2048.33 }];
    render(<MaisVendidas {...VENDAS} dados={{ vendas: { ...v, vendidas, outras: { pecas: 1, valor: 316.5 }, totais: { ...v.totais, pecas: 30, valor: 2364.83 } }, veste: null }} />);
    const outras = screen.getByText(/^Outras: serviço/).closest('tr')!;
    expect((outras.textContent ?? '').replace(/\s/g, ' ')).toContain('1R$ 316,50—');
    cleanup();
    render(<MaisVendidas {...VENDAS} dados={{ vendas: { ...v, vendidas, outras: null }, veste: null }} />);
    expect(screen.queryByText(/^Outras: serviço/)).toBeNull();
  });
});

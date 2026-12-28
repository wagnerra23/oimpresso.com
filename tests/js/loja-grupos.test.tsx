// Grupos de lojas e comparação. Conta e gravação são do servidor: tests/Feature/Domain/Loja/GruposEComparacaoTest.php.
import { afterEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';
import type { ReactNode } from 'react';

const reload = vi.fn();
vi.mock('@inertiajs/react', () => ({ Head: () => null, router: { reload: (...a: unknown[]) => reload(...a), get: vi.fn() }, usePage: () => ({ props: {} }), Link: 'a' }));
vi.mock('@/Layouts/AppShellV2', () => ({ default: 'div' }));
vi.mock('@/Components/shared/DeferredComErro', () => ({ default: ({ children }: { children: ReactNode }) => <>{children}</> }));

import Comparar, { type LojaComparada } from '@/Pages/Loja/Comparar/Index';
import Grupos from '@/Pages/Loja/Grupos/Index';

const rede = (respostas: Record<string, unknown>) => vi.fn((url: string, o?: RequestInit) => Promise.resolve({ ok: true, status: 200, json: () => Promise.resolve(respostas[`${o?.method ?? 'GET'} ${url.split('?')[0]}`]) }));
afterEach(() => { cleanup(); vi.unstubAllGlobals(); reload.mockReset(); });

describe('Grupos de lojas', () => {
  const PROPS = { lojas: { 1: 'Centro', 2: 'Praia' }, grupos: [{ id: 7, nome: 'Verão', lojas: [1] }], categorias: {}, colecoes: [] };

  it('UC-GRUPL-01 · grava só o que mudou no sortimento, e desfazer a marca não conta como mudança', async () => {
    const pecas = [{ id: 1, nome: 'Biquíni', sku: 'B', em: 'nenhuma', saldo: 0 }, { id: 2, nome: 'Canga', sku: 'C', em: 'todas', saldo: 3 }, { id: 3, nome: 'Casaco', sku: 'K', em: 'algumas', saldo: 6 }];
    const fetch = rede({ 'GET /loja/grupos/7/sortimento': { pecas, cortou: false }, 'POST /loja/grupos/7/sortimento': { entraram: 1, sairam: 1, ficaram: ['Casaco'] } });
    vi.stubGlobal('fetch', fetch);
    render(<Grupos {...PROPS} />);
    fireEvent.click(screen.getByRole('button', { name: 'Escolher peças' }));
    fireEvent.click(await screen.findByRole('checkbox', { name: 'Biquíni no grupo' }));
    fireEvent.click(screen.getByRole('checkbox', { name: 'Canga no grupo' }));
    fireEvent.click(screen.getByRole('checkbox', { name: 'Canga no grupo' })); // voltou ao que era
    fireEvent.click(screen.getByRole('checkbox', { name: 'Casaco no grupo' }));
    fireEvent.click(screen.getByRole('checkbox', { name: 'Casaco no grupo' })); // "em algumas" desmarcada = tirar de todas
    fireEvent.click(screen.getByRole('button', { name: 'Gravar sortimento (2)' }));
    expect(await screen.findByText(/Ainda têm saldo e ficaram na loja: Casaco/)).toBeTruthy();
    const post = fetch.mock.calls.find((c) => c[1]?.method === 'POST')!;
    expect(JSON.parse(post[1]!.body as string)).toEqual({ entram: [1], saem: [3] });
  });

  it('UC-GRUPL-02 · a sugestão só abre o formulário preenchido e avisa de que grupo a loja sai', async () => {
    vi.stubGlobal('fetch', rede({ 'GET /loja/grupos/sugestao': { grupos: [{ lojas: [1, 2], porque: 'Vendem mais: Biquínis.' }], pouca_venda: [] }, 'POST /loja/grupos': { id: 8 } }));
    render(<Grupos {...PROPS} />);
    fireEvent.click(screen.getByRole('button', { name: 'Sugerir grupos' }));
    fireEvent.click(await screen.findByRole('button', { name: 'Criar grupo com Centro, Praia' }));
    expect(screen.getByText('Centro (sai de Verão)')).toBeTruthy();
    expect((screen.getByRole('button', { name: 'Gravar grupo' }) as HTMLButtonElement).disabled).toBe(true);
    fireEvent.change(screen.getByLabelText('Nome'), { target: { value: 'Litoral' } });
    fireEvent.click(screen.getByRole('button', { name: 'Gravar grupo' }));
    await waitFor(() => expect(reload).toHaveBeenCalled());
  });
});

describe('Comparar lojas', () => {
  it('UC-COMPL-01 · separa a loja nova, com o porquê, e só mostra margem e meta quando existem', () => {
    const n = { vendas: 2, vendido: 600, ticket: 300, pecas_por_venda: 2, margem_pct: null };
    const loja = (m: Partial<LojaComparada>): LojaComparada => ({ id: 1, nome: 'Centro', agora: n, antes: { ...n, vendido: 500 }, cresceu: 20, fora: null, meta: null, meta_pct: null, ...m });
    render(<Comparar filtros={{ de: '2026-12-01', ate: '2026-12-24' }} verMargem={false} dados={{ antes: { de: '2025-12-01', ate: '2025-12-24' }, total: { agora: 600, antes: 500, lojas: 1, cresceu: 20 }, lojas: [loja({}), loja({ id: 2, nome: 'Nova', cresceu: null, fora: 'Ainda não vendia no começo do período do ano passado.' })] }} />);
    expect(screen.getByText('Fora da comparação')).toBeTruthy();
    expect(screen.getByText(/Ainda não vendia/)).toBeTruthy();
    expect(screen.getByText('1 loja que já vendia no ano passado')).toBeTruthy();
    expect(screen.queryByText('Margem')).toBeNull();
    expect(screen.queryByText('Meta')).toBeNull();
  });

  it('UC-COMPL-01 · rede sem ano passado vê as lojas lado a lado, sem um total zerado em cima', () => {
    const n = { vendas: 2, vendido: 600, ticket: 300, pecas_por_venda: 2, margem_pct: null };
    const nova = (id: number, nome: string): LojaComparada => ({ id, nome, agora: n, antes: { ...n, vendas: 0, vendido: 0 }, cresceu: null, fora: 'Ainda não vendia no começo do período do ano passado.', meta: null, meta_pct: null });
    render(<Comparar filtros={{ de: '2026-12-01', ate: '2026-12-24' }} verMargem={false} dados={{ antes: { de: '2025-12-01', ate: '2025-12-24' }, total: { agora: 0, antes: 0, lojas: 0, cresceu: null }, lojas: [nova(1, 'Centro'), nova(2, 'Praia')] }} />);
    expect(screen.getByText('As lojas lado a lado, só neste período')).toBeTruthy();
    expect(screen.queryByText('No ano passado')).toBeNull();
    expect([screen.getAllByText('300,00', { exact: false }).length, screen.getAllByText('600,00', { exact: false }).length]).toEqual([2, 2]);
  });
});

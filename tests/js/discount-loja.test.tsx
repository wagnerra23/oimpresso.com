// Tela Leve e pague e cupons (/descontos/loja). Regras do servidor: tests/Feature/Domain/Loja/LevePagueTest.php e CupomNaVendaTest.php.
import { afterEach, describe, expect, it, vi } from 'vitest';
import { cleanup, fireEvent, render, screen, waitFor } from '@testing-library/react';

const reload = vi.fn();
vi.mock('@inertiajs/react', () => ({ Head: () => null, router: { reload: (...a: unknown[]) => reload(...a) }, usePage: () => ({ props: {} }), Link: 'a' }));
vi.mock('@/Layouts/AppShellV2', () => ({ default: 'div' }));

import DescontosDaLoja, { type Campanha, type Cupom } from '@/Pages/Discount/Loja';

const CAMPANHA: Campanha = { id: 7, nome: 'Blusas', leva: 3, paga: 2, loja_id: null, loja: null, inicio: '2026-12-01 08:00', fim: '2026-12-31 22:00', ativa: true, tipo: 'categoria', alvos: [{ id: 4, nome: 'Blusas' }], vendas: 1, desconto: 60 };
const CUPOM: Cupom = { id: 9, codigo: 'BEMVINDA10', tipo: 'percentual', valor: 10, valor_minimo: null, valido_de: null, valido_ate: null, limite_usos: 50, usos: 3, acumula_promocao: false, ativo: true, desconto: 48 };
const OPCOES = { lojas: { 1: 'Centro' }, categorias: { 4: 'Blusas', 5: 'Saias' }, marcas: {} };
const resposta = (status: number, corpo: unknown) => vi.fn().mockResolvedValue({ ok: status < 300, status, json: () => Promise.resolve(corpo) });

afterEach(() => { cleanup(); vi.unstubAllGlobals(); reload.mockReset(); });

describe('Discount/Loja', () => {
  it('UC-DLOJ-01 · mostra o resultado de cada campanha e cupom, e só as partes das chaves ligadas', () => {
    const { rerender } = render(<DescontosDaLoja campanhas={[CAMPANHA]} cupons={[CUPOM]} opcoes={OPCOES} podeEditar />);
    expect(screen.getByText(/01\/12\/2026 a 31\/12\/2026 · todas as lojas · 1 venda, R\$\s60,00 de desconto/)).toBeTruthy();
    expect(screen.getByText(/usado 3 de 50 vezes, R\$\s48,00/)).toBeTruthy();
    // UC-VLOJ-724: o plural é do limite.
    rerender(<DescontosDaLoja campanhas={null} cupons={[{ ...CUPOM, usos: 1, limite_usos: 5 }]} opcoes={OPCOES} podeEditar />);
    expect(screen.getByText(/usado 1 de 5 vezes/)).toBeTruthy();
    rerender(<DescontosDaLoja campanhas={null} cupons={[]} opcoes={OPCOES} podeEditar />);
    expect(screen.queryByText('Nova campanha')).toBeNull();
    expect(screen.getByText('Nenhum cupom')).toBeTruthy();
  });

  it('UC-DLOJ-02 · cria a campanha com a categoria escolhida e mostra a recusa do servidor no campo', async () => {
    const fetch = resposta(422, { errors: { paga: ['O "pague" tem de ser menor que o "leve".'] } });
    vi.stubGlobal('fetch', fetch);
    render(<DescontosDaLoja campanhas={[]} cupons={null} opcoes={OPCOES} podeEditar />);
    fireEvent.click(screen.getByRole('button', { name: 'Nova campanha' }));
    fireEvent.change(screen.getByLabelText('Nome'), { target: { value: 'Saias' } });
    fireEvent.click(screen.getByRole('button', { name: 'Saias' }));
    expect(screen.getByRole('button', { name: 'Tirar Saias' })).toBeTruthy();
    fireEvent.click(screen.getByRole('button', { name: 'Salvar campanha' }));
    await waitFor(() => expect(screen.getByRole('alert').textContent).toContain('menor que o "leve"'));
    expect(fetch.mock.calls[0]![0]).toBe('/descontos/loja/campanhas');
    expect(JSON.parse(fetch.mock.calls[0]![1].body)).toMatchObject({ id: null, nome: 'Saias', leva: 3, paga: 2, location_id: null, tipo: 'categoria', alvos: [5] });
    expect(reload).not.toHaveBeenCalled();
  });

  it('UC-DLOJ-03 · edita e desliga o cupom; 0 no limite e no mínimo quer dizer sem limite', async () => {
    const fetch = resposta(200, { id: 9 });
    vi.stubGlobal('fetch', fetch);
    render(<DescontosDaLoja campanhas={null} cupons={[{ ...CUPOM, limite_usos: null }]} opcoes={OPCOES} podeEditar />);
    fireEvent.click(screen.getByRole('button', { name: 'Editar BEMVINDA10' }));
    fireEvent.click(screen.getByRole('button', { name: 'Salvar cupom' }));
    await waitFor(() => expect(reload).toHaveBeenCalledTimes(1));
    expect(JSON.parse(fetch.mock.calls[0]![1].body)).toMatchObject({ id: 9, codigo: 'BEMVINDA10', valor: 10, valor_minimo: null, limite_usos: null, valido_de: null });
    fireEvent.click(screen.getByRole('button', { name: 'Desligar BEMVINDA10' }));
    await waitFor(() => expect(fetch.mock.calls[1]![0]).toBe('/descontos/loja/cupom/9/alternar'));
    expect(JSON.parse(fetch.mock.calls[1]![1].body)).toEqual({ ligar: false });
  });

  it('UC-DLOJ-04 · quem só vê descontos encontra os botões parados e o motivo escrito', () => {
    render(<DescontosDaLoja campanhas={[CAMPANHA]} cupons={null} opcoes={OPCOES} podeEditar={false} />);
    expect((screen.getByRole('button', { name: 'Nova campanha' }) as HTMLButtonElement).disabled).toBe(true);
    expect((screen.getByRole('button', { name: 'Desligar Blusas' }) as HTMLButtonElement).disabled).toBe(true);
    expect(screen.getByText(/Seu papel só vê descontos/)).toBeTruthy();
  });
});

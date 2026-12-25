// Leve N pague M e cupom na tela da venda (Sells/Create.tsx › _components/descontosDaLoja.ts e DescontosDaLojaNaVenda.tsx).
// A conta é do servidor (tests/Feature/Domain/Loja/LevePagueTest.php e CupomNaVendaTest.php); aqui, o que a tela pede,
// mostra e manda junto da venda.
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { act, cleanup, fireEvent, render, renderHook, screen } from '@testing-library/react';
import { CampoDoCupom, LinhasDosDescontosDaLoja } from '@/Pages/Sells/_components/DescontosDaLojaNaVenda';
import { camposDosDescontosDaLoja, useDescontosDaLoja, type ContaDaLoja } from '@/Pages/Sells/_components/descontosDaLoja';

const CONTA: ContaDaLoja = {
  leve_pague: { desconto: 60, campanhas: [{ id: 1, nome: 'Blusas', leva: 3, paga: 2, pecas: 3, gratis: 1, desconto: 60 }] },
  cupom: { ok: true, codigo: 'BEMVINDA10', motivo: null, mensagem: null, desconto: 18, valor_cheio: 18 },
};
const linha = (preco: number) => ({ variation_id: preco, quantity: 1, unit_price: preco, discount: 0, discount_type: 'fixed' as const });
const VENDA = { products: [linha(100), linha(80), linha(60)], location_id: 1, price_group_id: null, contact_id: 5, discount_type: 'percentage', discount_amount: 0, cupom_codigo: '' };

beforeEach(() => vi.useFakeTimers());
afterEach(() => { cleanup(); vi.useRealTimers(); vi.unstubAllGlobals(); });

describe('Descontos da loja na venda', () => {
  it('UC-SDLJ-01 · com as chaves desligadas nada é pedido ao servidor e nada vai com a venda', () => {
    const fetch = vi.fn();
    vi.stubGlobal('fetch', fetch);
    const { result } = renderHook(() => useDescontosDaLoja(null, VENDA));
    act(() => vi.advanceTimersByTime(1000));
    expect(fetch).not.toHaveBeenCalled();
    expect(result.current).toMatchObject({ levePague: 0, cupom: 0, calculando: false, erro: false });
    expect(camposDosDescontosDaLoja(null, CONTA)).toEqual({});
  });

  it('UC-SDLJ-02 · pede a conta uma vez por mudança, segura o salvar enquanto espera e manda o que mostrou', async () => {
    const fetch = vi.fn().mockResolvedValue({ ok: true, json: () => Promise.resolve(CONTA) });
    vi.stubGlobal('fetch', fetch);
    const props = { levePague: true, cupom: true };
    const { result, rerender } = renderHook((v: typeof VENDA) => useDescontosDaLoja(props, v), { initialProps: VENDA });
    expect(result.current.calculando).toBe(true);
    rerender({ ...VENDA, cupom_codigo: 'BEMVINDA10' }); // mudou antes do tempo: só a última é pedida
    await act(async () => { await vi.advanceTimersByTimeAsync(250); });
    expect(fetch).toHaveBeenCalledTimes(1);
    const corpo = JSON.parse(fetch.mock.calls[0]![1].body as string);
    expect(corpo).toMatchObject({ cupom_codigo: 'BEMVINDA10', location_id: 1, contact_id: 5 });
    expect(corpo.products[0]).toEqual({ variation_id: 100, quantity: 1, unit_price: 100, line_discount_type: 'fixed', line_discount_amount: 0 });
    expect(result.current).toMatchObject({ levePague: 60, cupom: 18, calculando: false });
    expect(camposDosDescontosDaLoja(props, result.current.conta)).toEqual({ leve_pague_desconto: 60, cupom_codigo: 'BEMVINDA10', cupom_desconto: 18 });
  });

  it('UC-SDLJ-03 · sem resposta do servidor avisa e não inventa desconto', async () => {
    vi.stubGlobal('fetch', vi.fn().mockRejectedValue(new Error('sem rede')));
    const { result } = renderHook(() => useDescontosDaLoja({ levePague: true, cupom: false }, VENDA));
    await act(async () => { await vi.advanceTimersByTimeAsync(250); });
    expect(result.current).toMatchObject({ levePague: 0, cupom: 0, calculando: false, erro: true });
    render(<LinhasDosDescontosDaLoja conta={result.current.conta} erro />);
    expect(screen.getByRole('alert').textContent).toContain('Não deu para calcular');
  });

  it('UC-SDLJ-04 · o resumo diz quantas peças saem de graça e quanto o cupom desconta', () => {
    render(<LinhasDosDescontosDaLoja conta={CONTA} erro={false} />);
    expect(screen.getByTestId('linha-leve-pague').textContent).toMatch(/leve 3, pague 2\): 1 peça sai de graça- R\$\s60,00/);
    expect(screen.getByTestId('linha-cupom').textContent).toMatch(/Cupom BEMVINDA10- R\$\s18,00/);
  });

  it('UC-SDLJ-05 · campo do cupom: Enter aplica sem salvar a venda, a recusa aparece em palavras e "Tirar" limpa', () => {
    const onChange = vi.fn();
    const base = { props: { levePague: false, cupom: true }, calculando: false, finalizada: true, onChange };
    const { rerender } = render(<CampoDoCupom {...base} codigo="" conta={{ ...CONTA, cupom: null }} />);
    const campo = screen.getByLabelText('Cupom de desconto');
    fireEvent.change(campo, { target: { value: 'bemvinda10' } });
    fireEvent.keyDown(campo, { key: 'Enter' });
    expect(onChange).toHaveBeenCalledWith('BEMVINDA10');

    rerender(<CampoDoCupom {...base} codigo="BEMVINDA10" conta={{ ...CONTA, cupom: { ok: false, codigo: 'BEMVINDA10', motivo: 'esgotado', mensagem: 'Este cupom já foi usado o número máximo de vezes.', desconto: 0, valor_cheio: 0 } }} />);
    expect(screen.getByRole('status').textContent).toContain('número máximo');
    fireEvent.click(screen.getByRole('button', { name: 'Tirar cupom' }));
    expect(onChange).toHaveBeenLastCalledWith('');

    // Cupom que completa a promoção explica a conta; e orçamento não gasta cupom.
    rerender(<CampoDoCupom {...base} codigo="BEMVINDA10" conta={{ ...CONTA, cupom: { ...CONTA.cupom!, desconto: 8, valor_cheio: 16 } }} />);
    expect(screen.getByRole('status').textContent).toMatch(/vale R\$\s16,00.*entram mais R\$\s8,00/);
    rerender(<CampoDoCupom {...base} finalizada={false} codigo="BEMVINDA10" conta={CONTA} />);
    expect(screen.getByRole('status').textContent).toContain('só vale na venda finalizada');
    // Só a chave do leve e pague: sem campo de cupom.
    rerender(<CampoDoCupom {...base} props={{ levePague: true, cupom: false }} codigo="" conta={CONTA} />);
    expect(screen.queryByTestId('campo-cupom')).toBeNull();
  });
});

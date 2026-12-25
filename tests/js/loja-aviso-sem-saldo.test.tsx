// P17 — vender sem estoque permitido: a tela avisa antes de finalizar (servidor: UC-VLOJ-608).
import { cleanup, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import AvisoSemSaldo from '@/Pages/Sells/_components/AvisoSemSaldo';
import { saldoVisto } from '@/Pages/Sells/_components/saldoVisto';
import { LancarItem } from '@/Pages/Sells/_components/v3/LancarItem';

vi.mock('@inertiajs/react', () => ({ usePage: () => ({ url: '/sells/create-v3', props: {} }), router: { post: vi.fn(), get: vi.fn() } }));
afterEach(cleanup);

describe('AvisoSemSaldo', () => {
  it('UC-SALDO-01 · avisa quando a venda leva mais do que há na loja, e cala quando cabe', () => {
    const saldo = saldoVisto({ enable_stock: 1, qty_available: '2.0000' }, 7);
    const { rerender } = render(<AvisoSemSaldo saldo={saldo} loja={7} pedida={2} />);
    expect(screen.queryByRole('status')).toBeNull();
    rerender(<AvisoSemSaldo saldo={saldo} loja={7} pedida={3} />);
    expect(screen.getByRole('status').textContent).toContain('Só há 2 no estoque desta loja e a venda leva 3.');
    rerender(<AvisoSemSaldo saldo={saldoVisto({ enable_stock: 1, qty_available: null }, 7)} loja={7} pedida={1} />);
    expect(screen.getByRole('status').textContent).toContain('Sem estoque nesta loja e a venda leva 1.');
  });

  it('UC-SALDO-02 · peça sem controle de estoque, linha antiga e troca de loja depois da busca não avisam', () => {
    expect(saldoVisto({ enable_stock: 0, qty_available: 0 }, 7)).toBeNull();
    expect(saldoVisto({}, 7)).toBeNull();
    render(<><AvisoSemSaldo saldo={undefined} loja={7} pedida={9} /><AvisoSemSaldo saldo={{ loja: 7, qtd: 0 }} loja={8} pedida={9} /></>);
    expect(screen.queryByRole('status')).toBeNull();
  });

  it('UC-SALDO-03 · na Venda V3 o aviso já existia: diz o que acontece onde vender sem estoque é permitido e onde não é', () => {
    const peca = { sku: 'SKU-1', nome: 'Peça de teste', un: 'un', preco: 10, estoque: 0, tipo: 'produto' as const, ean: null, fabrica: null, categoria: null };
    const { rerender } = render(<LancarItem produto={peca} executantes={[]} podeEditarPreco gravando onFechar={() => {}} onConfirmar={() => {}} />);
    expect(screen.getByText('Quantidade acima do estoque')).toBeTruthy();
    expect(screen.getByText(/vai gerar saldo negativo ou pedido de compra/)).toBeTruthy();
    rerender(<LancarItem produto={peca} executantes={[]} podeEditarPreco gravando estoqueBloqueia onFechar={() => {}} onConfirmar={() => {}} />);
    expect(screen.getByText(/a venda não grava assim/)).toBeTruthy();
  });
});

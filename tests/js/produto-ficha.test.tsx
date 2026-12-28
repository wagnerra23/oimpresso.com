// UC-PSHOW-04, UC-PSHOW-05, UC-PSHOW-07, UC-PSHOW-10 e UC-PSHOW-11 (Produto/Show.casos.md) — o que a
// ficha do produto mostra. O servidor (saldo por local, nome com o eixo) é do ProdutoShowContratoTest.
import { describe, it, expect, afterEach, vi } from 'vitest';
import { render, screen, cleanup, fireEvent } from '@testing-library/react';

vi.mock('@inertiajs/react', async () => {
  const React = await import('react');
  return {
    Head: () => null,
    Deferred: ({ children }: { children: React.ReactNode }) => children,
    Link: ({ href, children, ...resto }: { href: string; children: React.ReactNode }) =>
      React.createElement('a', { href, ...resto }, children),
    router: { visit: () => {} },
  };
});
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: { children: unknown }) => children }));
import ProdutoShow from '@/Pages/Produto/Show';

const PRODUTO = {
  id: 7, name: 'Camiseta', sku: 'CAM-7', type: 'variable', category: 'Roupas', subCategory: null, brand: null,
  unit: 'Un', enableStock: true, alertQuantity: '3.0000', productDescription: null, image: null,
};
const VARIACOES = [
  { id: 1, name: 'Cor - Azul', sku: 'CAM-7-A', defaultPurchasePrice: 10, defaultSellPrice: 1234.5 },
  { id: 2, name: 'Cor - Verde', sku: 'CAM-7-V', defaultPurchasePrice: 10, defaultSellPrice: 1300 },
];
const LOCAIS = [
  { location_name: 'Matriz', rack: 'R1', row: 'F2', position: null, current_stock: 1200.5 },
  { location_name: 'Filial', rack: null, row: null, position: null, current_stock: 2 },
  { location_name: 'Depósito', rack: 'R9', row: null, position: null, current_stock: null },
];
const TUDO = { update: true, delete: false, view_purchase_price: true, access_default_selling_price: true };

function ficha(extra: Record<string, unknown> = {}, permissions: Record<string, boolean> = TUDO, locais = LOCAIS) {
  return render(
    <ProdutoShow {...({ product: { ...PRODUTO, ...extra }, rackDetails: locais, variations: VARIACOES, permissions } as never)} />,
  );
}

afterEach(() => {
  cleanup();
  window.history.replaceState(null, '', '/products/7');
});

describe('Ficha do produto', () => {
  it('UC-PSHOW-10 · o topo mostra a soma dos saldos e a faixa de preços, em qualquer aba', () => {
    ficha();
    expect(screen.getByText('1.202,5 Un')).toBeTruthy();
    expect(screen.getByText('R$ 1.234,50 a R$ 1.300,00')).toBeTruthy();
    expect(screen.getByText('R$ 10,00')).toBeTruthy(); // as duas compras iguais: um valor só
    fireEvent.click(screen.getByRole('tab', { name: 'Estoque' }));
    expect(screen.getByText('1.202,5 Un')).toBeTruthy();
  });

  it('UC-PSHOW-10 · produto que não controla estoque diz isso, em vez de mostrar zero', () => {
    ficha({ enableStock: false }, TUDO, []);
    expect(screen.getByText('Este produto não controla estoque')).toBeTruthy();
    expect(screen.queryByText('0 Un')).toBeNull();
  });

  it('UC-PSHOW-01 · sem permissão, o cartão e a coluna de cada preço não existem', () => {
    ficha({}, { update: false, delete: false });
    expect(screen.queryByText('Preço de venda')).toBeNull();
    expect(screen.queryByText('Preço de compra')).toBeNull();
    fireEvent.click(screen.getByRole('tab', { name: 'Variações' }));
    expect(screen.getAllByRole('columnheader').map((c) => c.textContent)).toEqual(['Variação', 'SKU']);
  });

  it('UC-PSHOW-07 · o estoque mínimo aparece, e avisa quando o saldo chegou nele', () => {
    ficha();
    expect(screen.getByText('Avisa ao chegar em 3 Un')).toBeTruthy();
    cleanup();
    ficha({}, TUDO, [{ location_name: 'Matriz', rack: null, row: null, position: null, current_stock: 3 }] as never);
    expect(screen.getByText('No mínimo ou abaixo: avisa em 3 Un')).toBeTruthy();
  });

  it('UC-PSHOW-04 e UC-PSHOW-05 · a variação diz o eixo, e cada preço diz se tem imposto', () => {
    ficha();
    fireEvent.click(screen.getByRole('tab', { name: 'Variações' }));
    expect(screen.getByText('Cor - Azul')).toBeTruthy();
    expect(screen.getByRole('columnheader', { name: 'Compra (sem imposto)' })).toBeTruthy();
    expect(screen.getByRole('columnheader', { name: 'Venda (com imposto)' })).toBeTruthy();
  });

  it('UC-PSHOW-03 · a aba Estoque traz o local, o endereço e o saldo; sem saldo visível, traço', () => {
    ficha();
    fireEvent.click(screen.getByRole('tab', { name: 'Estoque' }));
    const linhas = screen.getAllByRole('row').slice(1).map((l) => [...l.querySelectorAll('td')].map((c) => c.textContent));
    expect(linhas).toEqual([
      ['Matriz', 'R1 / F2', '1.200,5 Un'],
      ['Filial', '—', '2 Un'],
      ['Depósito', 'R9', '—'],
    ]);
  });

  it('UC-PSHOW-11 · a aba fica no endereço e volta ao recarregar; aba desconhecida abre o Resumo', () => {
    ficha();
    fireEvent.click(screen.getByRole('tab', { name: 'Estoque' }));
    expect(window.location.search).toBe('?aba=estoque');
    cleanup();
    ficha();
    expect(screen.getByRole('tab', { name: 'Estoque' }).getAttribute('aria-selected')).toBe('true');
    cleanup();
    window.history.replaceState(null, '', '/products/7?aba=nada');
    ficha();
    expect(screen.getByRole('tab', { name: 'Resumo' }).getAttribute('aria-selected')).toBe('true');
  });
});

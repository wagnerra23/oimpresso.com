// UC-S08 (resources/js/Pages/Sells/Create.casos.md) — buscar o 2º item logo depois de
// adicionar o 1º mostra os resultados.
//
// Achado do teste de usabilidade por tarefa (Playwright, 1280px, 2026-12-06): ao adicionar o
// 2º/3º item, a opção "Jaqueta…" às vezes não aparecia em 15 s. Causa medida aqui: o espelho
// `productQuery.data → results` ignora dado que chega até 500 ms depois de uma seleção (guarda
// anti-dropdown-fantasma, POST_SELECT_GRACE_MS) e só roda quando `data` muda de referência.
// Com o termo repetido, o TanStack Query devolve o MESMO objeto do cache (staleTime 60 s no
// app) — então, se a pessoa digita rápido depois de selecionar, o dado cai na janela, é
// ignorado e nunca mais é reaplicado: a lista fica fechada para sempre.
//
// Não toca preço nem total: o teste só olha se a opção aparece.

import { describe, it, expect, beforeAll, afterAll, afterEach, vi } from 'vitest';
import { render, screen, cleanup, act, fireEvent, waitFor } from '@testing-library/react';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { setupServer } from 'msw/node';
import { http, HttpResponse } from 'msw';
import { skuDaBusca, variacaoDaBusca } from '@/Pages/Sells/_components/precoDaBusca';
import ProductSearchAutocomplete from '@/Pages/Sells/_components/ProductSearchAutocomplete';

const server = setupServer(
  http.get('/products/list', () =>
    HttpResponse.json([
      {
        product_id: 9,
        variation_id: 90,
        name: 'Jaqueta jeans',
        type: 'single',
        sku: 'JQ-1',
        sub_sku: 'JQ-1',
        selling_price: 100,
        qty_available: 5,
      },
    ]),
  ),
);

beforeAll(() => server.listen({ onUnhandledRequest: 'error' }));
afterEach(() => {
  server.resetHandlers();
  cleanup();
});
afterAll(() => server.close());

describe('Sells/Create · busca de produto do 2º item', () => {
  it('UC-S08 · digitar o mesmo termo logo após adicionar o 1º item reabre a lista com o produto', async () => {
    const onSelect = vi.fn();
    // Mesmo staleTime do app (resources/js/app.tsx) — é o cache que devolve o mesmo objeto.
    const queryClient = new QueryClient({ defaultOptions: { queries: { retry: false, staleTime: 60_000 } } });
    render(
      <QueryClientProvider client={queryClient}>
        <ProductSearchAutocomplete locationId={98} onSelect={onSelect} />
      </QueryClientProvider>,
    );
    const input = screen.getByLabelText('Buscar produto') as HTMLInputElement;

    // 1º item
    fireEvent.change(input, { target: { value: 'Jaqueta' } });
    const primeira = await screen.findByRole('option', { name: /Jaqueta jeans/ });
    fireEvent.click(primeira);
    expect(onSelect).toHaveBeenCalledTimes(1);

    // 2º item, digitado em seguida (dentro da janela de 500 ms da guarda)
    await act(async () => {
      fireEvent.change(input, { target: { value: 'Jaqueta' } });
    });
    await waitFor(() => expect(screen.getByRole('option', { name: /Jaqueta jeans/ })).toBeTruthy(), {
      timeout: 2000,
    });
  });

  it('UC-S15 · serviço não diz "0 em estoque" na busca, e o nome interno da variação não vai para a venda', async () => {
    const item = { variation_id: 91, type: 'single', selling_price: 50, qty_available: 0, unit: 'Pc(s)' };
    // Como o servidor manda: só `sub_sku`, sem `sku`.
    const itens = [
      { ...item, product_id: 10, name: 'Implantação', sub_sku: 'IMP', enable_stock: 0, variation: 'DUMMY' },
      { ...item, product_id: 11, variation_id: 92, name: 'Implante de botão', sub_sku: 'BOT', enable_stock: 1 },
    ];
    server.use(http.get('/products/list', () => HttpResponse.json(itens)));
    render(
      <QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}>
        <ProductSearchAutocomplete locationId={98} onSelect={vi.fn()} />
      </QueryClientProvider>,
    );
    fireEvent.change(screen.getByLabelText('Buscar produto'), { target: { value: 'Impla' } });
    expect((await screen.findByRole('option', { name: /Implantação/ })).textContent).not.toMatch(/estoque|DUMMY/);
    expect(screen.getByRole('option', { name: /Implante de botão/ }).textContent).toContain('0 Pc(s) em estoque');
    expect([variacaoDaBusca('DUMMY'), variacaoDaBusca(''), variacaoDaBusca(undefined), variacaoDaBusca('P')]).toEqual([null, null, null, 'P']);
    // Lendo `sku`, a linha do produto simples dizia "SKU" e mais nada.
    expect(itens.map(skuDaBusca)).toEqual(['IMP', 'BOT']);
  });
});

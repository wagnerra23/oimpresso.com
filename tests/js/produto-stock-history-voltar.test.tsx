// UC-PSTK-04 — "Voltar ao produto" volta à lista de produtos com o painel do produto aberto (`/products?ver={id}`),
// que é de onde o Histórico de estoque é aberto. Até 2026-12-11 levava a `/products/{id}`, a tela antiga de detalhe
// (Resumo · Variações · Estoque), em tema claro e fora do protótipo.
// O que NÃO prova: px e cores do layout (jsdom não resolve CSS).

import type { ReactNode } from 'react';
import { describe, it, expect, vi, afterEach } from 'vitest';
import { render, screen, cleanup } from '@testing-library/react';

vi.mock('@inertiajs/react', () => ({
  router: { reload: vi.fn(), get: vi.fn() },
  usePage: () => ({ props: { shell: { cockpit: {}, menu: [] } }, url: '/products/stock-history/42' }),
  Head: () => null,
  Link: ({ children, href, ...r }: { children?: ReactNode; href: string }) => <a href={href} {...r}>{children}</a>,
  Deferred: ({ children }: { children: ReactNode }) => <>{children}</>,
}));
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: { children: ReactNode }) => <>{children}</> }));

import StockHistory from '@/Pages/Produto/StockHistory';

afterEach(() => cleanup());

describe('Histórico de estoque · Voltar ao produto', () => {
  it('UC-PSTK-04 · o botão leva à lista com o painel do produto aberto', () => {
    render(
      <StockHistory
        product={{ id: 42, name: 'Produto fictício', sku: 'FIC-42', type: 'single', unit: 'Un' }}
        variations={[{ id: 7, name: 'Padrão', subSku: 'FIC-42' }]}
        businessLocations={{ 1: 'Loja fictícia' }}
        filters={{ variationId: '7', locationId: '1' }}
        permissions={{ view: true }}
        movements={[]}
      />,
    );
    const voltar = screen.getByRole('link', { name: /Voltar ao produto/ });
    expect(voltar.getAttribute('href')).toBe('/products?ver=42');
    expect(voltar.getAttribute('href')).not.toBe('/products/42');
  });
});

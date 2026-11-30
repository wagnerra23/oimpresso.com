// UC-PCADAP-26 — Grupos de preço: a linha tem Editar · Preços · Excluir, como a AbaGrupos do protótipo
// (prototipo-ui/cowork/Wagner/produto-cadastros.jsx). "Preços" leva à planilha de Atualizar preço, o único
// lugar onde os preços de um grupo se editam hoje; some sem product.update (a rota cobra a mesma permissão).
// O que NÃO prova: px e cores (jsdom não resolve CSS).

import type { ReactNode } from 'react';
import { describe, it, expect, vi, afterEach } from 'vitest';
import { render, screen, cleanup, within } from '@testing-library/react';

vi.mock('@inertiajs/react', () => ({
  router: { reload: vi.fn(), get: vi.fn(), post: vi.fn() },
  usePage: () => ({ props: { shell: { cockpit: {}, menu: [] } }, url: '/selling-price-group' }),
  Link: ({ children, href, ...r }: { children?: ReactNode; href: string }) => <a href={href} {...r}>{children}</a>,
  Deferred: ({ children }: { children: ReactNode }) => <>{children}</>,
}));
vi.mock('@/Layouts/AppShellV2', () => ({ default: ({ children }: { children: ReactNode }) => <>{children}</> }));

import CadastrosIndex from '@/Pages/Produto/Cadastros/Index';

const tudo = { view: true, create: true, update: true, delete: true };
const nada = { view: false, create: false, update: false, delete: false };
const can = (grupos: typeof tudo) => ({ variacoes: nada, grupos, unidades: nada, categorias: nada, marcas: nada, garantias: nada });
const GRUPOS = [{ id: 7, nome: 'Atacado fictício', descricao: '', ativo: true }];

afterEach(() => cleanup());

describe('Cadastros · Grupos de preço', () => {
  it('UC-PCADAP-26 · a linha do grupo tem Editar, Preços e Excluir; Preços abre Atualizar preço', () => {
    render(<CadastrosIndex aba="grupos" can={can(tudo) as never} oficina={false} grupos={GRUPOS} />);
    const linha = screen.getByText('Atacado fictício').closest('tr') as HTMLElement;
    const rotulos = [...linha.querySelectorAll('a,button')].map((b) => b.textContent?.trim());
    expect(rotulos).toEqual(expect.arrayContaining(['Editar', 'Preços', 'Excluir']));
    expect(rotulos.indexOf('Preços')).toBeGreaterThan(rotulos.indexOf('Editar'));
    expect(rotulos.indexOf('Preços')).toBeLessThan(rotulos.indexOf('Excluir'));
    expect(within(linha).getByRole('link', { name: 'Preços' }).getAttribute('href')).toBe('/update-product-price');
  });

  it('UC-PCADAP-26 · sem product.update a linha não oferece Preços', () => {
    render(<CadastrosIndex aba="grupos" can={can({ ...tudo, update: false }) as never} oficina={false} grupos={GRUPOS} />);
    const linha = screen.getByText('Atacado fictício').closest('tr') as HTMLElement;
    expect(within(linha).queryByRole('link', { name: 'Preços' })).toBeNull();
    expect(within(linha).getByRole('button', { name: 'Excluir' })).toBeTruthy(); // anti-vácuo: a coluna Ações está lá
  });
});

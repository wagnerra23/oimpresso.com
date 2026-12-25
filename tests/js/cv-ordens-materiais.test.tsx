/**
 * Telas novas da CV (auditoria de uso 2026-12-06, lacunas B2 e B4): Ordens e Materiais.
 *
 * Âncora: BRIEFING ComunicacaoVisual §Auditoria — "fechar a OS: avançar a etapa até entregue … e uma lista
 * das OS" (B4) e "tela de materiais e acabamentos da empresa com preço/m², mínimo, perda e emenda" (B2).
 * As respostas de API abaixo são a forma que OrdemController::avancar e CatalogoController devolvem.
 */
import { afterEach, describe, expect, it, vi } from 'vitest';
import { fireEvent, render, screen, waitFor } from '@testing-library/react';

const reload = vi.fn();
vi.mock('@inertiajs/react', () => ({
  Head: () => null,
  Deferred: ({ children }: { children: unknown }) => children,
  Link: ({ children }: { children: unknown }) => children,
  router: { get: vi.fn(), reload: (...a: unknown[]) => reload(...a), replace: vi.fn() },
  usePage: () => ({ props: { shell: { menu: [] } }, url: '/comunicacao-visual/ordens' }),
}));
vi.mock('@/Layouts/AppShellV2', () => ({
  default: ({ children }: { children: React.ReactNode }) => <div>{children}</div>,
}));

import Ordens from '@/Pages/ComunicacaoVisual/Ordens';
import Materiais from '@/Pages/ComunicacaoVisual/Materiais';

const resposta = (ok: boolean, status: number, corpo: unknown) => ({ ok, status, json: () => Promise.resolve(corpo) });

const os = (etapa: string, proximas: string[]) => ({
  id: 3, numero: 'OS-2026-00003', etapa, proximas, prazo: '2026-12-10', concluida_em: null,
  orcamento: 'ORC-2026-00009', cliente: 'Padaria Sol',
});

afterEach(() => {
  vi.restoreAllMocks();
  reload.mockReset();
});

describe('CV · Ordens de serviço', () => {
  it('UC-CVOSL-03 · OS pronta para entrega mostra os dois caminhos e "Marcar entregue" grava concluida', async () => {
    globalThis.fetch = vi.fn().mockResolvedValue(resposta(true, 200, { os: { id: 3, etapa: 'concluida', proximas: [] } })) as unknown as typeof fetch;
    render(<Ordens podeAvancar ordens={[os('entrega', ['instalacao', 'concluida'])]} contagem={{ entrega: 1 }} />);

    expect(screen.getByRole('button', { name: 'Mandar para Instalação' })).not.toBeNull();
    fireEvent.click(screen.getByRole('button', { name: 'Marcar entregue' }));

    await waitFor(() => expect(reload).toHaveBeenCalledWith({ only: ['ordens', 'contagem'] }));
    const [url, init] = (globalThis.fetch as unknown as ReturnType<typeof vi.fn>).mock.calls[0];
    expect(url).toBe('/comunicacao-visual/api/os/3/etapa');
    expect(JSON.parse(init.body)).toEqual({ etapa: 'concluida' });
  });

  it('UC-CVOSL-04 · recusa do servidor aparece na tela e a lista não recarrega', async () => {
    globalThis.fetch = vi.fn().mockResolvedValue(
      resposta(false, 422, { message: 'A OS-2026-00003 está em Arte: o próximo passo é Produção.' }),
    ) as unknown as typeof fetch;
    render(<Ordens podeAvancar ordens={[os('arte', ['producao'])]} />);

    fireEvent.click(screen.getByRole('button', { name: 'Mandar para Produção' }));

    expect(await screen.findByText(/o próximo passo é Produção/)).not.toBeNull();
    expect(reload).not.toHaveBeenCalled();
  });

  it('UC-CVOSL-05 · quem só vê não tem botão de avançar', () => {
    render(<Ordens podeAvancar={false} ordens={[os('arte', ['producao'])]} />);

    expect(screen.getByText('OS-2026-00003')).not.toBeNull();
    expect(screen.queryByRole('button', { name: /Mandar para/ })).toBeNull();
  });
});

describe('CV · Materiais e acabamentos', () => {
  it('UC-CVMAT-01 · novo material grava nome, categoria e preço com vírgula decimal', async () => {
    globalThis.fetch = vi.fn().mockResolvedValue(resposta(true, 201, { material: { id: 1 } })) as unknown as typeof fetch;
    render(<Materiais materiais={[]} acabamentos={[]} />);

    fireEvent.click(screen.getByRole('button', { name: /Novo material/ }));
    fireEvent.change(await screen.findByLabelText('Nome'), { target: { value: 'Lona 440g' } });
    fireEvent.change(screen.getByLabelText('Categoria'), { target: { value: 'lona' } });
    fireEvent.change(screen.getByLabelText('Preço de venda (R$)'), { target: { value: '52,50' } });
    fireEvent.change(screen.getByLabelText('Perda (%)'), { target: { value: '5' } });
    fireEvent.click(screen.getByRole('button', { name: 'Gravar material' }));

    await waitFor(() => expect(reload).toHaveBeenCalled());
    const [url, init] = (globalThis.fetch as unknown as ReturnType<typeof vi.fn>).mock.calls[0];
    expect(url).toBe('/comunicacao-visual/api/materiais');
    expect(init.method).toBe('POST');
    expect(JSON.parse(init.body)).toMatchObject({ nome: 'Lona 440g', categoria: 'lona', preco_venda_m2: 52.5, perda_pct: 5, unidade: 'm2' });
  });

  it.each([
    ['1.234,56', 1234.56],
    ['52,50', 52.5],
    ['52.50', 52.5],
    ['1.234', 1.234],
  ])('UC-CVMAT-01 [V0] · preço digitado "%s" vai como %d, nunca vazio', async (digitado, esperado) => {
    globalThis.fetch = vi.fn().mockResolvedValue(resposta(true, 201, { material: { id: 1 } })) as unknown as typeof fetch;
    render(<Materiais materiais={[]} acabamentos={[]} />);
    fireEvent.click(screen.getByRole('button', { name: /Novo material/ }));
    fireEvent.change(await screen.findByLabelText('Nome'), { target: { value: 'Lona 440g' } });
    fireEvent.change(screen.getByLabelText('Categoria'), { target: { value: 'lona' } });
    fireEvent.change(screen.getByLabelText('Preço de venda (R$)'), { target: { value: digitado } });
    fireEvent.click(screen.getByRole('button', { name: 'Gravar material' }));
    await waitFor(() => expect(reload).toHaveBeenCalled());
    const [, init] = (globalThis.fetch as unknown as ReturnType<typeof vi.fn>).mock.calls[0];
    expect(JSON.parse(init.body).preco_venda_m2).toBe(esperado);
  });

  it('UC-CVMAT-06 · liga o material a um produto em m² e manda o product_id', async () => {
    const linha = (product_id: number, name: string, unit: string) => ({ product_id, name, sub_sku: `P-${product_id}`, unit });
    globalThis.fetch = vi.fn((url: string) =>
      Promise.resolve(url.startsWith('/products/list') ? resposta(true, 200, [linha(5, 'Lona pronta', 'un'), linha(6, 'Lona por metro', 'm2')]) : resposta(true, 201, { material: { id: 1 } })),
    ) as unknown as typeof fetch;
    render(<Materiais materiais={[]} acabamentos={[]} />);

    fireEvent.click(screen.getByRole('button', { name: /Novo material/ }));
    fireEvent.change(await screen.findByLabelText('Nome'), { target: { value: 'Lona 440g' } });
    fireEvent.change(screen.getByLabelText('Categoria'), { target: { value: 'lona' } });
    fireEvent.change(screen.getByLabelText('Preço de venda (R$)'), { target: { value: '50' } });
    fireEvent.change(screen.getByLabelText('Produto da venda'), { target: { value: 'lona' } });
    fireEvent.click(await screen.findByRole('button', { name: /Lona por metro/ }));
    expect(screen.queryByRole('button', { name: /Lona pronta/ })).toBeNull();
    fireEvent.click(screen.getByRole('button', { name: 'Gravar material' }));

    await waitFor(() => expect(reload).toHaveBeenCalled());
    const [, init] = (globalThis.fetch as unknown as ReturnType<typeof vi.fn>).mock.calls.at(-1) as [string, RequestInit];
    expect(JSON.parse(String(init.body))).toMatchObject({ product_id: 6 });
  });

  const material = (id: number, x: object = {}) => ({ id, nome: `Lona ${id}`, categoria: 'lona', unidade: 'm2', preco_venda_m2: 42.9, preco_custo_m2: 12, minimo_m2: 0.5, perda_pct: 5, largura_bobina_m: null, preco_solda_m: null, ativo: true, ...x });

  it('UC-CVMAT-07 · material sem controle de estoque avisa, liga ali mesmo e abre a janela para informar quanto tem', async () => {
    const f = vi.fn().mockResolvedValue(resposta(true, 200, { product_id: 60 }));
    globalThis.fetch = f as unknown as typeof fetch;
    const materiais = [material(1, { product_id: 60, produto: 'Lona da venda', estoque_m2: null }), material(2, { product_id: 61, produto: 'Vinil', estoque_m2: 0 }), material(3, { product_id: 62, produto: 'ACM', estoque_m2: 12.5 })];
    const { rerender } = render(<Materiais materiais={materiais} acabamentos={[]} podeEstoque={{ controlar: false, lancar: false }} />);
    expect(screen.getAllByText('Não controla estoque')).toHaveLength(1);
    expect(screen.getByText('Estoque: 12,500 m²')).toBeTruthy();
    expect(screen.queryByRole('button', { name: /Controlar o estoque|Informar o estoque/ })).toBeNull(); // sem permissão, só o aviso

    rerender(<Materiais materiais={materiais} acabamentos={[]} podeEstoque={{ controlar: true, lancar: true }} />);
    expect(screen.getByRole('button', { name: 'Informar o estoque de Lona 2' })).toBeTruthy();
    fireEvent.click(screen.getByRole('button', { name: 'Controlar o estoque de Lona 1' }));
    expect(await screen.findByText('Estoque inicial · Lona da venda')).toBeTruthy();
    expect([f.mock.calls[0]![0], f.mock.calls[0]![1].method]).toEqual(['/comunicacao-visual/api/materiais/1/controlar-estoque', 'POST']);
    expect(reload).toHaveBeenCalledWith({ only: ['materiais', 'acabamentos', 'sugestao', 'funcoes'] });
  });

  it('UC-CVMAT-09 · na tela estreita cada material é um cartão, com preço, estoque e Editar à vista', async () => {
    const mm = vi.spyOn(window, 'matchMedia').mockImplementation((q) => ({ matches: q === '(max-width: 767px)', media: q, addEventListener: () => {}, removeEventListener: () => {} }) as unknown as MediaQueryList);
    render(<Materiais materiais={[material(1, { product_id: 60, produto: 'Lona da venda', estoque_m2: null })]} acabamentos={[{ id: 4, nome: 'Ilhós', tipo: 'unitario', preco: 1.5, ativo: false }]} />);
    expect(mm).toHaveBeenCalled();
    expect(document.querySelector('table')).toBeNull();
    const cartao = screen.getByRole('list', { name: 'Materiais da empresa' }).textContent;
    expect(cartao).toMatch(/Lona 1.*mínimo 0,500 m² · perda 5%.*Não controla estoque.*42,90/);
    expect(screen.getByRole('list', { name: 'Acabamentos da empresa' }).textContent).toMatch(/Ilhós.*Por unidade.*1,50.*Desativado/);
    fireEvent.click(screen.getByRole('button', { name: 'Editar Lona 1' }));
    expect(((await screen.findByLabelText('Nome')) as HTMLInputElement).value).toBe('Lona 1');
  });

  it('UC-CVMAT-08 · o que falta para a função servir aparece junto da chave dela', () => {
    const f = { efeito: 'x', ligado: false };
    render(<Materiais materiais={[]} acabamentos={[]} funcoes={[{ ...f, recurso: 'aprovacao_dupla', nome: 'Duas aprovações', aviso: 'Hoje só uma pessoa da empresa pode aprovar.' }, { ...f, recurso: 'empenho', nome: 'Empenho', aviso: null }]} />);
    expect([...document.querySelectorAll('[data-contract="aviso-da-funcao"]')].map((e) => e.textContent)).toEqual(['Hoje só uma pessoa da empresa pode aprovar.']);
  });

  const sugestao = {
    temProdutoLigado: false,
    podeCriarProduto: true,
    materiais: [
      { id: null, nome: 'Lona Front 280g', categoria: 'lona', preco: 35, minimo_m2: 0.5, perda_pct: 5, largura_bobina_m: 3.2, preco_solda_m: 8 },
      { id: 9, nome: 'ACM 3mm Branco', categoria: 'acm', preco: 180, minimo_m2: null, perda_pct: null, largura_bobina_m: null, preco_solda_m: null },
    ],
    acabamentos: [{ nome: 'Ilhós', tipo: 'unitario', preco: 1.5 }, { nome: 'Refile', tipo: 'm_linear', preco: 2 }],
  };

  it('UC-CVCAT-04 · catálogo pronto manda só o marcado, com o preço ajustado, e conta o que ficou sem produto', async () => {
    globalThis.fetch = vi.fn().mockResolvedValue(
      resposta(true, 200, { materiais: 1, acabamentos: 1, produtos: 1, sem_produto: ['ACM 3mm Branco'], motivo: 'Escolha o produto em Editar.' }),
    ) as unknown as typeof fetch;
    render(<Materiais materiais={[]} acabamentos={[]} sugestao={sugestao} />);

    fireEvent.click(screen.getByRole('button', { name: 'Montar catálogo pronto' }));
    expect((await screen.findByRole('dialog')).textContent).toContain('mínimo 0,500 m² por peça · perda 5% · bobina 3,20 m');
    const preco = screen.getByLabelText('Preço de Lona Front 280g (R$)');
    fireEvent.focus(preco);
    fireEvent.change(preco, { target: { value: '42,90' } });
    fireEvent.blur(preco);
    fireEvent.click(screen.getByRole('checkbox', { name: /Refile/ }));
    fireEvent.click(screen.getByRole('button', { name: 'Criar catálogo (3 itens)' }));

    await waitFor(() => expect(reload).toHaveBeenCalledWith({ only: ['materiais', 'acabamentos', 'sugestao'] }));
    const [url, init] = (globalThis.fetch as unknown as ReturnType<typeof vi.fn>).mock.calls[0];
    expect(url).toBe('/comunicacao-visual/api/materiais/catalogo-pronto');
    expect(JSON.parse(init.body)).toEqual({
      materiais: [{ nome: 'Lona Front 280g', preco: 42.9 }, { nome: 'ACM 3mm Branco', preco: 180 }],
      acabamentos: [{ nome: 'Ilhós', preco: 1.5 }],
    });
    expect(screen.getByRole('status').textContent).toContain('Sem produto: ACM 3mm Branco. Escolha o produto em Editar.');
  });

  it('UC-CVCAT-04 · preço zerado não sai da tela; com produto já ligado o aviso vira botão no topo; sem nada a sugerir, some', async () => {
    globalThis.fetch = vi.fn() as unknown as typeof fetch;
    const { rerender } = render(<Materiais materiais={[]} acabamentos={[]} sugestao={{ ...sugestao, temProdutoLigado: true }} />);
    expect(screen.queryByRole('button', { name: 'Montar catálogo pronto' })).toBeNull();
    fireEvent.click(screen.getByRole('button', { name: 'Catálogo pronto' }));
    const preco = await screen.findByLabelText('Preço de Ilhós (R$)');
    fireEvent.focus(preco);
    fireEvent.change(preco, { target: { value: '0' } });
    fireEvent.click(screen.getByRole('button', { name: /Criar catálogo/ }));
    expect((await screen.findByRole('alert')).textContent).toContain('Informe o preço de Ilhós');
    expect(globalThis.fetch).not.toHaveBeenCalled();

    rerender(<Materiais materiais={[]} acabamentos={[]} sugestao={{ ...sugestao, temProdutoLigado: true, materiais: [], acabamentos: [] }} />);
    expect(screen.queryByRole('button', { name: 'Catálogo pronto', hidden: true })).toBeNull();
  });
});

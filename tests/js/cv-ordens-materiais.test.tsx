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
      resposta(false, 422, { message: 'A OS OS-2026-00003 está em Arte: o próximo passo é Produção.' }),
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

  it('UC-CVCAT-02 · catálogo vazio oferece carregar os materiais padrão', async () => {
    globalThis.fetch = vi.fn().mockResolvedValue(resposta(true, 200, { criados: 5 })) as unknown as typeof fetch;
    render(<Materiais catalogoVazio materiais={[]} acabamentos={[]} />);

    fireEvent.click(screen.getByRole('button', { name: 'Carregar materiais padrão' }));

    await waitFor(() => expect(reload).toHaveBeenCalled());
    expect((globalThis.fetch as unknown as ReturnType<typeof vi.fn>).mock.calls[0][0]).toBe('/comunicacao-visual/api/materiais/catalogo-padrao');
  });
});

/**
 * Calculadora da CV — "Salvar orçamento" confere no servidor antes de gravar (UC-CVSAL-07).
 *
 * Âncora: atrito T4 da medição por tarefa (USABILIDADE-POR-TAREFA.md §10, 2026-12-14): "Salvar
 * orçamento está desabilitado antes de Conferir — clique a mais obrigatório". O valor não
 * muda: o mesmo payload vai a /calcular e a /orcamentos, e o servidor calcula os dois com o mesmo
 * OrcamentoCalculator. O teste prova que o payload salvo é idêntico ao conferido.
 */
import { afterEach, describe, expect, it, vi } from 'vitest';
import { fireEvent, render, screen, waitFor } from '@testing-library/react';

vi.mock('@inertiajs/react', () => ({
  Head: () => null,
  Deferred: ({ children }: { children: unknown }) => children,
  Link: ({ children }: { children: unknown }) => children,
  router: { get: vi.fn(), reload: vi.fn(), replace: vi.fn() },
  usePage: () => ({ props: { shell: { menu: [] } }, url: '/comunicacao-visual' }),
}));
vi.mock('@/Layouts/AppShellV2', () => ({
  default: ({ children }: { children: React.ReactNode }) => <div>{children}</div>,
}));
vi.mock('@/Pages/Sells/_components/CustomerSearchAutocomplete', () => ({ default: () => null }));

import Index from '@/Pages/ComunicacaoVisual/Index';

const resposta = (status: number, corpo: unknown) => ({ ok: status < 400, status, json: () => Promise.resolve(corpo) });
type Fetch = ReturnType<typeof vi.fn>;

afterEach(() => {
  vi.restoreAllMocks();
});

describe('Calculadora CV · Salvar confere antes', () => {
  it('UC-CVSAL-07 · sem conferir, "Salvar orçamento" está ligado, confere e grava o mesmo payload', async () => {
    globalThis.fetch = vi.fn()
      .mockResolvedValueOnce(resposta(200, { subtotal: 120, total: 120, itens: [] }))
      .mockResolvedValueOnce(resposta(201, { id: 10, numero: 'ORC-2026-00010', status: 'rascunho' })) as unknown as typeof fetch;
    render(<Index podeCriar bizName="Gráfica Teste" recentes={[]} />);

    fireEvent.change(screen.getByLabelText('Preço por metro quadrado'), { target: { value: '60' } });
    const salvar = screen.getByRole('button', { name: /Salvar orçamento/ }) as HTMLButtonElement;
    expect(salvar.disabled).toBe(false);
    fireEvent.click(salvar);

    await waitFor(() => expect((globalThis.fetch as unknown as Fetch).mock.calls.length).toBe(2));
    const chamadas = (globalThis.fetch as unknown as Fetch).mock.calls;
    expect(chamadas[0][0]).toBe('/comunicacao-visual/api/calcular');
    expect(chamadas[1][0]).toBe('/comunicacao-visual/api/orcamentos');
    expect(JSON.parse(chamadas[1][1].body)).toEqual(JSON.parse(chamadas[0][1].body));
  });

  it('UC-CVSAL-07 · se a conferência falha, nada é gravado', async () => {
    globalThis.fetch = vi.fn()
      .mockResolvedValueOnce(resposta(422, { message: 'Material inválido.' })) as unknown as typeof fetch;
    render(<Index podeCriar bizName="Gráfica Teste" recentes={[]} />);

    fireEvent.change(screen.getByLabelText('Preço por metro quadrado'), { target: { value: '60' } });
    fireEvent.click(screen.getByRole('button', { name: /Salvar orçamento/ }));

    await waitFor(() => expect((globalThis.fetch as unknown as Fetch).mock.calls.length).toBe(1));
    await new Promise((r) => setTimeout(r, 20));
    expect((globalThis.fetch as unknown as Fetch).mock.calls.length).toBe(1);
    expect((globalThis.fetch as unknown as Fetch).mock.calls[0][0]).toBe('/comunicacao-visual/api/calcular');
  });

  it('UC-CVSAL-07 · já conferido, salvar não confere de novo', async () => {
    globalThis.fetch = vi.fn()
      .mockResolvedValueOnce(resposta(200, { subtotal: 120, total: 120, itens: [] }))
      .mockResolvedValueOnce(resposta(201, { id: 11, numero: 'ORC-2026-00011', status: 'rascunho' })) as unknown as typeof fetch;
    render(<Index podeCriar bizName="Gráfica Teste" recentes={[]} />);

    fireEvent.change(screen.getByLabelText('Preço por metro quadrado'), { target: { value: '60' } });
    fireEvent.click(screen.getByRole('button', { name: /^Conferir$/ }));
    await waitFor(() => expect((globalThis.fetch as unknown as Fetch).mock.calls.length).toBe(1));
    const salvar = await screen.findByRole('button', { name: /Salvar orçamento/ });
    await waitFor(() => expect((salvar as HTMLButtonElement).disabled).toBe(false)); // fica travado até a conferência voltar
    fireEvent.click(salvar);

    await waitFor(() => expect((globalThis.fetch as unknown as Fetch).mock.calls.length).toBe(2));
    expect((globalThis.fetch as unknown as Fetch).mock.calls[1][0]).toBe('/comunicacao-visual/api/orcamentos');
  });

  it('UC-CVSAL-10 · reaberto mostra o total gravado; aprovado não oferece conferir', () => {
    const salvo = {
      id: 9, numero: 'ORC-2026-00009', status: 'aprovado', desconto: 0, extras: 0, custo_instalacao: 0, custo_entrega: 0, subtotal: 591, total_acabamentos: 409, total: 1000,
      os: { id: 1, numero: 'OS-2026-00001' }, arquivos: [], cliente: null,
      itens: [{ material_id: null, descricao: 'Faixa', largura_m: 3, altura_m: 1, quantidade: 2, preco_unitario_m2: 95, subtotal: 591 }],
    };
    const { container } = render(<Index podeCriar bizName="Gráfica Teste" recentes={[]} orcamento={salvo as never} />);
    const total = container.querySelector('[data-contract="total"]')?.textContent?.replace(/\s/g, '') ?? '';
    expect(total).toContain('Totaldoorçamento');
    expect(total).toContain('1.000,00');
    expect(total).toContain('591,00');
    expect(total).toContain('OS-2026-00001criada');
    expect(screen.queryByRole('button', { name: /^Conferir$/ })).toBeNull();
  });
});
